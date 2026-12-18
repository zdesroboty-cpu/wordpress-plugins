<?php
/**
 * Plugin Name:       Custom Category Search
 * Description:       Live search over categories with synonyms. Use the "Category Search" block or the [custom_category_search] shortcode.
 * Version:           2.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Dmytro Kruhlov
 * License:           GPLv2 or later
 * Text Domain:       custom-category-search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CCS_BLOCK = 'ccs/category-search';
const CCS_META  = 'category_synonyms';

/**
 * Taxonomy to search. Filterable, e.g. 'post_tag' or 'product_cat'.
 */
function ccs_taxonomy() {
	return apply_filters( 'custom_category_search_taxonomy', 'category' );
}

/*
 * Block: registered from build/block.json. Its view script and style are also
 * reused by the shortcode, so both share one front end.
 */
add_action(
	'init',
	function () {
		register_block_type( __DIR__ . '/build' );
	}
);

/**
 * Finds terms whose name or one of the synonyms contains $query.
 * One result per term; a synonym match returns the synonym the visitor typed.
 *
 * @param string $query Search string, at least 3 characters.
 * @return array[] List of [ 'name' => string, 'url' => string, 'synonym' => bool ].
 */
function ccs_find_terms( $query ) {
	$terms = get_terms(
		array(
			'taxonomy'   => ccs_taxonomy(),
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}

	$found = array();
	foreach ( $terms as $term ) {
		// Term names are stored HTML-encoded ("Cats &amp; Dogs"); the client renders plain text.
		$name = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		if ( false !== mb_stripos( $name, $query ) ) {
			$found[] = array( 'name' => $name, 'term' => $term, 'synonym' => false );
			continue;
		}
		foreach ( ccs_get_synonyms( $term->term_id ) as $synonym ) {
			if ( false !== mb_stripos( $synonym, $query ) ) {
				$found[] = array( 'name' => $synonym, 'term' => $term, 'synonym' => true );
				break;
			}
		}
	}

	usort(
		$found,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);

	$results = array();
	foreach ( $found as $item ) {
		$url = get_term_link( $item['term'] );
		if ( ! is_wp_error( $url ) ) {
			$results[] = array(
				'name'    => $item['name'],
				'url'     => $url,
				'synonym' => $item['synonym'],
			);
		}
	}
	return $results;
}

function ccs_get_synonyms( $term_id ) {
	$raw = (string) get_term_meta( $term_id, CCS_META, true );
	return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
}

/*
 * REST endpoint: GET /wp-json/ccs/v1/search?q=kitten
 * Public and read-only, so no nonce: it keeps working behind page caching.
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'ccs/v1',
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 3,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					return rest_ensure_response( ccs_find_terms( $request['q'] ) );
				},
			)
		);
	}
);

/**
 * Markup shared by the block and the shortcode.
 *
 * @param array  $args               placeholder, no_results.
 * @param string $wrapper_attributes Extra attributes for the wrapper (from the block).
 */
function ccs_render( $args, $wrapper_attributes = 'class="wp-block-ccs-category-search"' ) {
	$args = wp_parse_args(
		$args,
		array(
			'placeholder' => __( 'Search categories…', 'custom-category-search' ),
			'no_results'  => __( 'Nothing found.', 'custom-category-search' ),
		)
	);
	$list_id = wp_unique_id( 'ccs-results-' );

	ob_start();
	?>
	<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by get_block_wrapper_attributes(). ?> data-endpoint="<?php echo esc_url( rest_url( 'ccs/v1/search' ) ); ?>">
		<input type="search" class="ccs-input" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" aria-label="<?php echo esc_attr( $args['placeholder'] ); ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-autocomplete="list">
		<ul id="<?php echo esc_attr( $list_id ); ?>" class="ccs-results" role="listbox" hidden></ul>
		<p class="ccs-empty" role="status" hidden><?php echo esc_html( $args['no_results'] ); ?></p>
	</div>
	<?php
	return ob_get_clean();
}

/*
 * Shortcode, kept for sites that used version 1.x:
 * [custom_category_search placeholder="I'm looking for…" no_results="Nothing found."]
 */
add_shortcode(
	'custom_category_search',
	function ( $atts ) {
		$atts = shortcode_atts( array( 'placeholder' => '', 'no_results' => '' ), $atts );
		wp_enqueue_script( generate_block_asset_handle( CCS_BLOCK, 'viewScript' ) );
		wp_enqueue_style( generate_block_asset_handle( CCS_BLOCK, 'style' ) );
		return ccs_render( array_filter( $atts ) );
	}
);

/*
 * "Synonyms" field on the term add/edit screens, one synonym per line.
 */
add_action(
	'admin_init',
	function () {
		$taxonomy = ccs_taxonomy();
		add_action( "{$taxonomy}_add_form_fields", 'ccs_synonyms_field_add' );
		add_action( "{$taxonomy}_edit_form_fields", 'ccs_synonyms_field_edit' );
		add_action( "created_{$taxonomy}", 'ccs_save_synonyms' );
		add_action( "edited_{$taxonomy}", 'ccs_save_synonyms' );
	}
);

function ccs_synonyms_field_add() {
	wp_nonce_field( 'ccs_synonyms', 'ccs_synonyms_nonce' );
	?>
	<div class="form-field">
		<label for="ccs-synonyms"><?php esc_html_e( 'Synonyms', 'custom-category-search' ); ?></label>
		<textarea name="ccs_synonyms" id="ccs-synonyms" rows="4"></textarea>
		<p><?php esc_html_e( 'One per line. Visitors find this category by any of them.', 'custom-category-search' ); ?></p>
	</div>
	<?php
}

function ccs_synonyms_field_edit( $term ) {
	wp_nonce_field( 'ccs_synonyms', 'ccs_synonyms_nonce' );
	?>
	<tr class="form-field">
		<th scope="row"><label for="ccs-synonyms"><?php esc_html_e( 'Synonyms', 'custom-category-search' ); ?></label></th>
		<td>
			<textarea name="ccs_synonyms" id="ccs-synonyms" rows="4"><?php echo esc_textarea( implode( "\n", ccs_get_synonyms( $term->term_id ) ) ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One per line. Visitors find this category by any of them.', 'custom-category-search' ); ?></p>
		</td>
	</tr>
	<?php
}

function ccs_save_synonyms( $term_id ) {
	if ( ! isset( $_POST['ccs_synonyms'], $_POST['ccs_synonyms_nonce'] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['ccs_synonyms_nonce'] ), 'ccs_synonyms' )
		|| ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$lines = array_filter( array_map( 'sanitize_text_field', explode( "\n", wp_unslash( $_POST['ccs_synonyms'] ) ) ) );
	update_term_meta( $term_id, CCS_META, implode( "\n", $lines ) );
}
