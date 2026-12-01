<?php
/**
 * 2.11.1: long jobs (logos, banners & products) run in short steps and the page carries on by itself
 * until everything is done. One click; keep the page open. Each step stops after ~20 seconds so
 * hosting never times out.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function dcn_queue_key() {
	return 'dcn_queue_' . get_current_user_id();
}

/**
 * Start a job.
 * $mode: 'logo' (missing logos), 'logo_force' (look again for a colour logo), 'media' (banner + products).
 * $urls: optional store_id => logo url (from the CSV).
 * $then_media: after the logos, carry on with banners & products for the same stores.
 */
function dcn_queue_start( $mode, $ids, $urls = array(), $then_media = false, $all = null ) {
	$ids = array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
	$all = null === $all ? $ids : array_values( array_map( 'absint', (array) $all ) );
	if ( ! $ids ) {
		return false;
	}
	set_transient(
		dcn_queue_key(),
		array(
			'mode'   => $mode,
			'ids'    => $ids,
			'all'    => $all,
			'urls'   => (array) $urls,
			'then'   => $then_media,
			'total'  => count( $ids ),
			'done'   => 0,
			'had'    => 0,
			'failed' => array(),
			'note'   => '',
		),
		DAY_IN_SECONDS
	);
	return true;
}

function dcn_queue_run_url() {
	return add_query_arg( array( 'action' => 'dcn_queue_run', '_wpnonce' => wp_create_nonce( 'dcn_queue_run' ) ), admin_url( 'admin-post.php' ) );
}

/** Do as much as fits in ~20 seconds. */
function dcn_queue_step() {
	$q = get_transient( dcn_queue_key() );
	if ( ! $q || empty( $q['ids'] ) ) {
		return $q;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 90 );
	}
	$start = microtime( true );
	while ( $q['ids'] && microtime( true ) - $start < (float) apply_filters( 'dcn_queue_seconds', 20 ) ) {
		$id = array_shift( $q['ids'] );
		if ( ! current_user_can( 'edit_post', $id ) || 'dcn_store' !== get_post_type( $id ) ) {
			continue;
		}
		if ( 'media' === $q['mode'] ) {
			dcn_fetch_store_media( $id );
			if ( ! get_post_meta( $id, '_dcn_banner_id', true ) && ! get_post_meta( $id, '_dcn_products', true ) ) {
				$q['failed'][] = get_the_title( $id );
			} else {
				++$q['done'];
			}
			continue;
		}
		$force = 'logo_force' === $q['mode'];
		if ( has_post_thumbnail( $id ) && ! $force ) {
			++$q['had'];
			if ( ! get_post_meta( $id, '_dcn_brand_color', true ) ) {
				dcn_detect_brand_color( $id );
			}
			continue;
		}
		$url = isset( $q['urls'][ $id ] ) ? (string) $q['urls'][ $id ] : '';
		if ( true === dcn_fetch_store_logo( $id, $url, $force ) ) {
			++$q['done'];
		} else {
			$q['failed'][] = get_the_title( $id );
		}
	}
	// Logos finished: go straight on to banners & products when asked.
	if ( ! $q['ids'] && ! empty( $q['then'] ) && 'media' !== $q['mode'] ) {
		$todo = array();
		foreach ( $q['all'] as $id ) {
			if ( ! get_post_meta( $id, '_dcn_media_checked', true ) || ! dcn_store_photo_id( $id ) ) {
				$todo[] = $id;
			}
		}
		$q['note'] = sprintf( 'Logos: %d added, %d already had one.', $q['done'], $q['had'] ) . ( $q['failed'] ? ' No logo found for: ' . implode( ', ', $q['failed'] ) . '.' : '' );
		if ( $todo ) {
			$q = array_merge(
				$q,
				array(
					'mode'   => 'media',
					'ids'    => $todo,
					'all'    => $todo,
					'then'   => false,
					'total'  => count( $todo ),
					'done'   => 0,
					'had'    => 0,
					'failed' => array(),
				)
			);
		}
	}
	dcn_bump_cache_version();
	set_transient( dcn_queue_key(), $q, DAY_IN_SECONDS );
	return $q;
}

add_action( 'admin_post_dcn_queue_run', 'dcn_queue_run' );
function dcn_queue_run() {
	check_admin_referer( 'dcn_queue_run' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Not allowed.' );
	}
	dcn_queue_step();
	wp_safe_redirect( admin_url( 'edit.php?post_type=dcn_store&dcn_queue=1' ) );
	exit;
}

add_action( 'admin_post_dcn_queue_stop', 'dcn_queue_stop' );
function dcn_queue_stop() {
	check_admin_referer( 'dcn_queue_stop' );
	delete_transient( dcn_queue_key() );
	wp_safe_redirect( admin_url( 'edit.php?post_type=dcn_store' ) );
	exit;
}

/* Progress box: shown on every admin page while a job is waiting; it carries on by itself. */
add_action( 'admin_notices', 'dcn_queue_notice' );
function dcn_queue_notice() {
	$q = get_transient( dcn_queue_key() );
	if ( ! $q ) {
		return;
	}
	$label = 'media' === $q['mode'] ? 'Getting banners &amp; products from the store websites' : 'Getting store logos';
	if ( $q['ids'] ) {
		$left = count( $q['ids'] );
		$did  = $q['total'] - $left;
		$pct  = $q['total'] ? round( 100 * $did / $q['total'] ) : 0;
		echo '<div class="notice notice-info dcn-queue"><p><strong>' . $label . '&hellip;</strong> ' . esc_html( sprintf( '%d of %d stores done. This continues by itself - keep this page open.', $did, $q['total'] ) ) // phpcs:ignore WordPress.Security.EscapeOutput
			. ' <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dcn_queue_stop' ), 'dcn_queue_stop' ) ) . '">Stop</a></p>'
			. '<div style="height:8px;background:#e5e7eb;border-radius:9px;overflow:hidden;margin:0 0 10px;max-width:520px"><div style="height:100%;width:' . (int) $pct . '%;background:#16a34a"></div></div>'
			. ( $q['note'] ? '<p>' . esc_html( $q['note'] ) . '</p>' : '' ) . '</div>';
		echo '<script>setTimeout(function(){location.href=' . wp_json_encode( dcn_queue_run_url() ) . ';},700);</script>';
		return;
	}
	// Finished: show the summary once.
	delete_transient( dcn_queue_key() );
	if ( 'media' === $q['mode'] ) {
		$msg = sprintf( 'Done. Banner or products found for %d stores.', $q['done'] );
		if ( $q['failed'] ) {
			$msg .= ' Nothing found for: ' . implode( ', ', $q['failed'] ) . ' (these keep their logo and codes; their website may not be a Shopify store).';
		}
	} else {
		$msg = sprintf( 'Done. Logos added: %d. Already had a logo: %d.', $q['done'], $q['had'] );
		if ( $q['failed'] ) {
			$msg .= ' No logo found for: ' . implode( ', ', $q['failed'] ) . '. Add these by hand (Store logo box on the store page).';
		}
	}
	echo '<div class="notice notice-success is-dismissible"><p>' . ( $q['note'] ? esc_html( $q['note'] ) . '<br>' : '' ) . '<strong>' . esc_html( $msg ) . '</strong></p></div>';
}
