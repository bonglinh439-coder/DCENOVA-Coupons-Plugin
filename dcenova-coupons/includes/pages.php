<?php
/**
 * Listing pages (Stores, Categories, Coupons, Deals, Guides): dark hero header with real numbers,
 * richer category cards, and a filter + sort bar for the coupon lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Listing pages: slug => [ eyebrow, icon key, default subtitle ]. */
function dcn_listing_page_info() {
	return apply_filters(
		'dcn_listing_page_info',
		array(
			'stores'     => array( 'Store directory', 'stores', 'Browse every store on DCENOVA from A to Z.' ),
			'categories' => array( 'Shop by category', 'categories', 'Find stores and offers by category.' ),
			'coupons'    => array( 'Coupon codes', 'coupons', 'The latest coupon codes from our partner stores.' ),
			'deals'      => array( 'Deals & sales', 'deals', 'Sales, free shipping, sign-up offers and free trials - no code needed.' ),
			'guides'     => array( 'Shopping guides', 'guides', 'Honest buying guides that help you pick the right product and pay less.' ),
		)
	);
}

/** Slug of the listing page being viewed, or ''. */
function dcn_current_listing_page() {
	if ( ! is_page() ) {
		return '';
	}
	$post = get_queried_object();
	if ( ! $post || empty( $post->post_name ) ) {
		return '';
	}
	return isset( dcn_listing_page_info()[ $post->post_name ] ) ? $post->post_name : '';
}

/** First paragraph of the page text (the short intro), used as the hero subtitle. */
function dcn_listing_intro( $post ) {
	if ( preg_match( '#^\s*(?:<!--[^>]*-->\s*)?<p[^>]*>(.*?)</p>#s', (string) $post->post_content, $m ) ) {
		$text = trim( wp_strip_all_tags( $m[1] ) );
		if ( '' !== $text && strlen( $text ) < 260 ) {
			return $text;
		}
	}
	return '';
}

/* Swap the plain page title for the hero. */
add_filter( 'render_block_core/post-title', 'dcn_listing_title_block', 20, 2 );
function dcn_listing_title_block( $html, $block ) {
	static $done = false;
	$slug = dcn_current_listing_page();
	if ( ! $slug || $done || ! empty( $block['attrs']['isLink'] ) || false === strpos( $html, '<h1' ) ) {
		return $html;
	}
	$done = true;
	return dcn_listing_hero( $slug );
}

/* The intro paragraph now lives in the hero; drop it from the page text. */
add_filter( 'the_content', 'dcn_listing_drop_intro', 20 );
function dcn_listing_drop_intro( $content ) {
	if ( ! wp_is_block_theme() || ! in_the_loop() || ! is_main_query() || ! dcn_current_listing_page() || '' === dcn_listing_intro( get_queried_object() ) ) {
		return $content;
	}
	return preg_replace( '#^\s*<p[^>]*>.*?</p>#s', '', $content, 1 );
}

/**
 * 2.16.0: a heading that says what the page holds ("Stores" alone tells Google little). The breadcrumb and the menu
 * keep the page's short name.
 */
function dcn_listing_h1( $slug, $fallback ) {
	$map = array(
		'stores'  => 'All Stores A-Z: Coupons & Promo Codes',
		'coupons' => 'Coupon Codes & Promo Codes for ' . gmdate( 'F Y' ),
		'deals'   => 'Today\'s Deals & Free Shipping Offers',
	);
	return (string) apply_filters( 'dcn_listing_h1', $map[ $slug ] ?? html_entity_decode( (string) $fallback, ENT_QUOTES, 'UTF-8' ), $slug );
}

