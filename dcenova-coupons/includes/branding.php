<?php
/**
 * DCENOVA look: black header with wordmark, menu and search; category icons;
 * events (Black Friday / Cyber Monday); "did this code work?" votes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Header ---------- */

/** Menu items: [ label, url, extra class ]. Only pages that are published. */
function dcn_header_items() {
	$items = array();
	foreach ( array(
		'stores'     => 'Stores',
		'categories' => 'Categories',
		'coupons'    => 'Coupons',
		'deals'      => 'Deals',
	) as $slug => $label ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			$items[] = array( $label, get_permalink( $page ), '', $slug );
		}
	}
	// Red menu button: the current or next shopping event, or "Hot Deals" between events.
	if ( function_exists( 'dcn_red_menu_item' ) ) {
		$items[] = dcn_red_menu_item();
	}
	return apply_filters( 'dcn_header_items', $items );
}

/** Small menu icon (18x18, currentColor). */
function dcn_nav_icon( $key ) {
	$paths = array(
		'stores'     => '<path d="M4 9l1.5-5h13L20 9"/><path d="M4 9h16v2a3 3 0 0 1-5.3 1.9A3 3 0 0 1 12 14a3 3 0 0 1-2.7-1.1A3 3 0 0 1 4 11z"/><path d="M5 13.5V20h14v-6.5"/><path d="M10 20v-4h4v4"/>',
		'categories' => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
		'coupons'    => '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M9.5 14.5l5-5"/><circle cx="9.7" cy="9.7" r=".9"/><circle cx="14.3" cy="14.3" r=".9"/>',
		'deals'      => '<path d="M13 3L5 13.5h6L10 21l8-10.5h-6z"/>',
		'guides'     => '<path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H10a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H4z"/><path d="M20 5.5A1.5 1.5 0 0 0 18.5 4H14a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6z"/>',
		'event'      => '<path d="M12 3c1 3.5 5 5.5 5 10a5 5 0 0 1-10 0c0-2 1-3.5 2-4.5.3 1.5 1 2.5 2 3 0-3 0-5.5 1-8.5z"/>',
	);
	if ( empty( $paths[ $key ] ) ) {
		return '';
	}
	return '<svg class="dcn-nav__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[ $key ] . '</svg>';
}

