import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import Edit from './edit';
import './style.scss';
import './editor.scss';

registerBlockType( metadata.name, {
	edit: Edit,
	// Dynamic block: markup comes from render.php, nothing is saved in post content.
	save: () => null,
	example: {
		attributes: {
			placeholder: __( 'Search categories…', 'custom-category-search' ),
		},
	},
} );
