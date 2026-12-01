<?php
/**
 * Tracked affiliate redirects: /go/c/<coupon-id>/ and /go/s/<store-id>/.
 * Hides long affiliate links and counts clicks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function dcn_register_redirect_rule() {
	add_rewrite_rule( '^go/(c|s)/([0-9]+)/?$', 'index.php?dcn_go_type=$matches[1]&dcn_go_id=$matches[2]', 'top' );
}
add_action( 'init', 'dcn_register_redirect_rule' );

add_filter( 'query_vars', 'dcn_query_vars' );
function dcn_query_vars( $vars ) {
	$vars[] = 'dcn_go_type';
	$vars[] = 'dcn_go_id';
	return $vars;
}

add_action( 'template_redirect', 'dcn_handle_redirect', 1 );
function dcn_handle_redirect() {
	$kind = get_query_var( 'dcn_go_type' );
	$id   = absint( get_query_var( 'dcn_go_id' ) );
	if ( ! $kind || ! $id ) {
		return;
	}
	// 2.14.0: page caches must never keep a /go/ answer.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'dcenova /go/ redirect' );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow', true );

	// 2.14.0: a browser or CDN loading the link ahead of time (prefetch / prerender) is not a click: no redirect
	// (so no affiliate cookie is set before the shopper chooses to go) and nothing is counted. The real click
	// loads the link again normally.
	if ( dcn_is_prefetch_request() ) {
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo 'Prefetch is not allowed for this link.';
		exit;
	}

	// One place decides where the link leads (the buttons on the pages use the same answer).
	$r      = dcn_resolve_target( 'c' === $kind ? 'c' : 's', $id );
	// 2.14.7: the store left the Sheet (its link no longer works or pays): old /go/ links go to its current page or
	// the store list, never to the old affiliate link.
	$gone_store = ! empty( $r['store_id'] ) ? (int) $r['store_id'] : ( 's' === $kind ? $id : 0 );
	if ( $gone_store && get_post_meta( $gone_store, '_dcn_orphan_off', true ) && 'publish' !== get_post_status( $gone_store ) && function_exists( 'dcn_orphan_target_url' ) ) {
		wp_safe_redirect( dcn_orphan_target_url( $gone_store ), 302, 'DCENOVA' );
		exit;
	}
	$target = $r['url'];
	if ( $target ) {
		$target = (string) apply_filters( 'dcn_redirect_target', $target, $kind, $id ); // SubID is added here (extras.php).
		$target = dcn_clean_url( $target );
		if ( ! dcn_valid_target_url( $target ) ) {
			$target = ''; // a filter returned something unusable: go to the store page instead.
		}
	}

	if ( $target ) {
		// Count only a real visit: a valid destination, a person (not a bot), a normal GET request.
		if ( ! dcn_is_bot() && 'HEAD' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
			if ( $r['coupon_id'] ) {
				dcn_bump_clicks( $r['coupon_id'] );
			}
			if ( $r['store_id'] && 'publish' === get_post_status( $r['store_id'] ) ) {
				dcn_bump_clicks( $r['store_id'] );
			}
		}
		wp_redirect( $target, 302, 'DCENOVA' ); // phpcs:ignore WordPress.Security.SafeRedirect -- affiliate links are external by design.
	} else {
		wp_safe_redirect( $r['fallback'] ? $r['fallback'] : home_url( '/' ), 302 );
	}
	exit;
}

/** Prefetch / prerender requests (Chrome speculation rules, Cloudflare Speed Brain, Firefox, Safari). */
function dcn_is_prefetch_request() {
	foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ) as $h ) {
		$v = strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $h ] ?? '' ) ) );
		if ( '' !== $v && ( str_contains( $v, 'prefetch' ) || str_contains( $v, 'prerender' ) || str_contains( $v, 'preview' ) ) ) {
			return true;
		}
	}
	return false;
}

/* WordPress's own speculative loading must never prefetch a /go/ link either. */
add_filter( 'wp_speculation_rules_href_exclude_paths', 'dcn_no_speculation_for_go' );
function dcn_no_speculation_for_go( $paths ) {
	$paths[] = '/go/*';
	return $paths;
}

function dcn_bump_clicks( $post_id ) {
	update_post_meta( $post_id, '_dcn_clicks', (int) get_post_meta( $post_id, '_dcn_clicks', true ) + 1 );
}

function dcn_is_bot() {
	$ua = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
	return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python/', $ua );
}
