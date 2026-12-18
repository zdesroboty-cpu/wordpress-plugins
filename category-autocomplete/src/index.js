import { registerPlugin } from '@wordpress/plugins';
import QuickCategoryPanel from './quick-category-panel';

registerPlugin( 'cac-quick-category', { render: QuickCategoryPanel } );