/** Chip on the event button: "LIVE" while it runs, otherwise days left ("10d"). */
function dcn_nav_event_chip( $event ) {
	if ( ! empty( $event['hot'] ) ) {
		return ! empty( $event['new'] ) ? '<span class="dcn-nav__chip" title="' . esc_attr( sprintf( '%d offers added this week', $event['new'] ) ) . '">' . (int) $event['new'] . ' new</span>' : '';
	}
	if ( ! empty( $event['live'] ) ) {
		return '<span class="dcn-nav__chip dcn-nav__chip--live"><span class="dcn-nav__pulse" aria-hidden="true"></span>LIVE</span>';
	}
	$days = (int) round( ( strtotime( $event['start'] . ' 00:00:00 UTC' ) - strtotime( dcn_today() . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
	if ( $days < 1 ) {
		return '';
	}
	$label = 1 === $days ? '1 day left' : $days . ' days left';
	return '<span class="dcn-nav__chip" title="' . esc_attr( $event['name'] . ' starts in ' . $label ) . '"><span class="screen-reader-text">starts in </span>' . (int) $days . 'd</span>';
}

/** [dcenova_header] - wordmark, menu and store search. */
add_shortcode( 'dcenova_header', 'dcn_sc_header' );
function dcn_sc_header() {
	$current = home_url( add_query_arg( array() ) );
	$links   = '';
	foreach ( dcn_header_items() as $item ) {
		$active = untrailingslashit( strtok( $current, '?' ) ) === untrailingslashit( $item[1] ) ? ' aria-current="page"' : '';
		$icon   = isset( $item[3] ) ? dcn_nav_icon( $item[3] ) : '';
		// 2.13: the event button shows the event's own emoji (a heart for Valentine's, not the Black Friday flame).
		if ( isset( $item[3], $item[4]['emoji'], $item[4]['slug'] ) && 'event' === $item[3] && 'black-friday' !== $item[4]['slug'] ) {
			$icon = '<span class="dcn-nav__emoji" aria-hidden="true">' . $item[4]['emoji'] . '</span>';
		}
		$chip   = ! empty( $item[4] ) ? dcn_nav_event_chip( $item[4] ) : '';
		$links .= '<li><a class="' . esc_attr( trim( 'dcn-nav__link ' . $item[2] ) ) . '" href="' . esc_url( $item[1] ) . '"' . $active . '>' . $icon . '<span class="dcn-nav__text">' . esc_html( $item[0] ) . '</span>' . $chip . '</a></li>';
	}
	$name = get_bloginfo( 'name' );
	return '<div class="dcn dcn-header">'
		. ( function_exists( 'dcn_logo_html' ) ? dcn_logo_html() : '<a class="dcn-wordmark" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $name ) . '</a>' )
		. '<form class="dcn-header__search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
		. '<label class="screen-reader-text" for="dcn-hs">Search stores</label>'
		. '<input id="dcn-hs" type="search" name="s" placeholder="Search stores or products" value="' . esc_attr( dcn_is_store_search() ? get_search_query() : '' ) . '">'
		. '<input type="hidden" name="post_type" value="dcn_store">'
		. '<button type="submit" aria-label="Search"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button>'
		. '</form>'
		. dcn_country_picker_html()
		. '<button type="button" class="dcn-header__toggle" aria-expanded="false" aria-controls="dcn-nav"><span class="screen-reader-text">Menu</span><span aria-hidden="true"></span></button>'
		. '<nav class="dcn-nav" id="dcn-nav" aria-label="Main"><ul>' . $links . '</ul></nav>'
		. '</div>' . ( function_exists( 'dcn_minibar_html' ) ? dcn_minibar_html( $links ) : '' );
}

/* Brand styles that reach outside our own blocks: bolder headings, page background. */
add_action( 'wp_enqueue_scripts', 'dcn_brand_inline_css', 20 );
function dcn_brand_inline_css() {
	if ( ! get_option( 'dcn_brand_on' ) ) {
		return;
	}
	$css = 'body :is(h1,h2,h3).wp-block-heading, body .wp-block-post-title, body .wp-block-query-title{font-weight:800;letter-spacing:-.015em;line-height:1.15}'
		. 'body .wp-block-heading{text-wrap:balance}'
		. '.dcn-site-header{background:#0a0a0a}'
		. '.dcn-site-footer{background:#0a0a0a;color:#e5e7eb}';
	wp_add_inline_style( 'dcenova-coupons', $css );
}

/* ---------- Category icons ---------- */

/** Simple line icon for a category slug (24x24, uses currentColor). */
function dcn_category_icon( $slug ) {
	$paths = array(
		'fashion-apparel'       => '<path d="M8 3l-5 3 2 4 2-1v12h10V9l2 1 2-4-5-3a4 4 0 0 1-8 0z"/>',
		'sportswear'            => '<path d="M3 16c3 0 5-1 7-4l2-3 3 2c1 .7 2 1 3 1h3v4H3z"/><path d="M3 16v2h18v-2"/>',
		'beauty-fragrance'      => '<rect x="8" y="10" width="8" height="11" rx="1.5"/><path d="M10 10V7h4v3"/><path d="M11 7V4l3-1v4"/>',
		'jewelry-accessories'   => '<path d="M6 3h12l3 5-9 13L3 8z"/><path d="M3 8h18M9 3l3 5 3-5M12 8v13"/>',
		'home-decor'            => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>',
		'bedding'               => '<path d="M3 18V7"/><path d="M3 14h18v4"/><path d="M21 18v-4"/><rect x="5" y="10" width="5" height="4" rx="1"/><path d="M10 14v-3h9a2 2 0 0 1 2 2v1"/>',
		'baby-kids'             => '<circle cx="12" cy="13" r="7"/><circle cx="9.5" cy="12" r=".6" fill="currentColor"/><circle cx="14.5" cy="12" r=".6" fill="currentColor"/><path d="M9.5 15.5c1.5 1.2 3.5 1.2 5 0"/><path d="M12 6c0-2 1.5-3 3-3"/>',
		'arts-crafts'           => '<path d="M12 3a9 9 0 1 0 0 18c1.5 0 2-1 2-2s-1-1.5-1-2.5 1-1.5 2-1.5h2a4 4 0 0 0 4-4c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10" cy="7" r="1.2"/><circle cx="15" cy="7.5" r="1.2"/>',
		'health-wellness'       => '<path d="M12 21s-8-5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6-8 11-8 11z"/><path d="M8 12h2.5l1.5-3 2 6 1.5-3H16"/>',
		'electronics'           => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
		'electronics-gadgets'   => '<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="2.5" y="14" width="4.5" height="7" rx="1.8"/><rect x="17" y="14" width="4.5" height="7" rx="1.8"/>',
		'home-kitchen'          => '<path d="M4 10h16v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z"/><path d="M2 10h2M20 10h2"/><path d="M9 6c0-1 1-1.5 1-2.5M12 6c0-1 1-1.5 1-2.5M15 6c0-1 1-1.5 1-2.5"/>',
		'food-drink'            => '<path d="M5 3v8a2 2 0 0 0 2 2h0a2 2 0 0 0 2-2V3M7 3v18"/><path d="M17 21V3c-2.2 0-4 2.5-4 6s1.5 5 4 5"/>',
		'outdoor-sports'        => '<path d="M3 20l6.5-11 3.5 6 2.5-4L21 20z"/><path d="M8 13l1.5 1.5L11 13"/><circle cx="17.5" cy="5.5" r="1.8"/>',
		'pets'                  => '<ellipse cx="12" cy="16" rx="4.2" ry="3.6"/><circle cx="6" cy="10.5" r="1.9"/><circle cx="18" cy="10.5" r="1.9"/><circle cx="9.3" cy="6.5" r="1.9"/><circle cx="14.7" cy="6.5" r="1.9"/>',
		'office-stationery'     => '<path d="M15.5 3.5l5 5L9 20H4v-5z"/><path d="M13 6l5 5"/>',
		'auto-moto'             => '<path d="M3 16v-4l2.2-5A2 2 0 0 1 7 6h10a2 2 0 0 1 1.8 1l2.2 5v4"/><path d="M3 12h18"/><rect x="3" y="16" width="18" height="2" rx="1"/><circle cx="7" cy="14.2" r=".9" fill="currentColor"/><circle cx="17" cy="14.2" r=".9" fill="currentColor"/>',
		'e-bikes-scooters'      => '<circle cx="5.5" cy="16.5" r="3.5"/><circle cx="18.5" cy="16.5" r="3.5"/><path d="M5.5 16.5L9 9h6l3.5 7.5M9 9l3 7.5h-6.5M14 5h2.5l-1.5 4"/><path d="M11.5 3.5L10 7h2l-1.5 3" stroke-width="1.4"/>',
		'toys-games'            => '<rect x="3" y="8" width="18" height="10" rx="5"/><path d="M8 11v4M6 13h4"/><circle cx="15.5" cy="12" r=".9" fill="currentColor"/><circle cx="17.5" cy="14.5" r=".9" fill="currentColor"/>',
		'books-media'           => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5"/>',
		'garden'                => '<path d="M12 21v-9"/><path d="M12 12C12 7 8 4 4 4c0 5 3.5 8 8 8z"/><path d="M12 15c0-4 3-7 8-7 0 4-3.5 7-8 7z"/>',
		'travel'                => '<path d="M2 16l20-8-3-2-7 3-5-4-2 1 3 5-4 2-2-1-1 1 3 3z"/>',
		'guides'                => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5"/><path d="M9 8h6M9 12h4"/>',
		'business-marketing'    => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/>',
		'tools-industrial'      => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/>',
		'finance-investing'     => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/><path d="M15 8h4v4"/>',
		'sexual-wellness'       => '<path d="M12 20.5s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.6a4.3 4.3 0 0 1 7.5 2.7c0 5.6-7.5 10.2-7.5 10.2z"/>',
		'ai-software'           => '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/><path d="M10 10h4v4h-4z"/>',
	);
	// 2.13.4: the category names used in the Google Sheet (DS Dự Án) map to the matching icon.
	$alias = array(
		'fashion-accessories'  => 'fashion-apparel',
		'beauty-personal-care' => 'beauty-fragrance',
		'home-living'          => 'home-decor',
		'sports-outdoors'      => 'outdoor-sports',
		'baby-kids-toys'       => 'baby-kids',
		'electronics-tech'     => 'electronics',
		'automotive-mobility'  => 'auto-moto',
		'hobbies-crafts'       => 'arts-crafts',
	);
	if ( isset( $alias[ $slug ] ) ) {
		$slug = $alias[ $slug ];
	}
	$inner = $paths[ $slug ] ?? '';
	if ( '' === $inner ) {
		// Categories added later: guess from words in the name.
		$guess = array(
			'pet' => 'pets', 'dog' => 'pets', 'cat' => 'pets', 'food' => 'food-drink', 'drink' => 'food-drink', 'coffee' => 'food-drink', 'tea' => 'food-drink',
			'kitchen' => 'home-kitchen', 'cook' => 'home-kitchen', 'appliance' => 'home-kitchen', 'home' => 'home-decor', 'furniture' => 'home-decor', 'decor' => 'home-decor',
			'bed' => 'bedding', 'garden' => 'garden', 'plant' => 'garden', 'car' => 'auto-moto', 'auto' => 'auto-moto', 'moto' => 'auto-moto',
			'bike' => 'e-bikes-scooters', 'scooter' => 'e-bikes-scooters', 'tech' => 'electronics-gadgets', 'electron' => 'electronics-gadgets', 'gadget' => 'electronics-gadgets', 'computer' => 'electronics',
			'office' => 'office-stationery', 'station' => 'office-stationery', 'sport' => 'outdoor-sports', 'outdoor' => 'outdoor-sports', 'camp' => 'outdoor-sports', 'fitness' => 'health-wellness',
			'health' => 'health-wellness', 'wellness' => 'health-wellness', 'supplement' => 'health-wellness', 'beauty' => 'beauty-fragrance', 'skin' => 'beauty-fragrance', 'nail' => 'beauty-fragrance', 'hair' => 'beauty-fragrance',
			'jewel' => 'jewelry-accessories', 'watch' => 'jewelry-accessories', 'fashion' => 'fashion-apparel', 'cloth' => 'fashion-apparel', 'shoe' => 'sportswear',
			'business' => 'business-marketing', 'marketing' => 'business-marketing', 'software' => 'ai-software', 'tool' => 'tools-industrial', 'industr' => 'tools-industrial',
			'financ' => 'finance-investing', 'invest' => 'finance-investing', 'automotive' => 'auto-moto', 'music' => 'arts-crafts', 'hobb' => 'arts-crafts',
			'baby' => 'baby-kids', 'kid' => 'baby-kids', 'toy' => 'toys-games', 'game' => 'toys-games', 'book' => 'books-media', 'travel' => 'travel', 'art' => 'arts-crafts', 'craft' => 'arts-crafts',
		);
		$words = explode( '-', (string) $slug );
		foreach ( $guess as $word => $key ) {
			foreach ( $words as $w ) {
				// Short keys must be the whole word ("cat"/"cats", not "category"); longer keys may start a word ("electron" -> "electronics").
				$hit = strlen( $word ) <= 4 ? ( $w === $word || $w === $word . 's' ) : str_starts_with( $w, $word );
				if ( $hit && isset( $paths[ $key ] ) ) {
					$inner = $paths[ $key ];
					break 2;
				}
			}
		}
	}
	if ( '' === $inner ) {
		$inner = '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="7.5" r="1.5"/>';
	}
	return '<svg class="dcn-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}

/* ---------- Events (Black Friday, Cyber Monday...) ---------- */

function dcn_event_suggestions() {
	$tags = array();
	foreach ( dcn_event_defs() as $def ) {
		$tags = array_merge( $tags, $def['tags'] );
	}
	return array_values( array_unique( $tags ) );
}

/** Does the offer belong to the event? Event text is a comma list, e.g. "black-friday, cyber-monday". */
function dcn_event_matches( $event_text, $wanted ) {
	$tokens = array_filter( array_map( 'sanitize_title', preg_split( '/[,|;]+/', (string) $event_text ) ) );
	$wanted = array_filter( array_map( 'sanitize_title', preg_split( '/[,|;]+/', (string) $wanted ) ) );
	return (bool) array_intersect( $tokens, $wanted );
}

/* ---------- "Did this code work?" votes ---------- */

add_action( 'rest_api_init', 'dcn_register_vote_route' );
function dcn_register_vote_route() {
	register_rest_route(
		'dcenova/v1',
		'/vote',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => array(
				'id'   => array(
					'type'     => 'integer',
					'required' => true,
				),
				'vote' => array(
					'type'     => 'string',
					'enum'     => array( 'up', 'down' ),
					'required' => true,
				),
			),
			'callback'            => 'dcn_handle_vote',
		)
	);
}

function dcn_handle_vote( WP_REST_Request $request ) {
	$id = (int) $request['id'];
	if ( 'dcn_coupon' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
		return new WP_Error( 'dcn_bad_offer', 'Unknown offer.', array( 'status' => 404 ) );
	}
	if ( dcn_is_bot() ) {
		return array( 'ok' => true );
	}
	// One vote per offer per visitor per day.
	$ip  = dcn_client_ip();
	$key = 'dcn_v_' . md5( $ip . '|' . $id );
	if ( get_transient( $key ) ) {
		return array(
			'ok'   => true,
			'note' => 'already',
		);
	}
	set_transient( $key, 1, DAY_IN_SECONDS );
	$meta = 'up' === $request['vote'] ? '_dcn_votes_up' : '_dcn_votes_down';
	update_post_meta( $id, $meta, (int) get_post_meta( $id, $meta, true ) + 1 );
	dcn_maybe_hide_by_votes( $id, $request['vote'], $ip );
	return array( 'ok' => true );
}

/** "86% of 14 shoppers say this code worked" - only once there are enough real votes. */
function dcn_vote_summary( $coupon_id ) {
	$up    = (int) get_post_meta( $coupon_id, '_dcn_votes_up', true );
	$down  = (int) get_post_meta( $coupon_id, '_dcn_votes_down', true );
	$total = $up + $down;
	if ( $total < (int) apply_filters( 'dcn_min_votes', 5 ) ) {
		return '';
	}
	return sprintf( '%1$d%% of %2$d shoppers say it worked', (int) round( 100 * $up / $total ), $total );
}


/**
 * 2.13: "Did it work?" - when 3 different shoppers (in the last 30 days, since the offer was last published) say No and
 * fewer say Yes, the offer is hidden (set to Pending) with a note, so it can be checked again. Publishing it again resets the count.
 */
function dcn_maybe_hide_by_votes( $id, $vote, $ip ) {
	$seen = 'dcn_v30_' . md5( $ip . '|' . $id );
	if ( get_transient( $seen ) ) {
		return; // the same visitor on another day does not count twice
	}
	set_transient( $seen, 1, 30 * DAY_IN_SECONDS );
	$key = 'up' === $vote ? '_dcn_recent_up' : '_dcn_recent_down';
	update_post_meta( $id, $key, (int) get_post_meta( $id, $key, true ) + 1 );
	$down = (int) get_post_meta( $id, '_dcn_recent_down', true );
	$up   = (int) get_post_meta( $id, '_dcn_recent_up', true );
	// 2.14.2: votes never hide an offer by themselves (shoppers may apply a code wrongly). The offer stays on the site
	// and goes to the CẢNH BÁO report as "CODE REPORTED"; Claude checks it on the store's site and decides.
	if ( 'down' === $vote && $down >= (int) apply_filters( 'dcn_hide_after_no_votes', 3 ) && $down > $up && 'code' === dcn_coupon_type( $id ) && ! get_post_meta( $id, '_dcn_reported', true ) ) {
		update_post_meta( $id, '_dcn_reported', dcn_today() );
		update_post_meta( $id, '_dcn_reported_votes', $down . '/' . $up );
	}
}

/**
 * 2.14.2: codes shoppers reported, for the CẢNH BÁO report. A report is shown for 7 days (Claude checks it in that time),
 * or until the offer is checked again (newer "last checked" date), expires or goes offline. Then the count starts again.
 */
function dcn_reported_codes_report_rows() {
	$rows = array();
	$ids  = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => array( 'publish', 'draft', 'pending' ),
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_reported', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		$day     = (string) get_post_meta( $id, '_dcn_reported', true );
		$checked = (string) get_post_meta( $id, '_dcn_verified', true );
		$expiry  = (string) get_post_meta( $id, '_dcn_expiry', true );
		$done    = 'publish' !== get_post_status( $id ) || ( '' !== $checked && $checked > $day ) || ( '' !== $expiry && $expiry < dcn_today() ) || $day < dcn_add_days( dcn_today(), -7 );
		if ( $done ) {
			delete_post_meta( $id, '_dcn_reported' );
			delete_post_meta( $id, '_dcn_reported_votes' );
			delete_post_meta( $id, '_dcn_recent_down' );
			delete_post_meta( $id, '_dcn_recent_up' );
			continue;
		}
		$sid    = (int) get_post_meta( $id, '_dcn_store_id', true );
		$origin = function_exists( 'dcn_offer_origin' ) ? dcn_offer_origin( $id ) : '';
		$whose  = array(
			'partner' => 'YOUR code (Google Sheet) - only you can see it in the affiliate dashboard',
			'claude'  => 'found by Claude (MÃ CLAUDE TÌM tab)',
		);
		$rows[] = array(
			'CODE REPORTED',
			get_the_title( $sid ),
			(string) get_post_meta( $sid, '_dcn_website', true ),
			html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) . ' - code ' . get_post_meta( $id, '_dcn_code', true ) . ' - ' . get_post_meta( $id, '_dcn_reported_votes', true ) . ' shoppers said No/Yes since ' . $day . ' - ' . ( $whose[ $origin ] ?? 'added on the site' ) . '. Still on the site: check it, then decide.',
		);
	}
	return $rows;
}

/* Publishing an offer again starts a fresh count. */
add_action( 'transition_post_status', 'dcn_reset_recent_votes', 10, 3 );
function dcn_reset_recent_votes( $new, $old, $post ) {
	if ( 'publish' === $new && 'publish' !== $old && 'dcn_coupon' === $post->post_type ) {
		delete_post_meta( $post->ID, '_dcn_recent_down' );
		delete_post_meta( $post->ID, '_dcn_recent_up' );
		delete_post_meta( $post->ID, '_dcn_hidden_reason' );
	}
}


/**
 * 2.13: country button in the header (flag + code). The choice is kept in this browser only (cached pages stay the
 * same for everyone): lists put offers for that country and stores that ship there first. Nothing is hidden.
 */
function dcn_country_picker_html() {
	if ( ! function_exists( 'dcn_country_display_names' ) ) {
		return '';
	}
	$opts = '<option value="all">All countries</option>';
	foreach ( dcn_country_display_names() as $code => $name ) {
		$opts .= '<option value="' . esc_attr( $code ) . '">' . esc_html( $name ) . '</option>';
	}
	return '<label class="dcn-cpick" title="Choose your country"><span class="screen-reader-text">Choose your country</span>'
		. '<span class="dcn-cpick__flag" data-cpick-flag aria-hidden="true">'
		. '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/></svg></span>'
		. '<span class="dcn-cpick__code" data-cpick-code>All</span>'
		. '<svg class="dcn-cpick__chev" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>'
		. '<select data-cpick>' . $opts . '</select></label>';
}
