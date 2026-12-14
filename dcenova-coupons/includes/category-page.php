<?php
/**
 * 2.13: category page in the same style as Coupons / Deals / Stores:
 * dark hero (breadcrumb, intro, real numbers, store logos), best offers first, the category's stores, a short FAQ.
 * 2.17.0: a shopping guide for the category - jump links, cart-tested offers first, buying tips of its stores
 * (tab MẸO MUA), guides that feature its stores, then stores and FAQ.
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
	// 2.17.0: shopping guide for the category - cart-tested offers, the other offers, buying tips, guides, stores, FAQ.
	$tested = dcn_category_tested_offers( $offers );
	$tested_ids = wp_list_pluck( $tested, 'ID' );
	$others = array_values(
		array_filter(
			$offers,
			function ( $o ) use ( $tested_ids ) {
				return ! in_array( $o->ID, $tested_ids, true );
			}
		)
	);
	// Stores: with offers first, the others after them (no label).
	usort(
		$stores,
		function ( $a, $b ) {
			return ( dcn_store_offer_count( $b->ID ) > 0 ) <=> ( dcn_store_offer_count( $a->ID ) > 0 ) ?: strcasecmp( $a->post_title, $b->post_title );
		}
	);
	$tips   = dcn_category_tips_html( $term, $stores );
	$guides = function_exists( 'dcn_guides_for_stores' ) ? dcn_guides_for_stores( wp_list_pluck( $stores, 'ID' ), 6 ) : array();

	$jump = array();
	if ( $tested ) {
		$jump['dcn-tested'] = array( 'Cart-tested', count( $tested ) );
	}
	if ( $others ) {
		$jump['dcn-offers'] = array( $tested ? 'More offers' : 'Offers', count( $others ) );
	}
	if ( $tips ) {
		$jump['dcn-tips'] = array( 'Buying tips', 0 );
	}
	if ( $guides ) {
		$jump['dcn-guides'] = array( 'Guides', count( $guides ) );
	}
	$jump['dcn-stores'] = array( 'Stores', count( $stores ) );
	if ( count( $jump ) > 2 ) {
		$html .= '<nav class="dcn dcn-related dcn-cat-jump" aria-label="On this page"><div class="dcn-related__chips">';
		foreach ( $jump as $anchor => $j ) {
			$html .= '<a class="dcn-related__chip" href="#' . esc_attr( $anchor ) . '">' . esc_html( $j[0] ) . ( $j[1] ? ' <small>' . (int) $j[1] . '</small>' : '' ) . '</a>';
		}
		$html .= '</div></nav>';
	}

	if ( $tested ) {
		$html .= '<div class="dcn" id="dcn-tested"><h2 class="dcn-section-title">' . esc_html( sprintf( '%s offers we tested in a real cart', $term->name ) ) . '</h2>'
			. '<p class="dcn-muted">' . esc_html( sprintf( 'Our team added items to the cart and applied these offers in the last %d days. Each card shows the test date and, when we have it, the cart we tried.', dcn_test_days() ) ) . '</p></div>'
			. dcn_coupon_list_html( $tested );
	}
	if ( $others ) {
		$html .= '<div class="dcn" id="dcn-offers"><h2 class="dcn-section-title">' . esc_html( $tested ? sprintf( 'More %s offers today', $term->name ) : sprintf( 'Best %s offers today', $term->name ) ) . '</h2></div>' . dcn_coupon_list_html( $others );
	}
	$html .= $tips;
	if ( $guides && function_exists( 'dcn_guide_cards_html' ) ) {
		$html .= '<div class="dcn dcn-guides dcn-guides--more" id="dcn-guides"><h2 class="dcn-section-title">' . esc_html( sprintf( '%s shopping guides', $term->name ) ) . '</h2>' . dcn_guide_cards_html( $guides ) . '</div>';
	}
	$html .= '<div class="dcn" id="dcn-stores"><h2 class="dcn-section-title">' . esc_html( sprintf( 'All %s stores (%d)', $term->name, count( $stores ) ) ) . '</h2><div class="dcn-store-grid" data-dcn-geo-sort>';
	foreach ( $stores as $store ) {
		$html .= dcn_store_tile_html( $store );
	}
	$html .= '</div></div>';
	return $html . dcn_category_faq_html( $term, $stores, $offers, $tested );
}

/** 2.17.0: offers applied in a real cart in the last 7 days (biggest saving first, as in $offers). */
function dcn_category_tested_offers( $offers ) {
	if ( ! function_exists( 'dcn_cart_tested' ) ) {
		return array();
	}
	return array_values(
		array_filter(
			$offers,
			function ( $o ) {
				return dcn_cart_tested( $o->ID );
			}
		)
	);
}