/** Hero HTML for a listing page. */
function dcn_listing_hero( $slug ) {
	$post  = get_queried_object();
	$pages = dcn_listing_page_info();
	$sub   = dcn_listing_intro( $post );
	$sub   = '' !== $sub ? $sub : $pages[ $slug ][2];
	$stats = json_decode(
		dcn_cached(
			'listing_stats',
			array( 'slug' => $slug ),
			function () use ( $slug ) {
				return wp_json_encode( dcn_listing_stats( array( 'slug' => $slug ) ) );
			}
		),
		true
	);
	$stats = is_array( $stats ) ? $stats : array();

	$out  = '<div class="dcn dcn-band dcn-band--dark dcn-phero dcn-phero--' . esc_attr( $slug ) . '"><div class="dcn-band__inner">';
	$out .= '<nav class="dcn-phero__crumbs" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a><span aria-hidden="true">/</span><span aria-current="page">' . esc_html( get_the_title( $post ) ) . '</span></nav>';
	$out .= '<p class="dcn-phero__eyebrow">' . ( function_exists( 'dcn_nav_icon' ) ? dcn_nav_icon( $pages[ $slug ][1] ) : '' ) . esc_html( $pages[ $slug ][0] ) . '</p>';
	$out .= '<h1 class="dcn-phero__title">' . esc_html( dcn_listing_h1( $slug, get_the_title( $post ) ) ) . '</h1>';
	$out .= '<p class="dcn-phero__sub">' . esc_html( $sub ) . '</p>';
	if ( in_array( $slug, array( 'coupons', 'deals' ), true ) ) {
		$ph   = 'coupons' === $slug ? __( 'Type a store name…', 'dcenova-coupons' ) : __( 'Search deals by store or product', 'dcenova-coupons' );
		$out .= '<form class="dcn-phero__search" role="search" data-dcn-hsearch onsubmit="return false"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>'
			. '<input type="search" placeholder="' . esc_attr( $ph ) . '" aria-label="' . esc_attr( $ph ) . '" autocomplete="off"><button type="submit" class="dcn-btn">' . esc_html__( 'Find', 'dcenova-coupons' ) . '</button></form>';
	}
	if ( $stats ) {
		$out .= '<ul class="dcn-phero__stats">';
		foreach ( $stats as $stat ) {
			if ( 'last checked' === $stat[1] ) {
				$live = '<p class="dcn-phero__live"><i class="dcn-phero__dot" aria-hidden="true"></i>' . esc_html__( 'Offers updated', 'dcenova-coupons' ) . ' <b>' . esc_html( $stat[0] ) . '</b></p>';
				continue;
			}
			$out .= '<li><b>' . esc_html( $stat[0] ) . '</b><span>' . esc_html( $stat[1] ) . '</span></li>';
		}
		$out .= '</ul>' . ( isset( $live ) ? $live : '' );
	}
	// 2.12.5: real offers / logos on the right so the hero is not half empty.
	$art = dcn_cached(
		'listing_art',
		array( 'slug' => $slug ),
		function () use ( $slug ) {
			return dcn_listing_art( $slug );
		}
	);
	if ( '' !== $art ) {
		$out = str_replace( '<div class="dcn-band__inner">', '<div class="dcn-band__inner dcn-phero__grid"><div class="dcn-phero__text">', $out ) . '</div>' . $art;
	}
	return $out . '</div></div>';
}

