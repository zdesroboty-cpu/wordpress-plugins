<?php
/**
 * Server-side render of the Category Search block.
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo ccs_render( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ccs_render().
	array_filter(
		array(
			'placeholder' => $attributes['placeholder'] ?? '',
			'no_results'  => $attributes['noResults'] ?? '',
		)
	),
	get_block_wrapper_attributes()
);
