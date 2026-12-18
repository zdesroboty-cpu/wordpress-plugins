<?php
/**
 * Plugin Name: Auto Draft from Media
 * Description: Creates a draft post for every uploaded image (JPG, PNG, GIF, WebP) and sets the image as its featured image. The post title is the original file name; category IDs can be passed in the file name: "Title&12,34.jpg".
 * Version:     1.3
 * Author:      Dmytro Kruhlov
 * License:     GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'add_attachment', 'adfm_create_post_from_attachment' );

function adfm_create_post_from_attachment( $attachment_id ) {
	$allowed_mime_types = apply_filters( 'adfm_mime_types', array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ) );
	if ( ! in_array( get_post_mime_type( $attachment_id ), $allowed_mime_types, true ) ) {
		return;
	}

	// WordPress sanitizes the stored file name, so read the original one from the upload request.
	$original_filename = '';
	foreach ( $_FILES as $file ) {
		if ( ! empty( $file['name'] ) && is_string( $file['name'] ) ) {
			$original_filename = wp_unslash( $file['name'] );
			break;
		}
	}
	if ( '' === $original_filename ) {
		$original_filename = basename( get_attached_file( $attachment_id ) );
	}

	$post_title   = $original_filename;
	$category_ids = array();

	// "Title&12,34.jpg" -> title "Title", categories 12 and 34.
	if ( false !== strpos( $original_filename, '&' ) ) {
		list( $post_title, $ids_part ) = explode( '&', $original_filename, 2 );
		$ids_part = pathinfo( $ids_part, PATHINFO_FILENAME );

		foreach ( explode( ',', $ids_part ) as $id ) {
			$id = (int) trim( $id );
			if ( $id > 0 && term_exists( $id, 'category' ) ) {
				$category_ids[] = $id;
			}
		}
	}

	/**
	 * Block editor: return true to also put the image into the post content as a
	 * core/image block, so the post is not empty when opened in Gutenberg.
	 */
	$post_content = '';
	if ( apply_filters( 'adfm_insert_image_block', false, $attachment_id ) ) {
		$post_content = adfm_image_block( $attachment_id );
	}

	/**
	 * Filter the new post's arguments: change post type, status, author, add content, etc.
	 * Return false to skip creating a post for this image.
	 */
	$post_args = apply_filters(
		'adfm_post_args',
		array(
			'post_title'    => sanitize_text_field( pathinfo( $post_title, PATHINFO_FILENAME ) ),
			'post_content'  => $post_content,
			'post_status'   => 'draft',
			'post_author'   => get_current_user_id(),
			'post_category' => $category_ids,
		),
		$attachment_id
	);
	if ( ! $post_args ) {
		return;
	}

	$post_id = wp_insert_post( $post_args );

	if ( $post_id && ! is_wp_error( $post_id ) ) {
		set_post_thumbnail( $post_id, $attachment_id );
	}
}

/**
 * Serialized core/image block, the same markup the block editor saves.
 * Uses the full size: intermediate sizes are not generated yet on add_attachment.
 */
function adfm_image_block( $attachment_id ) {
	$url = wp_get_attachment_url( $attachment_id );
	if ( ! $url ) {
		return '';
	}
	$alt   = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	$attrs = array(
		'id'              => (int) $attachment_id,
		'sizeSlug'        => 'full',
		'linkDestination' => 'none',
	);

	return get_comment_delimited_block_content(
		'core/image',
		$attrs,
		sprintf(
			'<figure class="wp-block-image size-full"><img src="%s" alt="%s" class="wp-image-%d"/></figure>',
			esc_url( $url ),
			esc_attr( $alt ),
			(int) $attachment_id
		)
	);
}
