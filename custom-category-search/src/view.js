/**
 * Front end of the Category Search block and shortcode.
 * No jQuery: fetch + AbortController, works with several search boxes on one page.
 */

const MIN_LENGTH = 3;
const DEBOUNCE_MS = 250;

function initSearch( root ) {
	const input = root.querySelector( '.ccs-input' );
	const list = root.querySelector( '.ccs-results' );
	const empty = root.querySelector( '.ccs-empty' );
	const endpoint = root.dataset.endpoint;
	let timer;
	let controller;
	let active = -1;

	const close = () => {
		list.hidden = true;
		input.setAttribute( 'aria-expanded', 'false' );
		input.removeAttribute( 'aria-activedescendant' );
		active = -1;
	};

	const render = ( items ) => {
		list.replaceChildren();
		active = -1;
		empty.hidden = items.length > 0;
		if ( ! items.length ) {
			close();
			return;
		}
		items.forEach( ( item, index ) => {
			const li = document.createElement( 'li' );
			li.id = `${ list.id }-${ index }`;
			li.setAttribute( 'role', 'option' );
			li.className = item.synonym ? 'ccs-item is-synonym' : 'ccs-item';
			const a = document.createElement( 'a' );
			a.href = item.url;
			a.textContent = item.name; // textContent: names are never parsed as HTML.
			a.tabIndex = -1;
			li.append( a );
			list.append( li );
		} );
		list.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
	};

	const highlight = ( index ) => {
		const items = list.querySelectorAll( '.ccs-item' );
		if ( ! items.length ) {
			return;
		}
		active = ( index + items.length ) % items.length;
		items.forEach( ( li, i ) =>
			li.setAttribute( 'aria-selected', String( i === active ) )
		);
		input.setAttribute( 'aria-activedescendant', items[ active ].id );
		items[ active ].scrollIntoView( { block: 'nearest' } );
	};

	const search = async ( query ) => {
		controller?.abort(); // drop the previous, slower request
		controller = new AbortController();
		try {
			const url = new URL( endpoint );
			url.searchParams.set( 'q', query );
			const response = await fetch( url, { signal: controller.signal } );
			render( response.ok ? await response.json() : [] );
		} catch ( error ) {
			if ( error.name !== 'AbortError' ) {
				render( [] );
			}
		}
	};

	input.addEventListener( 'input', () => {
		clearTimeout( timer );
		const query = input.value.trim();
		if ( query.length < MIN_LENGTH ) {
			controller?.abort();
			list.replaceChildren();
			empty.hidden = true;
			close();
			return;
		}
		timer = setTimeout( () => search( query ), DEBOUNCE_MS );
	} );

	input.addEventListener( 'keydown', ( event ) => {
		if ( list.hidden ) {
			return;
		}
		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			highlight( active + ( event.key === 'ArrowDown' ? 1 : -1 ) );
		} else if ( event.key === 'Enter' && active > -1 ) {
			event.preventDefault();
			window.location.href =
				list.querySelectorAll( '.ccs-item a' )[ active ].href;
		} else if ( event.key === 'Escape' ) {
			close();
		}
	} );

	input.addEventListener( 'focus', () => {
		if ( list.children.length ) {
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}
	} );

	// Keep focus in the input while clicking a result, so focusout below
	// does not hide the list before the click lands (Safari never focuses links).
	list.addEventListener( 'mousedown', ( event ) => event.preventDefault() );

	// Close when focus leaves the widget (Tab) or on a click outside it.
	root.addEventListener( 'focusout', ( event ) => {
		if ( ! root.contains( event.relatedTarget ) ) {
			close();
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		if ( ! root.contains( event.target ) ) {
			close();
		}
	} );
}

document
	.querySelectorAll( '.wp-block-ccs-category-search[data-endpoint]' )
	.forEach( initSearch );
