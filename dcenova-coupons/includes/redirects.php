<?php
/**
 * 2.13.7: old addresses (from the earlier Laravel site, still in Google) send visitors - and Google - to the matching new page
 * with a permanent (301) redirect. Only addresses that would otherwise show "page not found" are touched.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', 'dcn_old_url_redirect', 1 );
function dcn_old_url_redirect() {
	if ( ! is_404() || is_admin() ) {
		return;
	}
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$key  = strtolower( trim( rawurldecode( $path ), '/' ) );
	if ( '' === $key || strlen( $key ) > 200 ) {
		return;
	}
	$to = dcn_old_url_target( $key );
	if ( $to && untrailingslashit( $to ) !== untrailingslashit( home_url( $path ) ) ) {
		wp_safe_redirect( $to, 301, 'DCENOVA' );
		exit;
	}
}

/** URL of a published page by its path, or ''. */
function dcn_page_url( $slug ) {
	$page = get_page_by_path( $slug );
	return ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : '';
}

/**
 * New address for an old one ("" when there is no good match).
 *
 * @param string $key Lower-case path without slashes at the ends, e.g. "categories/travel".
 */
function dcn_old_url_target( $key ) {
	$pages = apply_filters(
		'dcn_old_url_pages',
		array(
			'authors'              => 'about',
			'author'               => 'about',
			'about-us'             => 'about',
			'our-team'             => 'about',
			'team'                 => 'about',
			'editorial-policy'     => 'how-we-verify-deals',
			'how-we-work'          => 'how-we-verify-deals',
			'contact-us'           => 'contact',
			'terms-of-service'     => 'terms',
			'terms-of-use'         => 'terms',
			'terms-and-conditions' => 'terms',
			'tos'                  => 'terms',
			'privacy'              => 'privacy-policy',
			'cookies'              => 'cookie-policy',
			'cookie'               => 'cookie-policy',
			'disclosure'           => 'affiliate-disclosure',
			'advertise'            => 'partners',
			'partner'              => 'partners',
			'brands'               => 'stores',
			'all-stores'           => 'stores',
			'merchants'            => 'stores',
			'shops'                => 'stores',
			'promo-codes'          => 'coupons',
			'coupon-codes'         => 'coupons',
			'codes'                => 'coupons',
			'offers'               => 'deals',
			'sales'                => 'deals',
			'blog'                 => 'guides',
			'blogs'                => 'guides',
			'news'                 => 'guides',
			'articles'             => 'guides',
			'shopping-guides'      => 'guides',
			'category'             => 'categories',
		)
	);
	if ( isset( $pages[ $key ] ) ) {
		return dcn_page_url( $pages[ $key ] );
	}
	// Same page, different capital letters (e.g. /Categories/).
	$same = dcn_page_url( $key );
	if ( $same ) {
		return $same;
	}

	$parts = explode( '/', $key );
	$first = $parts[0];
	$last  = sanitize_title( end( $parts ) );
	if ( count( $parts ) > 1 && '' !== $last ) {
		if ( in_array( $first, array( 'categories', 'category', 'cat', 'c' ), true ) ) {
			$term = get_term_by( 'slug', $last, 'dcn_category' );
			if ( $term ) {
				$link = get_term_link( $term );
				return is_wp_error( $link ) ? '' : $link;
			}
			return dcn_page_url( 'categories' );
		}
		if ( in_array( $first, array( 'store', 'stores', 'brand', 'brands', 'shop', 'shops', 'merchant', 'coupon', 'coupons', 'promo-code', 'promo-codes', 'deal', 'deals' ), true ) ) {
			$store = get_page_by_path( $last, OBJECT, 'dcn_store' );
			if ( $store && 'publish' === $store->post_status ) {
				return get_permalink( $store );
			}
			return dcn_page_url( in_array( $first, array( 'deal', 'deals' ), true ) ? 'deals' : ( in_array( $first, array( 'coupon', 'coupons', 'promo-code', 'promo-codes' ), true ) ? 'coupons' : 'stores' ) );
		}
		if ( in_array( $first, array( 'blog', 'blogs', 'post', 'posts', 'news', 'guide', 'guides', 'article', 'articles' ), true ) ) {
			$post = get_page_by_path( $last, OBJECT, 'post' );
			if ( $post && 'publish' === $post->post_status ) {
				return get_permalink( $post );
			}
			return dcn_page_url( 'guides' );
		}
		if ( in_array( $first, array( 'author', 'authors' ), true ) ) {
			return dcn_page_url( 'about' );
		}
		if ( isset( $pages[ $first ] ) ) {
			return dcn_page_url( $pages[ $first ] );
		}
	}
	return '';
}
