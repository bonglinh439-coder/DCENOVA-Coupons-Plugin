<?php
/**
 * 2.13: internal links that help shoppers (and search engines) move between related pages:
 * - store page  -> the guides that feature the store, and the event page when the store has offers for it,
 * - guide       -> the store pages of every store in the guide.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Store IDs featured in a guide (from its product boxes / offer lists). */
function dcn_guide_store_ids( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return array();
	}
	preg_match_all( '/\[dcenova_(?:product|coupons|store_card)[^\]]*\bstore=["\']([^"\']+)["\']/', (string) $post->post_content, $m );
	$refs = $m[1];
	// 2.17.0: also the stores named in the BÀI VIẾT tab's store column (guides written from the Sheet).
	$listed = (string) get_post_meta( $post->ID, '_dcn_article_stores', true );
	if ( '' !== trim( $listed ) ) {
		$refs = array_merge( $refs, array_filter( array_map( 'trim', preg_split( '/[,;|\n]+/', $listed ) ) ) );
	}
	$ids = array();
	foreach ( array_unique( $refs ) as $ref ) {
		$sid = function_exists( 'dcn_store_id_from' ) ? dcn_store_id_from( $ref ) : 0;
		if ( $sid && 'publish' === get_post_status( $sid ) ) {
			$ids[] = (int) $sid;
		}
	}
	return array_values( array_unique( $ids ) );
}

/** Published guides that feature a store (newest first), cached with the site's cache version. */
function dcn_store_guides( $store_id, $limit = 3 ) {
	$map = json_decode(
		dcn_cached(
			'guide_store_map',
			array(),
			function () {
				$out   = array();
				$posts = get_posts(
					array(
						'post_type'      => 'post',
						'post_status'    => 'publish',
						'posts_per_page' => 200,
						'orderby'        => 'date',
						'order'          => 'DESC',
					)
				);
				foreach ( $posts as $p ) {
					foreach ( dcn_guide_store_ids( $p ) as $sid ) {
						$out[ $sid ][] = $p->ID;
					}
				}
				return wp_json_encode( $out );
			}
		),
		true
	);
	$ids = isset( $map[ $store_id ] ) ? array_slice( (array) $map[ $store_id ], 0, $limit ) : array();
	return array_filter( array_map( 'get_post', $ids ) );
}

/** 2.17.0: guides that feature any of these stores, newest first, each once. */
function dcn_guides_for_stores( $store_ids, $limit = 6 ) {
	$posts = array();
	foreach ( (array) $store_ids as $sid ) {
		foreach ( dcn_store_guides( (int) $sid, 50 ) as $g ) {
			$posts[ $g->ID ] = $g;
		}
	}
	$posts = array_filter(
		$posts,
		function ( $p ) {
			return 'publish' === $p->post_status;
		}
	);
	usort(
		$posts,
		function ( $a, $b ) {
			return strcmp( $b->post_date, $a->post_date ) ?: $b->ID <=> $a->ID;
		}
	);
	return array_slice( $posts, 0, max( 1, (int) $limit ) );
}

/* Store page: "Guides with {Store}" and the event the store has offers for. */
add_filter( 'dcn_store_after_offers', 'dcn_store_related_links', 30, 3 );
function dcn_store_related_links( $html, $store_id, $name ) {
	$links = '';
	foreach ( dcn_store_guides( $store_id ) as $g ) {
		$links .= '<li><a href="' . esc_url( get_permalink( $g ) ) . '">' . esc_html( get_the_title( $g ) ) . '</a></li>';
	}
	$event = '';
	if ( function_exists( 'dcn_active_events' ) ) {
		foreach ( dcn_active_events() as $e ) {
			if ( dcn_get_coupons( array( 'store' => $store_id, 'event' => implode( ',', $e['tags'] ), 'limit' => 1 ) ) ) {
				$event = '<p class="dcn-related__event"><span aria-hidden="true">' . $e['emoji'] . '</span> ' . esc_html( $name ) . ' is part of our <a href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['name'] . ' ' . $e['year'] ) . ' deals</a>.</p>';
				break;
			}
		}
	}
	if ( '' === $links && '' === $event ) {
		return $html;
	}
	return $html . '<section class="dcn-related">' . $event . ( $links ? '<h2 class="dcn-section-title">Guides with ' . esc_html( $name ) . '</h2><ul class="dcn-related__list">' . $links . '</ul>' : '' ) . '</section>';
}

/* Guide: links to the store pages of the stores in it, at the end. */
add_filter( 'the_content', 'dcn_guide_store_links', 30 );
function dcn_guide_store_links( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$ids = dcn_guide_store_ids( get_the_ID() );
	if ( ! $ids ) {
		return $content;
	}
	$chips = '';
	foreach ( $ids as $sid ) {
		$count  = dcn_store_offer_count( $sid );
		$chips .= '<a class="dcn-related__chip" href="' . esc_url( get_permalink( $sid ) ) . '">' . esc_html( get_the_title( $sid ) ) . ( $count ? ' <small>' . esc_html( sprintf( _n( '%d offer', '%d offers', $count, 'dcenova-coupons' ), $count ) ) . '</small>' : '' ) . '</a>';
	}
	return $content . '<div class="dcn dcn-related dcn-related--guide"><h2 class="dcn-section-title">All codes for the stores in this guide</h2><div class="dcn-related__chips">' . $chips . '</div></div>';
}
