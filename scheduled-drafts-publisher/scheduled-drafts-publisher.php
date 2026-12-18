<?php
/**
 * Plugin Name: Scheduled Drafts Publisher
 * Description: Publishes the oldest draft at a set interval inside a daily time window. Drafts filed under a real category go first; drafts in the default ("Uncategorized") category wait until those run out. Settings → Scheduled Drafts.
 * Version:     1.4
 * Author:      Dmytro Kruhlov
 * License:     GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Settings page ---------- */

add_action( 'admin_menu', 'sdp_add_admin_menu' );
function sdp_add_admin_menu() {
	add_options_page( 'Scheduled Drafts Publisher', 'Scheduled Drafts', 'manage_options', 'scheduled-drafts-publisher', 'sdp_options_page' );
}

function sdp_options_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['sdp_settings_nonce'] ) ) {
		check_admin_referer( 'sdp_save_settings', 'sdp_settings_nonce' );

		update_option( 'sdp_start_time', sdp_sanitize_time( $_POST['sdp_start_time'] ?? '', '10:00' ) );
		update_option( 'sdp_end_time', sdp_sanitize_time( $_POST['sdp_end_time'] ?? '', '20:00' ) );
		update_option( 'sdp_interval', max( 1, (int) ( $_POST['sdp_interval'] ?? 1 ) ) );

		echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
	}

	$start_time = get_option( 'sdp_start_time', '10:00' );
	$end_time   = get_option( 'sdp_end_time', '20:00' );
	$interval   = get_option( 'sdp_interval', 1 );
	$last       = (int) get_option( 'sdp_last_published', 0 );
	?>
	<div class="wrap">
		<h1>Scheduled Drafts Publisher</h1>
		<form method="post" action="">
			<?php wp_nonce_field( 'sdp_save_settings', 'sdp_settings_nonce' ); ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="sdp_start_time">Publish from</label></th>
					<td><input type="time" id="sdp_start_time" name="sdp_start_time" value="<?php echo esc_attr( $start_time ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="sdp_end_time">Publish until</label></th>
					<td><input type="time" id="sdp_end_time" name="sdp_end_time" value="<?php echo esc_attr( $end_time ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="sdp_interval">Interval (hours)</label></th>
					<td><input type="number" id="sdp_interval" name="sdp_interval" value="<?php echo esc_attr( $interval ); ?>" min="1" required></td>
				</tr>
			</table>
			<p>Last published: <?php echo $last ? esc_html( wp_date( 'Y-m-d H:i', $last ) ) : '—'; ?></p>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

function sdp_sanitize_time( $value, $fallback ) {
	$value = sanitize_text_field( wp_unslash( $value ) );
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
}

/* ---------- Publishing ---------- */

function sdp_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( 'Scheduled Drafts Publisher: ' . $message );
	}
}

function sdp_publish_drafts() {
	$start_time = get_option( 'sdp_start_time', '10:00' );
	$end_time   = get_option( 'sdp_end_time', '20:00' );
	$interval   = max( 1, (int) get_option( 'sdp_interval', 1 ) ) * HOUR_IN_SECONDS;

	// Outside the daily window: do nothing.
	$current_time = current_time( 'H:i' );
	if ( $current_time < $start_time || $current_time > $end_time ) {
		return;
	}

	// The cron runs hourly; respect a longer interval (small margin for cron drift).
	$last = (int) get_option( 'sdp_last_published', 0 );
	if ( $last && time() - $last < $interval - 5 * MINUTE_IN_SECONDS ) {
		return;
	}

	$default_category_id = (int) get_option( 'default_category' );
	$query               = array(
		'post_status' => 'draft',
		'numberposts' => 1,
		'orderby'     => 'date',
		'order'       => 'ASC',
	);

	// Categorized drafts first, then the default category.
	$drafts = get_posts( $query + array( 'category__not_in' => array( $default_category_id ) ) );
	if ( empty( $drafts ) ) {
		$drafts = get_posts( $query + array( 'category__in' => array( $default_category_id ) ) );
	}
	if ( empty( $drafts ) ) {
		sdp_log( 'no drafts found.' );
		return;
	}

	$result = wp_update_post(
		array(
			'ID'            => $drafts[0]->ID,
			'post_date'     => current_time( 'mysql' ),
			'post_date_gmt' => current_time( 'mysql', true ),
			'post_status'   => 'publish',
		),
		true
	);

	if ( is_wp_error( $result ) ) {
		sdp_log( 'error: ' . $result->get_error_message() );
		return;
	}
	update_option( 'sdp_last_published', time() );
	sdp_log( 'published post ' . $drafts[0]->ID );
}
add_action( 'sdp_publish_drafts_hourly', 'sdp_publish_drafts' );

/* ---------- Cron lifecycle ---------- */

register_activation_hook( __FILE__, 'sdp_activate' );
function sdp_activate() {
	if ( ! wp_next_scheduled( 'sdp_publish_drafts_hourly' ) ) {
		wp_schedule_event( time(), 'hourly', 'sdp_publish_drafts_hourly' );
	}
}

// Safety net in case the event was lost (e.g. the plugin was updated by copying files).
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'sdp_publish_drafts_hourly' ) ) {
			wp_schedule_event( time(), 'hourly', 'sdp_publish_drafts_hourly' );
		}
	}
);

register_deactivation_hook( __FILE__, 'sdp_deactivate' );
function sdp_deactivate() {
	wp_clear_scheduled_hook( 'sdp_publish_drafts_hourly' );
}