/**
 * 2.17.0: "Buying tips for {Category}" - the MẸO MUA tips of the category's stores side by side
 * (stores with most offers first, at most 8). Nothing links out; each store name goes to its store page.
 */
function dcn_category_tips_html( $term, $stores ) {
	if ( ! function_exists( 'dcn_store_tips_fresh' ) ) {
		return '';
	}
	$rows = array();
	foreach ( $stores as $store ) {
		$tips = dcn_store_tips_fresh( $store->ID );
		if ( $tips ) {
			$rows[] = array( $store, $tips );
		}
	}
	if ( ! $rows ) {
		return '';
	}
	usort(
		$rows,
		function ( $a, $b ) {
			return dcn_store_offer_count( $b[0]->ID ) <=> dcn_store_offer_count( $a[0]->ID ) ?: strcasecmp( $a[0]->post_title, $b[0]->post_title );
		}
	);
	$rows   = array_slice( $rows, 0, 8 );
	$labels = dcn_tip_labels();
	$html   = '<style>.dcn .dcn-cat-tips{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;margin:12px 0 0}.dcn .dcn-cat-tips__item{border:1px solid var(--dcn-border);border-radius:12px;padding:14px 16px;background:var(--dcn-card,#fff)}.dcn .dcn-cat-tips__item h3{margin:0 0 6px;font-size:1.05em}.dcn .dcn-cat-tips__item h3 a{color:inherit;text-decoration:none}.dcn .dcn-cat-tips__item ul{margin:0;padding-left:18px}.dcn .dcn-cat-tips__item li{margin:4px 0}</style>';
	$html  .= '<div class="dcn" id="dcn-tips"><section class="dcn-howto dcn-tips"><h2 class="dcn-section-title">' . esc_html( sprintf( 'Buying tips for %s', $term->name ) ) . '</h2>';
	$html  .= '<p class="dcn-muted">Shipping, returns and whether codes can be combined, from each store\'s official website. Policies can change: check them at checkout.</p><div class="dcn-cat-tips">';
	foreach ( $rows as $row ) {
		list( $store, $tips ) = $row;
		$html .= '<div class="dcn-cat-tips__item"><h3><a href="' . esc_url( get_permalink( $store ) ) . '">' . esc_html( get_the_title( $store ) ) . '</a></h3><ul>';
		foreach ( $labels as $k => $label ) {
			if ( ! empty( $tips[ $k ] ) ) {
				$html .= '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $tips[ $k ] ) . '</li>';
			}
		}
		$html .= '</ul>';
		if ( ! empty( $tips['checked'] ) ) {
			$html .= '<p class="dcn-muted">' . esc_html( 'Checked ' . date_i18n( 'M j, Y', strtotime( $tips['checked'] ) ) ) . '</p>';
		}
		$html .= '</div>';
	}
	return $html . '</div></section></div>';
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
function dcn_category_faq_html( $term, $stores, $offers, $tested = array() ) {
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
	if ( $tested ) {
		$names = array();
		foreach ( array_slice( $tested, 0, 3 ) as $t ) {
			$names[] = get_the_title( (int) get_post_meta( $t->ID, '_dcn_store_id', true ) ) . ': ' . html_entity_decode( get_the_title( $t ), ENT_QUOTES, 'UTF-8' );
		}
		$items[] = array(
			sprintf( 'Which %s codes have been tested?', $name ),
			sprintf( '%1$d %2$s applied in a real cart by our team in the last %3$d days, for example %4$s. Each one shows its test date.', count( $tested ), _n( 'offer was', 'offers were', count( $tested ), 'dcenova-coupons' ), dcn_test_days(), implode( '; ', $names ) ),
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