/** Right side of a listing hero: top 3 offers as tickets (coupons/deals) or a wall of store logos. */
function dcn_listing_art( $slug ) {
	if ( in_array( $slug, array( 'coupons', 'deals' ), true ) ) {
		$list = dcn_get_coupons(
			array(
				'type'  => 'coupons' === $slug ? 'code' : 'deal',
				'limit' => 300,
			)
		);
		$rank = array();
		foreach ( $list as $c ) {
			$sid = (int) get_post_meta( $c->ID, '_dcn_store_id', true );
			if ( ! $sid || 'publish' !== get_post_status( $sid ) ) {
				continue;
			}
			// 2.13: same rule as the homepage - biggest checked saving first, offers for every country before country-only ones.
			$score = function_exists( 'dcn_offer_strength' ) ? dcn_offer_strength( $c ) : 0;
			if ( ! isset( $rank[ $sid ] ) || $score > $rank[ $sid ][0] ) {
				$rank[ $sid ] = array( $score, $c );
			}
		}
		$rank = array_filter(
			$rank,
			function ( $r ) {
				return $r[0] > 0;
			}
		);
		if ( count( $rank ) < 2 ) {
			return dcn_listing_art( 'stores' );
		}
		uasort(
			$rank,
			function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);
		$rank = array_slice( $rank, 0, 3, true );
		dcn_prime_store_logos( array_keys( $rank ) );
		$html = '<div class="dcn-phero__art dcn-phero__tickets" aria-hidden="true">';
		$i    = 0;
		foreach ( $rank as $sid => $row ) {
			$c                   = $row[1];
			list( $big, $small ) = dcn_offer_value( $c );
			$title               = html_entity_decode( get_the_title( $c ), ENT_QUOTES, 'UTF-8' );
			$html               .= '<a class="dcn-ticket dcn-ticket--' . ( ++$i ) . '" href="' . esc_url( get_permalink( $sid ) ) . '" tabindex="-1">';
			$html               .= '<span class="dcn-ticket__val"><b>' . esc_html( $big ) . '</b>' . ( $small ? '<small>' . esc_html( $small ) . '</small>' : '' ) . '</span>';
			$html               .= '<span class="dcn-ticket__body"><span class="dcn-ticket__store"><span' . dcn_logo_box_attrs( $sid, 'dcn-ticket__logo' ) . '>' . dcn_store_logo_html( $sid, 'medium' ) . '</span>' . esc_html( get_the_title( $sid ) ) . '</span>';
			$html               .= '<span class="dcn-ticket__title">' . esc_html( wp_trim_words( $title, 9, '…' ) ) . '</span>';
			$html               .= '<span class="dcn-ticket__cta">' . ( 'coupons' === $slug ? '<i>••••••</i>' . esc_html__( 'Get code', 'dcenova-coupons' ) : esc_html__( 'Get deal', 'dcenova-coupons' ) ) . '</span></span></a>';
		}
		return $html . '</div>';
	}
	// Stores, categories, guides: the 9 stores with the most offers.
	$savings = dcn_all_store_savings();
	uasort(
		$savings,
		function ( $a, $b ) {
			return $b['count'] - $a['count'] ?: $b['pct'] - $a['pct'];
		}
	);
	// Stores with a real logo first: a wall of letters looks empty.
	$keys = array_keys( $savings );
	usort(
		$keys,
		function ( $a, $b ) use ( $keys ) {
			$la = has_post_thumbnail( $a ) ? 0 : 1;
			$lb = has_post_thumbnail( $b ) ? 0 : 1;
			return $la - $lb ?: array_search( $a, $keys, true ) - array_search( $b, $keys, true );
		}
	);
	$savings = array_flip( $keys );
	$ids = array();
	foreach ( array_keys( $savings ) as $sid ) {
		if ( 'publish' === get_post_status( $sid ) ) {
			$ids[] = (int) $sid;
		}
		if ( count( $ids ) >= 9 ) {
			break;
		}
	}
	if ( count( $ids ) < 6 ) {
		return '';
	}
	$ids = array_slice( $ids, 0, count( $ids ) >= 9 ? 9 : 6 );
	dcn_prime_store_logos( $ids );
	$html = '<div class="dcn-phero__art dcn-phero__wall" aria-hidden="true">';
	foreach ( $ids as $sid ) {
		$html .= '<a href="' . esc_url( get_permalink( $sid ) ) . '" tabindex="-1" title="' . esc_attr( get_the_title( $sid ) ) . '"' . substr( dcn_logo_box_attrs( $sid, 'dcn-wall__tile' ), 0 ) . '>' . dcn_store_logo_html( $sid, 'medium' ) . '</a>';
	}
	return $html . '</div>';
}

