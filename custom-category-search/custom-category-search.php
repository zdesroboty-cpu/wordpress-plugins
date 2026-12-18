<?php
/**
 * Plugin Name: Custom Category Search
 * Description: Live search over categories with synonyms (term meta "category_synonyms", one per line). Use the [custom_category_search] shortcode.
 * Version:     1.2
 * Author:      Dmytro Kruhlov
 * License:     GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function custom_category_search_enqueue_scripts() {
	wp_enqueue_script( 'custom-category-search-script', plugin_dir_url( __FILE__ ) . 'custom-category-search.js', array( 'jquery' ), '1.2', true );
	wp_localize_script(
		'custom-category-search-script',
		'custom_category_search_ajax',
		array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
		)
	);
	wp_enqueue_style( 'custom-category-search-style', plugin_dir_url( __FILE__ ) . 'custom-category-search.css', array(), '1.2' );
}
add_action( 'wp_enqueue_scripts', 'custom_category_search_enqueue_scripts' );

function custom_category_search_ajax_handler() {
	// Public, read-only search: no nonce, so it keeps working behind page caching.
	$search_query = isset( $_POST['search_query'] ) ? sanitize_text_field( wp_unslash( $_POST['search_query'] ) ) : '';
	if ( mb_strlen( $search_query ) < 3 ) {
		wp_die();
	}

	$categories = get_terms(
		array(
			// Works with any taxonomy, e.g. 'post_tag' or 'product_cat'.
			'taxonomy'   => apply_filters( 'custom_category_search_taxonomy', 'category' ),
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	if ( is_wp_error( $categories ) ) {
		wp_die();
	}

	$found = array(); // term_id => item, one result per category

	foreach ( $categories as $category ) {
		// 1. Match by the category name.
		if ( false !== mb_stripos( $category->name, $search_query ) ) {
			$found[ $category->term_id ] = array( 'name' => $category->name, 'type' => 'main', 'term' => $category );
			continue;
		}

		// 2. Match by a synonym; show the synonym the user typed.
		$synonyms_raw = get_term_meta( $category->term_id, 'category_synonyms', true );
		if ( empty( $synonyms_raw ) ) {
			continue;
		}
		foreach ( array_filter( array_map( 'trim', explode( "\n", $synonyms_raw ) ) ) as $synonym ) {
			if ( false !== mb_stripos( $synonym, $search_query ) ) {
				$found[ $category->term_id ] = array( 'name' => $synonym, 'type' => 'synonym', 'term' => $category );
				break;
			}
		}
	}

	uasort(
		$found,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);

	foreach ( $found as $item ) {
		$link = get_term_link( $item['term'] );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$class = 'synonym' === $item['type'] ? 'category-item synonym-item' : 'category-item';
		printf(
			'<div class="%s"><a href="%s">%s</a></div>',
			esc_attr( $class ),
			esc_url( $link ),
			esc_html( $item['name'] )
		);
	}

	wp_die();
}
add_action( 'wp_ajax_custom_category_search', 'custom_category_search_ajax_handler' );
add_action( 'wp_ajax_nopriv_custom_category_search', 'custom_category_search_ajax_handler' );

function custom_category_search_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'placeholder' => __( 'Search categories…', 'custom-category-search' ),
			'no_results'  => __( 'Nothing found.', 'custom-category-search' ),
		),
		$atts
	);
	ob_start();
	?>
	<div class="custom-category-search-container">
		<input type="text" id="custom-category-search" placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>" autocomplete="off">
		<div id="custom-category-results" class="custom-category-results-dropdown"></div>
		<div id="custom-no-results" style="display: none;"><?php echo esc_html( $atts['no_results'] ); ?></div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'custom_category_search', 'custom_category_search_shortcode' );
