<?php
/**
 * Plugin Name: Category Autocomplete
 * Description: Adds autocomplete to the "Add New Category" field in the classic post editor. An existing category gets checked; a new one gets created.
 * Version:     1.0
 * Author:      Dmytro Kruhlov
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cac_enqueue_scripts( $hook ) {
	if ( 'post-new.php' !== $hook && 'post.php' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'cac-autocomplete', plugins_url( 'cac-autocomplete.js', __FILE__ ), array( 'jquery', 'jquery-ui-autocomplete' ), '1.0', true );
	wp_localize_script(
		'cac-autocomplete',
		'cac_vars',
		array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'cac_nonce' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'cac_enqueue_scripts' );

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

// Tells the editor whether a category with this exact name exists.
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