/** Real numbers for the hero: [ [ big, label ], ... ]. Nothing made up; zeros are left out. */
function dcn_listing_stats( $args ) {
	global $wpdb;
	$slug     = $args['slug'];
	$savings  = dcn_all_store_savings();
	$stores   = (int) wp_count_posts( 'dcn_store' )->publish;
	$offers   = array_sum( wp_list_pluck( $savings, 'count' ) );
	$cats     = count( array_filter( dcn_category_store_counts() ) );
	$best_pct = $savings ? max( wp_list_pluck( $savings, 'pct' ) ) : 0;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$checked = (string) $wpdb->get_var( "SELECT MAX(m.meta_value) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'dcn_coupon' AND p.post_status = 'publish' WHERE m.meta_key = '_dcn_verified' AND m.meta_value <> ''" );
	$checked = $checked && $checked <= dcn_today() ? $checked : '';

	$n     = function ( $num ) {
		return number_format_i18n( $num );
	};
	$stats = array();
	switch ( $slug ) {
		case 'stores':
			$stats = array( array( $n( $stores ), _n( 'store', 'stores', $stores, 'dcenova-coupons' ) ), array( $n( $offers ), _n( 'active offer', 'active offers', $offers, 'dcenova-coupons' ) ), array( $n( $cats ), _n( 'category', 'categories', $cats, 'dcenova-coupons' ) ) );
			break;
		case 'categories':
			$stats = array( array( $n( $cats ), _n( 'category', 'categories', $cats, 'dcenova-coupons' ) ), array( $n( $stores ), _n( 'store', 'stores', $stores, 'dcenova-coupons' ) ), array( $n( $offers ), _n( 'active offer', 'active offers', $offers, 'dcenova-coupons' ) ) );
			break;
		case 'coupons':
		case 'deals':
			$list  = dcn_get_coupons(
				array(
					'type'  => 'coupons' === $slug ? 'code' : 'deal',
					'limit' => 300,
				)
			);
			$count = count( $list );
			$from  = count( array_unique( array_map( function ( $c ) { return (int) get_post_meta( $c->ID, '_dcn_store_id', true ); }, $list ) ) ); // phpcs:ignore
			$stats = array(
				array( $n( $count ), 'coupons' === $slug ? _n( 'active code', 'active codes', $count, 'dcenova-coupons' ) : _n( 'active deal', 'active deals', $count, 'dcenova-coupons' ) ),
				array( $n( $from ), _n( 'store', 'stores', $from, 'dcenova-coupons' ) ),
			);
			$top  = 0;
			$upto = 0;
			foreach ( $list as $c ) {
				$num = dcn_offer_number( $c );
				if ( 'pct' === $num[0] ) {
					$top = max( $top, $num[1] );
				}
				// 2.13.5: store-wide sales say "Up to N%" - count them too, as the biggest sale.
				$val = dcn_offer_value( $c );
				if ( 'UP TO' === substr( (string) $val[0], 0, 5 ) && preg_match( '/(\d+)%/', $val[0], $um ) ) {
					$upto = max( $upto, (int) $um[1] );
				}
			}
			if ( $upto > $top ) {
				$stats[] = array( $upto . '%', 'biggest sale' );
			} elseif ( $top ) {
				$stats[] = array( $top . '%', 'top saving' );
			}
			break;
		case 'guides':
			$g     = function_exists( 'dcn_guides_count' ) ? dcn_guides_count() : 0;
			$stats = array( array( $g >= 3 ? $n( $g ) : '0', _n( 'guide', 'guides', $g, 'dcenova-coupons' ) ), array( $n( $stores ), _n( 'store', 'stores', $stores, 'dcenova-coupons' ) ), array( $n( $offers ), _n( 'active offer', 'active offers', $offers, 'dcenova-coupons' ) ) );
			break;
	}
	$stats = array_values(
		array_filter(
			$stats,
			function ( $s ) {
				return '0' !== (string) $s[0] && '0%' !== (string) $s[0];
			}
		)
	);
	if ( $checked && in_array( $slug, array( 'stores', 'coupons', 'deals' ), true ) ) {
		$stats[] = array( dcn_format_date( $checked ), 'last checked' );
	}
	return $stats;
}

/* ---------- Categories page: richer cards ---------- */

/**
 * Per category: stores, offers, best % and up to 4 stores with the most offers. One query + the savings map.
 *
 * @return array<int, array{stores:int, offers:int, pct:int, top:int[]}>
 */
