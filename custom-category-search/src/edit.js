import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';

const DEFAULT_PLACEHOLDER = __(
	'Search categories…',
	'custom-category-search'
);
const DEFAULT_NO_RESULTS = __( 'Nothing found.', 'custom-category-search' );

export default function Edit( { attributes, setAttributes } ) {
	const { placeholder, noResults } = attributes;

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Texts', 'custom-category-search' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Placeholder', 'custom-category-search' ) }
						value={ placeholder }
						placeholder={ DEFAULT_PLACEHOLDER }
						onChange={ ( value ) =>
							setAttributes( { placeholder: value } )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'"Nothing found" message',
							'custom-category-search'
						) }
						value={ noResults }
						placeholder={ DEFAULT_NO_RESULTS }
						onChange={ ( value ) =>
							setAttributes( { noResults: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...useBlockProps() }>
				{ /* Static preview: the live search only runs on the front end. */ }
				<input
					type="search"
					className="ccs-input"
					placeholder={ placeholder || DEFAULT_PLACEHOLDER }
					readOnly
					tabIndex={ -1 }
				/>
			</div>
		</>
	);
}
