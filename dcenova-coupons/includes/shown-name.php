<?php
/**
 * 2.24.3: a store can be SHOWN under another name than its TÊN DỰ ÁN in the Google Sheet (owner, 29/12: "Sea-Gull Watch
 * Official" reads as if the page were the brand's own site; the brand is "Sea-Gull Watch").
 *
 * Only the finished page changes, just before it goes out. The database keeps the Sheet name, so the Sheet sync, the
 * cart-test and Claude tabs (matched by name), the address /store/.../ and the links work as before. The measuring data
 * (data-dcn-track) keeps the old name too, so GA4 reports do not split in two.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Sheet name => name shown to shoppers. */
function dcn_shown_names() {
	return (array) apply_filters( 'dcn_shown_names', array( 'Sea-Gull Watch Official' => 'Sea-Gull Watch' ) );
}

/** Replace the names in a finished page; whatever stands in data-dcn-track="..." stays. */
function dcn_shown_names_in( $html ) {
	foreach ( dcn_shown_names() as $from => $to ) {
		if ( false === strpos( $html, $from ) ) {
			continue;
		}
		$new = preg_replace_callback(
			'/data-dcn-track="[^"]*+"(*SKIP)(*FAIL)|' . preg_quote( $from, '/' ) . '(?![\w-])/',
			function () use ( $to ) {
				return $to;
			},
			$html
		);
		$html = null === $new ? $html : $new; // never lose a page to a regex error
	}
	return $html;
}

add_action( 'template_redirect', 'dcn_shown_names_start', 0 );
function dcn_shown_names_start() {
	if ( ! is_admin() && dcn_shown_names() ) {
		ob_start( 'dcn_shown_names_in' );
	}
}

/** The live search suggestions (REST) show the same name. */
add_filter( 'rest_request_after_callbacks', 'dcn_shown_names_rest', 10, 3 );
function dcn_shown_names_rest( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || '/dcenova/v1/suggest' !== $request->get_route() ) {
		return $response;
	}
	$names = dcn_shown_names();
	$rows  = (array) $response->get_data();
	foreach ( $rows as $i => $row ) {
		if ( isset( $row['n'], $names[ $row['n'] ] ) ) {
			$rows[ $i ]['n'] = $names[ $row['n'] ];
		}
	}
	$response->set_data( $rows );
	return $response;
}
