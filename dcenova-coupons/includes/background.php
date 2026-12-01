<?php
/**
 * 2.13.7: jobs that used to need an open admin page now also run in the background (hourly batch, via the real cron):
 * - logos for stores that have none (new stores from the Google Sheet);
 * - banner + product pictures for stores never looked at.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

add_action( 'dcn_hourly_batch', 'dcn_background_media_batch', 40 );
function dcn_background_media_batch() {
	$changed = false;

	// Logos: up to 3 stores without one; each store is tried at most once a week.
	$week_ago = dcn_add_days( dcn_today(), -7 );
	$ids      = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 3,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array( 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ),
				array(
					'relation' => 'OR',
					array( 'key' => '_dcn_logo_tried', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_dcn_logo_tried', 'value' => $week_ago, 'compare' => '<', 'type' => 'DATE' ),
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		update_post_meta( $id, '_dcn_logo_tried', dcn_today() );
		if ( ! get_post_meta( $id, '_dcn_website', true ) || ! function_exists( 'dcn_fetch_store_logo' ) ) {
			continue;
		}
		$r = dcn_fetch_store_logo( $id );
		if ( true === $r ) {
			delete_post_meta( $id, '_dcn_logo_tried' );
			$changed = true;
		}
	}

	// Banner + products: up to 2 stores never looked at (same job as the admin page did).
	if ( function_exists( 'dcn_fetch_store_media' ) ) {
		$todo = get_posts(
			array(
				'post_type'      => 'dcn_store',
				'post_status'    => 'publish',
				'posts_per_page' => 2,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( array( 'key' => '_dcn_media_checked', 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $todo as $id ) {
			dcn_fetch_store_media( $id );
			$changed = true;
		}
	}

	if ( $changed && function_exists( 'dcn_bump_cache_version' ) ) {
		dcn_bump_cache_version();
	}
}

/** Report rows: stores whose logo could not be found by itself (for the Google Sheet). */
function dcn_missing_logo_report_rows() {
	$rows = array();
	$ids  = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array( 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_dcn_logo_tried', 'compare' => 'EXISTS' ),
			),
		)
	);
	foreach ( $ids as $id ) {
		$rows[] = array( 'NO LOGO', get_the_title( $id ), (string) get_post_meta( $id, '_dcn_website', true ), 'Logo could not be taken from the website - upload it in the store\'s "Store logo" box (or it is tried again in a week).' );
	}
	return $rows;
}