function dcn_category_overview() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows    = $wpdb->get_results(
		"SELECT tt.term_id, p.ID AS store_id
		FROM {$wpdb->term_taxonomy} tt
		INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
		INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'dcn_store' AND p.post_status = 'publish'
		WHERE tt.taxonomy = 'dcn_category'"
	);
	$savings = dcn_all_store_savings();
	$out     = array();
	foreach ( (array) $rows as $row ) {
		$t   = (int) $row->term_id;
		$sid = (int) $row->store_id;
		if ( ! isset( $out[ $t ] ) ) {
			$out[ $t ] = array(
				'stores' => 0,
				'offers' => 0,
				'pct'    => 0,
				'rank'   => array(),
			);
		}
		++$out[ $t ]['stores'];
		$s                       = $savings[ $sid ] ?? array( 'count' => 0, 'pct' => 0 );
		$out[ $t ]['offers']    += $s['count'];
		$out[ $t ]['pct']        = max( $out[ $t ]['pct'], $s['pct'] );
		$out[ $t ]['rank'][ $sid ] = $s['count'] * 1000 + $s['pct'];
	}
	foreach ( $out as $t => $data ) {
		arsort( $data['rank'] );
		$out[ $t ]['top'] = array_slice( array_keys( $data['rank'] ), 0, 4 );
		unset( $out[ $t ]['rank'] );
	}
	return $out;
}

/** One accent colour per category (steady, from its slug). */
function dcn_category_color( $slug ) {
	$fixed = array(
		'electronics-gadgets' => '#2563eb', 'electronics' => '#2563eb', 'home-kitchen' => '#ea580c', 'home-decor' => '#0d9488', 'food-drink' => '#ca8a04',
		'outdoor-sports' => '#16a34a', 'pets' => '#b45309', 'office-stationery' => '#4f46e5', 'auto-moto' => '#475569', 'e-bikes-scooters' => '#0891b2',
		'health-wellness' => '#e11d48', 'beauty-fragrance' => '#db2777', 'fashion-apparel' => '#c026d3', 'jewelry-accessories' => '#7c3aed', 'baby-kids' => '#0ea5e9',
		'sportswear' => '#dc2626', 'bedding' => '#6366f1', 'arts-crafts' => '#f59e0b', 'travel' => '#0284c7',
		// 2.13.4: the Google Sheet's category names.
		'fashion-accessories' => '#c026d3', 'beauty-personal-care' => '#db2777', 'home-living' => '#0d9488', 'sports-outdoors' => '#16a34a',
		'baby-kids-toys' => '#0ea5e9', 'electronics-tech' => '#2563eb', 'automotive-mobility' => '#475569', 'hobbies-crafts' => '#f59e0b',
		'business-marketing' => '#0f766e', 'tools-industrial' => '#9a3412', 'finance-investing' => '#15803d', 'ai-software' => '#6d28d9', 'sexual-wellness' => '#be185d',
	);
	if ( isset( $fixed[ $slug ] ) ) {
		return $fixed[ $slug ];
	}
	$palette = array( '#16a34a', '#2563eb', '#db2777', '#ea580c', '#7c3aed', '#0891b2', '#ca8a04', '#dc2626', '#0d9488', '#4f46e5' );
	return $palette[ abs( crc32( (string) $slug ) ) % count( $palette ) ];
}

/** Category card used on the Categories page. */
function dcn_category_card_html( $term, $data ) {
	$stores = (int) ( $data['stores'] ?? 0 );
	$offers = (int) ( $data['offers'] ?? 0 );
	$pct    = (int) ( $data['pct'] ?? 0 );
	$logos  = '';
	$shown  = 0;
	foreach ( (array) ( $data['top'] ?? array() ) as $sid ) {
		if ( $shown >= 3 ) {
			break;
		}
		$logos .= '<span' . dcn_logo_box_attrs( $sid, 'dcn-ccard__logo' ) . ' title="' . esc_attr( get_the_title( $sid ) ) . '">' . dcn_store_logo_html( $sid, 'medium' ) . '</span>';
		++$shown;
	}
	if ( $stores > $shown && $shown ) {
		$logos .= '<span class="dcn-ccard__more">+' . (int) ( $stores - $shown ) . '</span>';
	}
	$meta = array();
	if ( $stores ) {
		$meta[] = sprintf( _n( '%s store', '%s stores', $stores, 'dcenova-coupons' ), number_format_i18n( $stores ) );
	}
	if ( $offers ) {
		$meta[] = sprintf( _n( '%s offer', '%s offers', $offers, 'dcenova-coupons' ), number_format_i18n( $offers ) );
	}
	return '<a class="dcn-ccard" href="' . esc_url( get_term_link( $term ) ) . '" style="--dcn-cat:' . esc_attr( dcn_category_color( $term->slug ) ) . '">'
		. '<span class="dcn-ccard__top"><span class="dcn-ccard__icon">' . dcn_category_icon( $term->slug ) . '</span>'
		. ( $pct ? '<span class="dcn-ccard__best">Up to ' . (int) $pct . '% off</span>' : '' ) . '</span>'
		. '<span class="dcn-ccard__name">' . esc_html( $term->name ) . '</span>'
		. ( $meta ? '<span class="dcn-ccard__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>' : '' )
		. '<span class="dcn-ccard__foot">' . ( $logos ? '<span class="dcn-ccard__logos">' . $logos . '</span>' : '<span></span>' )
		. '<span class="dcn-ccard__go" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span></span>'
		. '</a>';
}

