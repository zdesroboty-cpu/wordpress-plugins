<?php
/**
 * Plugin Name: Auto Draft from Media
 * Description: Creates a draft post for every uploaded image (JPG, PNG, GIF, WebP) and sets the image as its featured image. The post title is the original file name; category IDs can be passed in the file name: "Title&12,34.jpg".
 * Version:     1.2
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
	 * Filter the new post's arguments: change post type, status, author, add content, etc.
	 * Return false to skip creating a post for this image.
	 */
	$post_args = apply_filters(
		'adfm_post_args',
		array(
			'post_title'    => sanitize_text_field( pathinfo( $post_title, PATHINFO_FILENAME ) ),
			'post_content'  => '',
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
