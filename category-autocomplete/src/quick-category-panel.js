/**
 * "Quick category" panel for the post sidebar.
 *
 * Type a few letters: matching categories appear; click one (or press Enter on an
 * exact match) to assign it. If nothing matches, Enter creates the category and
 * assigns it in one step. Built for sites with thousands of categories, where the
 * core checkbox list is slow to scroll.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import {
	store as editorStore,
	PluginDocumentSettingPanel,
} from '@wordpress/editor';
import { store as noticesStore } from '@wordpress/notices';
import { useDebounce } from '@wordpress/compose';
import { decodeEntities } from '@wordpress/html-entities';
import { Button, SearchControl, Spinner } from '@wordpress/components';

const MIN_LENGTH = 2;
const QUERY_DEFAULTS = {
	per_page: 20,
	orderby: 'count',
	order: 'desc',
	_fields: 'id,name',
};

export default function QuickCategoryPanel() {
	const [ input, setInput ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ isCreating, setIsCreating ] = useState( false );
	const debouncedSetSearch = useDebounce( setSearch, 300 );

	const { editPost } = useDispatch( editorStore );
	const { saveEntityRecord } = useDispatch( coreStore );
	const { createErrorNotice } = useDispatch( noticesStore );

	const { hasCategories, assigned, canCreate } = useSelect( ( select ) => {
		const { getCurrentPostType, getEditedPostAttribute } =
			select( editorStore );
		const postType =
			select( coreStore ).getPostType( getCurrentPostType() );
		return {
			hasCategories: !! postType?.taxonomies?.includes( 'category' ),
			assigned: getEditedPostAttribute( 'categories' ) ?? [],
			canCreate: !! select( coreStore ).canUser( 'create', {
				kind: 'taxonomy',
				name: 'category',
			} ),
		};
	}, [] );

	const { results, isLoading } = useSelect(
		( select ) => {
			if ( search.length < MIN_LENGTH ) {
				return { results: [], isLoading: false };
			}
			const query = { ...QUERY_DEFAULTS, search };
			const args = [ 'taxonomy', 'category', query ];
			return {
				results: select( coreStore ).getEntityRecords( ...args ) ?? [],
				isLoading: ! select( coreStore ).hasFinishedResolution(
					'getEntityRecords',
					args
				),
			};
		},
		[ search ]
	);

	if ( ! hasCategories ) {
		return null;
	}

	const typed = input.trim();
	const exactMatch = results.find(
		( term ) =>
			decodeEntities( term.name ).toLowerCase() === typed.toLowerCase()
	);

	const assign = ( id ) => {
		if ( ! assigned.includes( id ) ) {
			editPost( { categories: [ ...assigned, id ] } );
		}
		setInput( '' );
		setSearch( '' );
	};

	const create = async () => {
		setIsCreating( true );
		try {
			const term = await saveEntityRecord(
				'taxonomy',
				'category',
				{ name: typed },
				{ throwOnError: true }
			);
			assign( term.id );
		} catch ( error ) {
			createErrorNotice(
				error?.message ??
					__(
						'Could not create the category.',
						'category-autocomplete'
					),
				{
					type: 'snackbar',
				}
			);
		} finally {
			setIsCreating( false );
		}
	};

	const onKeyDown = ( event ) => {
		if (
			event.key !== 'Enter' ||
			typed.length < MIN_LENGTH ||
			isLoading ||
			isCreating
		) {
			return;
		}
		event.preventDefault();
		if ( exactMatch ) {
			assign( exactMatch.id );
		} else if ( canCreate ) {
			create();
		}
	};

	const showCreate =
		canCreate && typed.length >= MIN_LENGTH && ! isLoading && ! exactMatch;

	return (
		<PluginDocumentSettingPanel
			name="cac-quick-category"
			title={ __( 'Quick category', 'category-autocomplete' ) }
		>
			<SearchControl
				__nextHasNoMarginBottom
				label={ __(
					'Find or create a category',
					'category-autocomplete'
				) }
				placeholder={ __(
					'Find or create a category',
					'category-autocomplete'
				) }
				value={ input }
				onChange={ ( value ) => {
					setInput( value );
					debouncedSetSearch( value.trim() );
				} }
				onKeyDown={ onKeyDown }
			/>

			{ ( isLoading || isCreating ) && <Spinner /> }

			{ results.length > 0 && (
				<ul className="cac-results" style={ { margin: '8px 0 0' } }>
					{ results.map( ( term ) => {
						const isAssigned = assigned.includes( term.id );
						return (
							<li key={ term.id } style={ { margin: 0 } }>
								<Button
									variant="link"
									disabled={ isAssigned }
									onClick={ () => assign( term.id ) }
								>
									{ decodeEntities( term.name ) }
									{ isAssigned && ' ✓' }
								</Button>
							</li>
						);
					} ) }
				</ul>
			) }

			{ showCreate && (
				<Button
					variant="secondary"
					size="compact"
					style={ { marginTop: 8 } }
					onClick={ create }
					disabled={ isCreating }
				>
					{ sprintf(
						/* translators: %s: new category name. */
						__( 'Add new category "%s"', 'category-autocomplete' ),
						typed
					) }
				</Button>
			) }
		</PluginDocumentSettingPanel>
	);
}