/* ---------- Coupons / Deals pages: filter + sort bar ---------- */

/** Should this coupon list get the filter bar? Only the main Coupons/Deals pages. */
function dcn_list_wants_tools( $atts ) {
	$slug = dcn_current_listing_page();
	return in_array( $slug, array( 'coupons', 'deals' ), true ) && '' === (string) $atts['store'] && '' === (string) $atts['category'] && 'list' === $atts['layout'];
}

/** Data the filter bar needs on each card. */
function dcn_card_filter_attrs( $coupon ) {
	static $store_cats = array();
	$sid = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
	if ( ! isset( $store_cats[ $sid ] ) ) {
		$slugs              = $sid ? wp_get_post_terms( $sid, 'dcn_category', array( 'fields' => 'slugs' ) ) : array();
		$store_cats[ $sid ] = is_wp_error( $slugs ) ? '' : implode( ' ', $slugs );
	}
	$num = dcn_offer_number( $coupon );
	// Rough comparable value: % as is, money amounts count a bit less than the same % number.
	$val = 'pct' === $num[0] ? $num[1] : ( $num[1] ? min( 99, (int) round( $num[1] * 0.8 ) ) : 0 );
	$exp = (string) get_post_meta( $coupon->ID, '_dcn_expiry', true );
	$q = strtolower( html_entity_decode( get_the_title( $sid ) . ' ' . get_the_title( $coupon ), ENT_QUOTES, 'UTF-8' ) );
	return ' data-q="' . esc_attr( $q ) . '" data-region="' . esc_attr( implode( ' ', dcn_region_codes( get_post_meta( $coupon->ID, '_dcn_region', true ) ) ) ) . '" data-cats="' . esc_attr( $store_cats[ $sid ] ) . '" data-val="' . (int) $val . '" data-new="' . (int) get_post_time( 'U', true, $coupon ) . '" data-exp="' . esc_attr( $exp ? $exp : '9999-12-31' ) . '"';
}

/** Country codes an offer is limited to ("" = works everywhere). "GB, US" -> [uk, us]. */
function dcn_region_codes( $region ) {
	$map   = array( 'us' => 'us', 'usa' => 'us', 'united states' => 'us', 'uk' => 'uk', 'gb' => 'uk', 'united kingdom' => 'uk', 'great britain' => 'uk', 'germany' => 'de', 'de' => 'de', 'deutschland' => 'de', 'france' => 'fr', 'fr' => 'fr', 'india' => 'in', 'in' => 'in', 'australia' => 'au', 'au' => 'au', 'canada' => 'ca', 'ca' => 'ca', 'eu' => 'eu', 'europe' => 'eu', 'european union' => 'eu' );
	$codes = array();
	foreach ( preg_split( '/[,|\/&;]+|\band\b/i', strtolower( (string) $region ) ) as $tok ) {
		$tok = trim( $tok );
		if ( '' === $tok ) {
			continue;
		}
		if ( in_array( $tok, array( 'worldwide', 'global', 'all' ), true ) ) {
			return array();
		}
		$codes[] = isset( $map[ $tok ] ) ? $map[ $tok ] : sanitize_title( $tok );
	}
	return array_values( array_unique( $codes ) );
}

