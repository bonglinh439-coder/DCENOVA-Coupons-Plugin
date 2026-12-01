<?php
/**
 * 2.13: category page in the same style as Coupons / Deals / Stores:
 * dark hero (breadcrumb, intro, real numbers, store logos), best offers first, the category's stores, a short FAQ.
 * A category with no store yet is kept out of Google (noindex) and points to the other categories.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'dcenova_category_page', 'dcn_sc_category_page' );
function dcn_sc_category_page() {
	if ( ! is_tax( 'dcn_category' ) ) {
		return '';
	}
	$term   = get_queried_object();
	$stores = dcn_category_store_posts( $term->term_id );
	$offers = dcn_get_coupons( array( 'category' => $term->slug, 'limit' => 300 ) );
	usort(
		$offers,
		function ( $a, $b ) {
			// Full lists: by saving only (a country-only offer is not pushed under a smaller saving).
			return dcn_offer_strength( $b, false ) <=> dcn_offer_strength( $a, false ) ?: $b->ID <=> $a->ID;
		}
	);
	$html = dcn_category_hero_html( $term, $stores, $offers );
	if ( ! $stores ) {
		return $html . '<div class="dcn"><p class="dcn-empty">We are adding ' . esc_html( $term->name ) . ' stores soon. Meanwhile, see the other categories:</p></div>' . dcn_sc_categories();
	}
	if ( $offers ) {
		$html .= '<div class="dcn"><h2 class="dcn-section-title">Best ' . esc_html( $term->name ) . ' offers today</h2></div>' . dcn_coupon_list_html( $offers );
	}
	// Stores: with offers first, the others after them (no label).
	usort(
		$stores,
		function ( $a, $b ) {
			return ( dcn_store_offer_count( $b->ID ) > 0 ) <=> ( dcn_store_offer_count( $a->ID ) > 0 ) ?: strcasecmp( $a->post_title, $b->post_title );
		}
	);
	$html .= '<div class="dcn"><h2 class="dcn-section-title">' . esc_html( sprintf( 'All %s stores (%d)', $term->name, count( $stores ) ) ) . '</h2><div class="dcn-store-grid" data-dcn-geo-sort>';
	foreach ( $stores as $store ) {
		$html .= dcn_store_tile_html( $store );
	}
	$html .= '</div></div>';
	return $html . dcn_category_faq_html( $term, $stores, $offers );
}

/** Published stores of a category. */
function dcn_category_store_posts( $term_id ) {
	return get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'tax_query'      => array( array( 'taxonomy' => 'dcn_category', 'field' => 'term_id', 'terms' => (int) $term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

function dcn_category_hero_html( $term, $stores, $offers ) {
	$cats  = get_page_by_path( 'categories' );
	$crumb = '<a href="' . esc_url( home_url( '/' ) ) . '">Home</a><span aria-hidden="true">/</span>';
	if ( $cats && 'publish' === $cats->post_status ) {
		$crumb .= '<a href="' . esc_url( get_permalink( $cats ) ) . '">Categories</a><span aria-hidden="true">/</span>';
	}
	$crumb .= '<span aria-current="page">' . esc_html( $term->name ) . '</span>';
	$desc   = trim( wp_strip_all_tags( term_description( $term->term_id, 'dcn_category' ) ) );
	$sub    = '' !== $desc ? $desc : sprintf( 'Coupon codes, deals and free shipping offers from %s stores, with where each offer works. Updated every day.', $term->name );

	$best    = 0;
	$checked = '';
	foreach ( $offers as $o ) {
		$n = dcn_offer_number( $o );
		if ( 'pct' === $n[0] ) {
			$best = max( $best, $n[1] );
		}
		$v = (string) get_post_meta( $o->ID, '_dcn_verified', true );
		$checked = $v > $checked ? $v : $checked;
	}
	$stats = array();
	if ( $offers ) {
		$stats[] = array( count( $offers ), _n( 'active offer', 'active offers', count( $offers ), 'dcenova-coupons' ) );
	}
	if ( $stores ) {
		$stats[] = array( count( $stores ), _n( 'store', 'stores', count( $stores ), 'dcenova-coupons' ) );
	}
	if ( $best ) {
		$stats[] = array( $best . '%', 'top saving' );
	}

	$out  = '<div class="dcn dcn-band dcn-band--dark dcn-phero dcn-phero--category"><div class="dcn-band__inner">';
	$out .= '<nav class="dcn-phero__crumbs" aria-label="Breadcrumb">' . $crumb . '</nav>';
	$out .= '<p class="dcn-phero__eyebrow">' . ( function_exists( 'dcn_category_icon' ) ? dcn_category_icon( $term->slug ) : '' ) . 'Category</p>';
	$out .= '<h1 class="dcn-phero__title">' . esc_html( $term->name ) . ' <span class="dcn-hl">Coupons &amp; Deals</span></h1>';
	$out .= '<p class="dcn-phero__sub">' . esc_html( $sub ) . '</p>';
	if ( $stats ) {
		$out .= '<ul class="dcn-phero__stats">';
		foreach ( $stats as $s ) {
			$out .= '<li><b>' . esc_html( (string) $s[0] ) . '</b><span>' . esc_html( $s[1] ) . '</span></li>';
		}
		$out .= '</ul>';
	}
	if ( $checked ) {
		$out .= '<p class="dcn-phero__live"><i class="dcn-phero__dot" aria-hidden="true"></i>Offers updated <b>' . esc_html( dcn_format_date( $checked ) ) . '</b></p>';
	}
	// Right side: the category's stores with a logo (only when there are enough to fill it).
	$with_logo = array_values(
		array_filter(
			$stores,
			function ( $s ) {
				return has_post_thumbnail( $s->ID );
			}
		)
	);
	usort(
		$with_logo,
		function ( $a, $b ) {
			return dcn_store_offer_count( $b->ID ) <=> dcn_store_offer_count( $a->ID );
		}
	);
	if ( count( $with_logo ) >= 6 ) {
		$ids = wp_list_pluck( array_slice( $with_logo, 0, count( $with_logo ) >= 9 ? 9 : 6 ), 'ID' );
		dcn_prime_store_logos( $ids );
		$art = '<div class="dcn-phero__art dcn-phero__wall" aria-hidden="true">';
		foreach ( $ids as $sid ) {
			$art .= '<a href="' . esc_url( get_permalink( $sid ) ) . '" tabindex="-1" title="' . esc_attr( get_the_title( $sid ) ) . '"' . dcn_logo_box_attrs( $sid, 'dcn-wall__tile' ) . '>' . dcn_store_logo_html( $sid, 'medium' ) . '</a>';
		}
		$art .= '</div>';
		$out  = str_replace( '<div class="dcn-band__inner">', '<div class="dcn-band__inner dcn-phero__grid"><div class="dcn-phero__text">', $out ) . '</div>' . $art;
	}
	return $out . '</div></div>';
}

/** Three questions with real answers from the live numbers (nothing written by hand that can go stale). */
function dcn_category_faq_html( $term, $stores, $offers ) {
	$name  = $term->name;
	$month = wp_date( 'F Y' );
	$items = array();
	$items[] = array(
		sprintf( 'How many %s coupons are there in %s?', $name, $month ),
		$offers ? sprintf( 'There are %1$d active offers from %2$d %3$s stores on %4$s right now. Each one shows the date it was last updated.', count( $offers ), count( $stores ), $name, get_bloginfo( 'name' ) )
			: sprintf( 'There is no active %1$s offer right now. We check the %2$d stores every day and add new offers as soon as we find them.', $name, count( $stores ) ),
	);
	if ( $offers ) {
		$top     = $offers[0];
		$sid     = (int) get_post_meta( $top->ID, '_dcn_store_id', true );
		$items[] = array(
			sprintf( 'What is the best %s offer right now?', $name ),
			sprintf( '%1$s: %2$s. Offers are listed with the biggest saving first.', get_the_title( $sid ), html_entity_decode( get_the_title( $top ), ENT_QUOTES, 'UTF-8' ) ),
		);
	}
	$items[] = array(
		'Do these codes work in my country?',
		'Each offer shows where it works, for example Worldwide, US only or EU only. Codes without a country label have no country limit that we know of.',
	);
	$html = '<div class="dcn dcn-faq"><h2 class="dcn-section-title">' . esc_html( $name ) . ' FAQ</h2>';
	foreach ( $items as $it ) {
		$html .= '<details class="dcn-faq__item"><summary>' . esc_html( $it[0] ) . '</summary><p>' . esc_html( $it[1] ) . '</p></details>';
	}
	return $html . '</div>';
}

/* A category with no store yet: keep it out of Google until it has content. */
add_filter( 'wp_robots', 'dcn_category_robots' );
function dcn_category_robots( $robots ) {
	if ( is_tax( 'dcn_category' ) && ! dcn_category_store_posts( get_queried_object_id() ) ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
}
