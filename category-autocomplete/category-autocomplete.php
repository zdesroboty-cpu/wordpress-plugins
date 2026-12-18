<?php
/**
 * Plugin Name:       Category Autocomplete
 * Description:       Find-or-create a category in one field. Block editor: a "Quick category" panel in the post sidebar. Classic editor: autocomplete on the "Add New Category" field.
 * Version:           2.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Dmytro Kruhlov
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       category-autocomplete
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Block editor. The panel is React (src/index.js, built to build/) and talks to
 * the core REST API through @wordpress/core-data, so it needs no PHP endpoints:
 * WordPress itself checks that the user may assign and create categories.
 */
add_action(
	'enqueue_block_editor_assets',
	function () {
		$asset_file = __DIR__ . '/build/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'cac-block-editor', plugins_url( 'build/index.js', __FILE__ ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'cac-block-editor', 'category-autocomplete' );
	}
);

/*
 * Classic editor (and sites with the Classic Editor plugin): jQuery UI autocomplete.
 */
function cac_enqueue_classic( $hook ) {
	if ( 'post-new.php' !== $hook && 'post.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
		return; // The block editor gets the React panel instead.
	}
	wp_enqueue_script( 'cac-classic-editor', plugins_url( 'classic-editor.js', __FILE__ ), array( 'jquery', 'jquery-ui-autocomplete' ), '2.0.0', true );
	wp_localize_script(
		'cac-classic-editor',
		'cac_vars',
		array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'cac_nonce' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'cac_enqueue_classic' );

// Returns category names matching the typed term.
function cac_search_categories() {
	check_ajax_referer( 'cac_nonce', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json( array() );
	}

	$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

	$categories = get_terms(
		array(
			'taxonomy'   => 'category',
			'name__like' => $term,
			'hide_empty' => false,
			'number'     => 20,
		)
	);

	wp_send_json( is_wp_error( $categories ) ? array() : wp_list_pluck( $categories, 'name' ) );
}
add_action( 'wp_ajax_cac_search_categories', 'cac_search_categories' );

// Tells the classic editor whether a category with this exact name exists.
function cac_check_category() {
	check_ajax_referer( 'cac_nonce', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json( array( 'exists' => false ) );
	}

	$category_name = isset( $_POST['category_name'] ) ? sanitize_text_field( wp_unslash( $_POST['category_name'] ) ) : '';
	$category      = get_term_by( 'name', $category_name, 'category' );

	wp_send_json(
		$category
			? array( 'exists' => true, 'category_id' => (int) $category->term_id )
			: array( 'exists' => false )
	);
}
add_action( 'wp_ajax_cac_check_category', 'cac_check_category' );