/** Names for the "Ships to" menu. */
function dcn_region_code_names() {
	return array( 'us' => 'United States', 'uk' => 'United Kingdom', 'ca' => 'Canada', 'au' => 'Australia', 'de' => 'Germany', 'fr' => 'France', 'in' => 'India', 'eu' => 'Europe (EU)' );
}

/** Filter bar HTML: category chips (only those with offers in this list) + sort menu + count. */
function dcn_list_tools_html( $coupons ) {
	$used = array();
	foreach ( $coupons as $coupon ) {
		$sid = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
		foreach ( (array) wp_get_post_terms( $sid, 'dcn_category', array( 'fields' => 'all' ) ) as $term ) {
			if ( $term && ! is_wp_error( $term ) && isset( $term->slug ) ) {
				$used[ $term->slug ] = $term->name;
			}
		}
	}
	asort( $used );
	// Category chips: busiest first, the rest behind "More".
	$busy = array();
	$regs = array();
	foreach ( $coupons as $coupon ) {
		$sid = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
		foreach ( (array) wp_get_post_terms( $sid, 'dcn_category', array( 'fields' => 'slugs' ) ) as $slug ) {
			if ( is_string( $slug ) ) {
				$busy[ $slug ] = ( $busy[ $slug ] ?? 0 ) + 1;
			}
		}
		foreach ( dcn_region_codes( get_post_meta( $coupon->ID, '_dcn_region', true ) ) as $code ) {
			$regs[ $code ] = true;
		}
	}
	uksort(
		$used,
		function ( $a, $b ) use ( $busy, $used ) {
			return ( $busy[ $b ] ?? 0 ) - ( $busy[ $a ] ?? 0 ) ?: strcmp( $used[ $a ], $used[ $b ] );
		}
	);
	$names = dcn_region_code_names();
	$html  = '<div class="dcn-ltools" data-dcn-ltools>';
	$html .= '<div class="dcn-ltools__cats" role="group" aria-label="Filter by category"><button type="button" class="dcn-pill is-active" data-cat="" aria-pressed="true">All</button>';
	$i = 0;
	foreach ( $used as $slug => $name ) {
		$html .= '<button type="button" class="dcn-pill' . ( ++$i > 5 ? ' dcn-pill--extra' : '' ) . '" data-cat="' . esc_attr( $slug ) . '" aria-pressed="false"><span class="dcn-pill__dot" style="background:' . esc_attr( dcn_category_color( $slug ) ) . '" aria-hidden="true"></span>' . esc_html( $name ) . '</button>';
	}
	if ( count( $used ) > 5 ) {
		/* translators: %d: number of hidden categories */
		$html .= '<button type="button" class="dcn-pill dcn-pill--more" data-more-cats aria-expanded="false">' . esc_html( sprintf( __( '+%d more', 'dcenova-coupons' ), count( $used ) - 5 ) ) . '</button>';
	}
	$ship = '';
	if ( $regs ) {
		$ship = '<label class="dcn-ltools__sort dcn-ltools__ship"><span>' . esc_html__( 'Ships to', 'dcenova-coupons' ) . '</span><select data-region-select><option value="">' . esc_html__( 'Any country', 'dcenova-coupons' ) . '</option>';
		foreach ( $names as $code => $label ) {
			if ( 'eu' !== $code ) {
				$ship .= '<option value="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</option>';
			}
		}
		$ship .= '</select></label>';
	}
	$html .= '</div><div class="dcn-ltools__right"><span class="dcn-ltools__count" aria-live="polite"></span>' . $ship
		. '<label class="dcn-ltools__sort"><span>Sort by</span><select data-sort-select>'
		. '<option value="featured">Recommended</option><option value="val">Biggest saving</option><option value="new">Newest</option><option value="exp">Ending soon</option>'
		. '</select></label></div></div>'
		. '<p class="dcn-ltools__none" hidden>No offers match your filters. <button type="button" class="dcn-linkbtn" data-cat-reset>Show all offers</button></p>';
	return $html;
}
