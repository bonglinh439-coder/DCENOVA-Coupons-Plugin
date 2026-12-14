<?php
/**
 * 2.0 homepage pieces: event bar, hero, category tabs, "how we verify", FAQ, "list your store".
 * All numbers shown come from the site's own data - nothing is invented.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Events (dates, menu item, bar, banner, event pages) live in includes/events.php. */

/* ---------- Hero ---------- */

/** Old built-in hero text (saved in homepages made before 2.13) - it said "ship worldwide", which is not true for every offer. */
function dcn_hero_old_texts() {
	return array( 'Coupon codes, deals, free shipping and sign-up offers from stores that ship worldwide - updated every day.' );
}

/**
 * [dcenova_hero title="" text=""] - 2.13: on ordinary days a green hero with the real Deal of the Day on the right
 * (a slim strip under the search box on phones) and live figures; during an event (Black Friday, Christmas...)
 * the event's own dark banner becomes the hero, with three real offers inside. Nothing shown is invented.
 */
add_shortcode( 'dcenova_hero', 'dcn_sc_hero' );
function dcn_sc_hero( $atts ) {
	$atts = shortcode_atts(
		array(
			'title'       => 'Save More at Top Global Stores',
			'text'        => 'Coupon codes, deals and free shipping offers from global brands, with shipping info for your country. Updated every day.',
			'short'       => 'Coupon codes from global brands.',
			'placeholder' => 'Try: WISKII Active',
		),
		$atts,
		'dcenova_hero'
	);
	if ( in_array( trim( $atts['text'] ), dcn_hero_old_texts(), true ) ) {
		$atts['text'] = 'Coupon codes, deals and free shipping offers from global brands, with shipping info for your country. Updated every day.';
	}
	$GLOBALS['dcn_hero_done'] = true;
	// 2.13: only a big event (Black Friday, Christmas, New Year Sale) takes over the hero; a medium one adds a slim strip below.
	$event = function_exists( 'dcn_hero_event' ) ? dcn_hero_event() : null;
	if ( $event && apply_filters( 'dcn_event_hero', true, $event ) ) {
		return dcn_event_hero_html( $event, $atts );
	}
	$strip = function_exists( 'dcn_strip_event' ) && apply_filters( 'dcn_event_hero', true, null ) ? dcn_event_strip_html( dcn_strip_event() ) : '';
	$title = esc_html( $atts['title'] );
	// Colour the last two words green, like the brand.
	$words = explode( ' ', $title );
	if ( count( $words ) > 2 ) {
		$tail  = array_splice( $words, -2 );
		$title = implode( ' ', $words ) . ' <span class="dcn-hero__accent">' . implode( ' ', $tail ) . '</span>';
	}
	$deal = dcn_deal_of_the_day();
	if ( $deal ) {
		$GLOBALS['dcn_dotd_done'] = true;
	}
	return '<div class="dcn dcn-hero"><div class="dcn-hero__main">'
		. '<h1 class="dcn-hero__title">' . $title . '</h1>'
		. '<p class="dcn-hero__text"><span class="dcn-hero__long">' . esc_html( $atts['text'] ) . '</span><span class="dcn-hero__short">' . esc_html( $atts['short'] ) . '</span></p>'
		. dcn_hero_search_html( $atts['placeholder'] )
		. ( $deal ? dcn_hero_deal_strip_html( $deal ) : '' )
		. dcn_hero_stats_html()
		. '</div>'
		. ( $deal ? '<div class="dcn-hero__side">' . dcn_hero_deal_card_html( $deal ) . '</div>' : dcn_checkout_demo_html() )
		. '</div>' . $strip;
}

function dcn_hero_search_html( $placeholder ) {
	return '<form class="dcn-hero__search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
		. '<label class="screen-reader-text" for="dcn-hero-s">Search stores</label>'
		. '<input id="dcn-hero-s" type="search" name="s" placeholder="' . esc_attr( $placeholder ) . '">'
		. '<input type="hidden" name="post_type" value="dcn_store">'
		. '<button type="submit" class="dcn-btn">Search</button></form>';
}

/** Live figures instead of promises: "70 active offers · 60 stores · last checked today" (numbers count up once). */
function dcn_hero_stats_html() {
	$s = dcn_site_stats();
	if ( ! $s['offers'] ) {
		return dcn_trust_list_html();
	}
	$when = '';
	if ( $s['last'] ) {
		$when = $s['last'] >= dcn_today() ? 'today' : dcn_format_date( $s['last'] );
	}
	$check = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor" opacity=".15"/><path d="M7 12.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	return '<p class="dcn-hero__stats">' . $check
		. '<span><b data-dcn-count="' . (int) $s['offers'] . '">' . (int) $s['offers'] . '</b> active offers</span>'
		. '<span><b data-dcn-count="' . (int) $s['stores'] . '">' . (int) $s['stores'] . '</b> stores</span>'
		. ( $when ? '<span>updated <b>' . esc_html( $when ) . '</b></span>' : '' )
		. '</p>';
}

function dcn_trust_list_html() {
	$items = apply_filters( 'dcn_trust_items', array( 'Updated every day', 'Expired codes removed', '100% free, no sign-up' ) );
	$html  = '<ul class="dcn-hero__trust">';
	foreach ( $items as $item ) {
		$html .= '<li><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor" opacity=".15"/><path d="M7 12.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html( $item ) . '</li>';
	}
	return $html . '</ul>';
}

/** The button of a highlighted offer: the code only after the click (same window as everywhere). */
function dcn_offer_button_html( $offer, $class, $label = '' ) {
	$id       = $offer->ID;
	$store_id = (int) get_post_meta( $id, '_dcn_store_id', true );
	$type     = dcn_coupon_type( $id );
	$code     = (string) get_post_meta( $id, '_dcn_code', true );
	$go       = dcn_go_url( 'c', $id );
	if ( function_exists( 'dcn_show_as_code' ) ? dcn_show_as_code( $id, $type, $code ) : ( 'code' === $type && '' !== $code ) ) {
		return '<button type="button" class="dcn-btn ' . esc_attr( $class ) . ' dcn-reveal" data-go="' . esc_url( $go ) . '" data-code="' . esc_attr( $code ) . '"' . dcn_reveal_data_attrs( $id, $store_id ) . '><span class="dcn-reveal__label">' . esc_html( $label ? $label : 'Get Code' ) . '</span><span class="dcn-reveal__peek" aria-hidden="true">' . esc_html( mb_substr( $code, -3 ) ) . '</span></button>';
	}
	return '<a class="dcn-btn ' . esc_attr( $class ) . '" href="' . esc_url( $go ) . '" target="_blank" rel="nofollow sponsored noopener"' . dcn_action_attr( 'deal' ) . dcn_track_attr( $id, $store_id, $go ) . '>' . esc_html( function_exists( 'dcn_offer_button_label' ) ? dcn_offer_button_label( $id, $type ) : dcn_button_label( $type ) ) . ' &rarr;</a>';
}

/** Where a highlighted offer works: a flag + country, or nothing when it is not limited. */
function dcn_offer_region_note( $offer ) {
	$region = trim( (string) get_post_meta( $offer->ID, '_dcn_region', true ) );
	if ( '' === $region || in_array( strtolower( $region ), array( 'worldwide', 'global', 'all' ), true ) ) {
		return '';
	}
	return dcn_region_html( $region, 'dcn-region--mini' );
}

/** Why this offer is today's pick - always true: it is the biggest verified saving (see dcn_deal_of_the_day). */
function dcn_deal_reason( $offer ) {
	$num = dcn_offer_number( $offer );
	if ( 'pct' !== $num[0] ) {
		return 'Today&#8217;s top pick';
	}
	// Only say "biggest" when no live offer has a bigger % (true by construction, checked again here).
	foreach ( dcn_get_coupons( array( 'limit' => 300 ) ) as $o ) {
		$n = dcn_offer_number( $o );
		if ( 'pct' === $n[0] && $n[1] > $num[1] ) {
			return 'Top pick today';
		}
	}
	return 'Biggest discount today';
}

/** Desktop: the Deal of the Day card on the right of the hero. */
function dcn_hero_deal_card_html( $offer ) {
	$store_id = (int) get_post_meta( $offer->ID, '_dcn_store_id', true );
	$value    = dcn_offer_value( $offer );
	$brand    = sanitize_hex_color( (string) get_post_meta( $store_id, '_dcn_brand_color', true ) );
	$checked  = dcn_checked_label( $offer->ID ); // 2.14.0: "Verified" only when checked by hand.
	$pill     = 'OFF' === $value[1] || 'SHIPPING' === $value[1] ? '<span class="dcn-hdeal__pill">' . esc_html( $value[0] . ' ' . $value[1] ) . '</span>' : '';
	return '<div class="dcn-hdeal"' . ( $brand ? ' style="--dcn-brand:' . esc_attr( $brand ) . '"' : '' ) . '>'
		. '<span class="dcn-hdeal__eyebrow">&#9889; Deal of the Day</span>'
		. '<div class="dcn-hdeal__row"><a' . dcn_logo_box_attrs( $store_id, 'dcn-hdeal__logo' ) . ' href="' . esc_url( get_permalink( $store_id ) ) . '" tabindex="-1">' . dcn_store_logo_html( $store_id, 'medium' ) . '</a>'
		. '<div class="dcn-hdeal__text"><a class="dcn-hdeal__store" href="' . esc_url( get_permalink( $store_id ) ) . '">' . esc_html( get_the_title( $store_id ) ) . '</a>'
		. '<p class="dcn-hdeal__title">' . esc_html( get_the_title( $offer ) ) . '</p>' . $pill . '</div></div>'
		. '<p class="dcn-hdeal__why">&#9733; ' . dcn_deal_reason( $offer ) . '</p>'
		. dcn_offer_button_html( $offer, 'dcn-hdeal__btn' )
		. '<p class="dcn-hdeal__meta">' . ( $checked ? '<span class="dcn-hdeal__ok">' . ( dcn_verified_badge( $offer->ID ) ? '&#10003; ' : '' ) . esc_html( $checked ) . '</span>' : '<span></span>' ) . dcn_offer_region_note( $offer ) . '</p>'
		. '</div>';
}

/** Phones: a slim one-line strip under the search box instead of the card. */
function dcn_hero_deal_strip_html( $offer ) {
	$store_id = (int) get_post_meta( $offer->ID, '_dcn_store_id', true );
	$value    = dcn_offer_value( $offer );
	$big      = 'OFF' === $value[1] || 'SHIPPING' === $value[1] ? ' <em>' . esc_html( $value[0] . ' ' . $value[1] ) . '</em>' : '';
	return '<div class="dcn-hstrip">'
		. '<a' . dcn_logo_box_attrs( $store_id, 'dcn-hstrip__logo' ) . ' href="' . esc_url( get_permalink( $store_id ) ) . '" tabindex="-1">' . dcn_store_logo_html( $store_id, 'medium' ) . '</a>'
		. '<div class="dcn-hstrip__text"><span class="dcn-hstrip__eyebrow">&#9889; Deal of the Day</span><span class="dcn-hstrip__deal">' . esc_html( get_the_title( $store_id ) ) . $big . '</span></div>'
		. dcn_offer_button_html( $offer, 'dcn-hstrip__btn' )
		. '</div>';
}

/** A small offer tile for the event hero (logo, % and the button). */
function dcn_hero_tile_html( $offer, $is_pick = false ) {
	$store_id = (int) get_post_meta( $offer->ID, '_dcn_store_id', true );
	$value    = dcn_offer_value( $offer );
	$big      = 'OFF' === $value[1] || 'SHIPPING' === $value[1] ? '<b>' . esc_html( $value[0] ) . '</b> ' . esc_html( $value[1] ) : esc_html( wp_trim_words( get_the_title( $offer ), 5 ) );
	return '<div class="dcn-htile">' . ( $is_pick ? '<span class="dcn-htile__tag">&#9889; Deal of the Day</span>' : '' )
		. '<a' . dcn_logo_box_attrs( $store_id, 'dcn-htile__logo' ) . ' href="' . esc_url( get_permalink( $store_id ) ) . '" tabindex="-1">' . dcn_store_logo_html( $store_id, 'medium' ) . '</a>'
		. '<div class="dcn-htile__text"><span class="dcn-htile__store">' . esc_html( get_the_title( $store_id ) ) . '</span><span class="dcn-htile__val">' . $big . '</span></div>'
		. dcn_offer_button_html( $offer, 'dcn-htile__btn' )
		. '</div>';
}

/**
 * During an event the event banner IS the hero: its seasonal look and motion (embers, snow...), a search box,
 * the countdown (or the live number), and three real offers - today's pick first.
 */
function dcn_event_hero_html( $e, $atts ) {
	$GLOBALS['dcn_event_hero_done'] = true;
	$name    = $e['name'];
	$picks   = dcn_top_offers( 3, $e['tags'] );
	if ( $picks ) {
		$GLOBALS['dcn_dotd_done'] = true;
	}
	if ( $e['live'] ) {
		$title = $e['gift'] ? $name . ' gift deals, <span class="dcn-ebanner__hl">updated daily</span>' : $name . ' deals are live, <span class="dcn-ebanner__hl">updated daily</span>';
		$text  = 'The best discounts of the season. New offers added every day.';
	} elseif ( $e['gift'] ) {
		$title = esc_html( $name . ' ' . $e['year'] ) . ' Gift Deals, <span class="dcn-ebanner__hl">Updated Daily</span>';
		$text  = 'Gift ideas and coupon codes from global brands. Order early so your gift arrives on time.';
	} else {
		$title = esc_html( $name . ' ' . $e['year'] ) . ' Deals, <span class="dcn-ebanner__hl">Updated Daily</span>';
		// 2.13: say "early deals are live" only when there really are offers for this event.
		$early = dcn_get_coupons( array( 'event' => implode( ',', $e['tags'] ), 'limit' => 1 ) );
		$text  = $early ? 'Early deals are live now. New offers added every day.' : 'We add ' . $name . ' codes as soon as stores announce them. Below: today\'s best offers.';
	}
	$on_page = ! empty( $atts['on_page'] ); // the event's own page: its title is already the H1
	$html = '<div class="dcn dcn-ebanner dcn-ebanner--hero dcn-ebanner--' . esc_attr( $e['slug'] ) . ' ' . ( function_exists( 'dcn_event_style_class' ) ? dcn_event_style_class( $e['slug'] ) : '' ) . '">' . dcn_banner_fx( $e['slug'] ) . '<span class="dcn-ebanner__deco" aria-hidden="true">' . $e['emoji'] . '</span><div class="dcn-ebanner__text">'
		. '<span class="dcn-ebanner__eyebrow">' . ( $e['live'] ? '<i></i>Live now' : '<span class="dcn-ebanner__ico" aria-hidden="true">' . $e['emoji'] . '</span>' . esc_html( $name . ' ' . $e['year'] ) ) . '</span>'
		. ( $on_page ? '<h2 class="dcn-ebanner__title">' . $title . '</h2>' : '<h1 class="dcn-ebanner__title">' . $title . '</h1>' )
		. '<p>' . esc_html( $text ) . '</p>'
		. ( $on_page ? '' : dcn_hero_search_html( 'Search a store, e.g. ' . ( $picks ? html_entity_decode( get_the_title( (int) get_post_meta( $picks[0]->ID, '_dcn_store_id', true ) ), ENT_QUOTES, 'UTF-8' ) : 'HOROW' ) )
		. '<a class="dcn-btn dcn-ebanner__btn" href="' . esc_url( $e['url'] ) . '">' . esc_html( 'See all ' . ( 'Black Friday' === $name ? 'Black Friday' : $e['menu'] ) . ' deals' ) . ' &rarr;</a>' ) . '</div>';
	if ( ! $e['live'] ) {
		// 2.13: the live countdown sits in the same date card as outside the season - key dates and "Add to calendar" under it.
		$defs  = dcn_event_defs();
		$occ   = dcn_event_occurrence( $e['slug'] );
		$html .= '<div class="dcn-ebanner__datecard dcn-ebanner__datecard--count"><p class="dcn-ebanner__card-label">' . esc_html( $name . ( $e['onday'] ? ' is in' : ' starts in' ) ) . '</p>'
			. dcn_banner_clock( $e['start'], $name . ( $e['onday'] ? ' is on ' : ' starts on ' ) . dcn_format_date( $e['start'] ) )
			. dcn_event_dates_html( $e['slug'], $defs[ $e['slug'] ], $occ ) . dcn_event_calendar_links( $e['slug'], $defs[ $e['slug'] ], $occ ) . '</div>';
	} else {
		$count = count( dcn_get_coupons( array( 'event' => implode( ',', $e['tags'] ), 'limit' => 200 ) ) );
		if ( $count ) {
			$occ   = dcn_event_occurrence( $e['slug'] );
			$html .= '<div class="dcn-ebanner__datecard"><p class="dcn-ebanner__card-label"><i class="dcn-ebanner__live-dot" aria-hidden="true"></i>Live now &middot; ends ' . esc_html( gmdate( 'D, M j', strtotime( 'black-friday' === $e['slug'] ? $occ['start'] . ' +3 days' : $occ['end'] ) ) ) . '</p>'
				. '<div class="dcn-ebanner__clock dcn-ebanner__clock--days"><span class="dcn-ebanner__big" data-dcn-count="' . (int) $count . '">' . (int) $count . '</span><small>offers live</small></div>'
				. dcn_event_dates_html( $e['slug'], dcn_event_defs()[ $e['slug'] ], $occ ) . '</div>';
		}
	}
	if ( $picks ) {
		$tiles = '';
		foreach ( $picks as $i => $o ) {
			$tiles .= dcn_hero_tile_html( $o, 0 === $i );
		}
		$html .= '<div class="dcn-ebanner__tiles">' . $tiles . '</div>';
	}
	if ( ! $on_page ) {
		$html .= '<div class="dcn-ebanner__foot">' . dcn_hero_stats_html() . '</div>';
	}
	return $html . '</div>';
}

/** Illustration only: a sample checkout with a 20% code (labelled "Example"). Shown only while the site has no offers yet. */
function dcn_checkout_demo_html() {
	return '<div class="dcn-demo" aria-hidden="true">'
		. '<div class="dcn-demo__card">'
		. '<div class="dcn-demo__head"><span class="dcn-demo__dot"></span><span>Checkout</span><span class="dcn-demo__tag">Example</span></div>'
		. '<div class="dcn-demo__row"><span>Subtotal</span><span>$120.00</span></div>'
		. '<div class="dcn-demo__code"><span class="dcn-demo__code-label">Promo code</span><span class="dcn-demo__code-box">SAVE20</span><span class="dcn-demo__ok">&#10003; Applied</span></div>'
		. '<div class="dcn-demo__row dcn-demo__row--save"><span>Discount (20%)</span><span>&minus;$24.00</span></div>'
		. '<div class="dcn-demo__row dcn-demo__row--total"><span>Total</span><span>$96.00</span></div>'
		. '</div>'
		. '<div class="dcn-demo__bubble">You saved <strong>$24</strong></div>'
		. '</div>';
}

/* ---------- Category tabs with their stores ---------- */

/** [dcenova_category_tabs per="8"] - category buttons; the stores of the chosen one show below. */
add_shortcode( 'dcenova_category_tabs', 'dcn_sc_category_tabs_cached' );
function dcn_sc_category_tabs_cached( $atts = array() ) {
	$atts = (array) $atts;
	$html = dcn_cached( 'dcenova_category_tabs', $atts, function () use ( $atts ) {
		return dcn_sc_category_tabs( $atts );
	} );
	return empty( $atts['band'] ) ? $html : dcn_band_wrap( $html, sanitize_html_class( $atts['band'] ), $atts['title'] ?? '' );
}
function dcn_sc_category_tabs( $atts ) {
	$atts   = shortcode_atts(
		array(
			'per'   => 8,
			'band'  => '',
			'title' => '',
		),
		$atts,
		'dcenova_category_tabs'
	);
	$terms  = get_terms(
		array(
			'taxonomy'   => 'dcn_category',
			'hide_empty' => false,
		)
	);
	$counts = dcn_category_store_counts();
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$terms = array_values(
		array_filter(
			$terms,
			function ( $t ) use ( $counts ) {
				return ! empty( $counts[ $t->term_id ] ) && ! in_array( $t->slug, dcn_adult_category_slugs(), true );
			}
		)
	);
	if ( ! $terms ) {
		return '';
	}
	usort(
		$terms,
		function ( $a, $b ) use ( $counts ) {
			return $counts[ $b->term_id ] <=> $counts[ $a->term_id ];
		}
	);
	$uid    = 'dcn-ct-' . wp_rand( 100, 999 );
	$tabs   = '';
	$panels = '';
	foreach ( $terms as $i => $term ) {
		$on     = 0 === $i;
		$tabs  .= '<button type="button" role="tab" class="dcn-ctab' . ( $on ? ' is-active' : '' ) . '" id="' . $uid . '-t' . $i . '" aria-controls="' . $uid . '-p' . $i . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '">'
			. '<span class="dcn-ctab__icon">' . dcn_category_icon( $term->slug ) . '</span>' . esc_html( $term->name ) . '</button>';
		$stores = get_posts(
			array(
				'post_type'      => 'dcn_store',
				'post_status'    => 'publish',
				'posts_per_page' => (int) $atts['per'],
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'dcn_category',
						'terms'    => $term->term_id,
					),
				),
			)
		);
		dcn_prime_store_logos( wp_list_pluck( $stores, 'ID' ) );
		$chips = '';
		foreach ( $stores as $store ) {
			$chips .= dcn_store_chip_html( $store );
		}
		$total   = (int) $counts[ $term->term_id ];
		$panels .= '<div class="dcn-cpanel" role="tabpanel" id="' . $uid . '-p' . $i . '" aria-labelledby="' . $uid . '-t' . $i . '"' . ( $on ? '' : ' hidden' ) . '>'
			. '<div class="dcn-chip-grid">' . $chips . '</div>'
			. '<p class="dcn-cpanel__more"><a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( sprintf( 'All %s stores (%d)', $term->name, $total ) ) . ' &rarr;</a></p></div>';
	}
	return '<div class="dcn dcn-ctabs" data-dcn-ctabs><div class="dcn-ctabs__list" role="tablist" aria-label="Store categories">' . $tabs . '</div>' . $panels . '</div>';
}

/* ---------- How we verify ---------- */

/** Real figures from the site. */
function dcn_site_stats() {
	$stores = (int) wp_count_posts( 'dcn_store' )->publish;
	$offers = array_sum( dcn_offer_counts() );
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$last = $wpdb->get_var( "SELECT MAX(pm.meta_value) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'dcn_coupon' AND p.post_status = 'publish' WHERE pm.meta_key = '_dcn_verified' AND pm.meta_value <> ''" );
	return array(
		'stores' => $stores,
		'offers' => $offers,
		'last'   => $last ? (string) $last : '',
	);
}

/** [dcenova_verify] - our checking standard, plus live figures once the site has enough stores. */
add_shortcode( 'dcenova_verify', 'dcn_sc_verify_cached' );
function dcn_sc_verify_cached( $atts = array() ) {
	$atts = (array) $atts;
	$html = dcn_cached( 'dcenova_verify', $atts, function () use ( $atts ) {
		return dcn_sc_verify( $atts );
	} );
	return empty( $atts['band'] ) ? $html : dcn_band_wrap( $html, sanitize_html_class( $atts['band'] ), $atts['title'] ?? '' );
}
function dcn_sc_verify() {
	$steps = array(
		array( 'The link works', 'Every offer goes to the store\'s official website. Broken links are fixed or removed.', '<path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/>' ),
		array( 'Dates are checked', 'We show the expiry date and when the offer was last updated. Expired offers leave the list by themselves.', '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M9 15l2 2 4-4"/>' ),
		array( 'Where it works', 'Each offer says where it works - Worldwide, US, UK, EU - so you do not try a code that is not for your country.', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>' ),
		array( 'Terms in plain words', 'Minimum order, new customers only, excluded items - written next to the offer, not hidden.', '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>' ),
	);
	$html = '<div class="dcn dcn-verify"><div class="dcn-verify__grid">';
	foreach ( $steps as $step ) {
		$html .= '<div class="dcn-verify__item"><span class="dcn-verify__icon"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $step[2] . '</svg></span>'
			. '<h3>' . esc_html( $step[0] ) . '</h3><p>' . esc_html( $step[1] ) . '</p></div>';
	}
	$html .= '</div>';
	if ( (int) wp_count_posts( 'dcn_store' )->publish >= (int) apply_filters( 'dcn_stats_min_stores', 25 ) ) {
		$stats = dcn_site_stats();
		$html .= '<div class="dcn-verify__stats">'
			. '<span><strong>' . esc_html( number_format_i18n( $stats['stores'] ) ) . '</strong> stores</span>'
			. '<span><strong>' . esc_html( number_format_i18n( $stats['offers'] ) ) . '</strong> active offers</span>'
			. ( $stats['last'] ? '<span>Last updated <strong>' . esc_html( dcn_format_date( $stats['last'] ) ) . '</strong></span>' : '' )
			. '</div>';
	}
	return $html . '</div>';
}

/* ---------- Homepage FAQ ---------- */

function dcn_home_faq_items() {
	$site = get_bloginfo( 'name' );
	return apply_filters(
		'dcn_home_faq',
		array(
			array( 'What is ' . $site . '?', $site . ' is a free website that collects coupon codes, deals, free shipping and sign-up offers from online stores around the world, so you can pay less without searching everywhere.' ),
			array( 'Is ' . $site . ' free to use?', 'Yes. There is no account, no sign-up and no fee. Just find your store, copy a code or open a deal, and shop as usual.' ),
			array( 'How does ' . $site . ' make money?', 'Some links on our site are affiliate links. When you buy after clicking one, the store may pay us a small commission. It never changes the price you pay.' ),
			array( 'Why did a code not work?', 'Stores can end a code early, limit it to new customers or certain products, or set a minimum order. Check the terms under the offer, try another code from the same store, and tap the thumbs-down so we can check it.' ),
			array( 'Is it safe to use?', 'Yes. We never ask for your payment details or passwords. You always pay on the store\'s own website.' ),
		)
	);
}

/** [dcenova_home_faq] - questions + FAQPage data for Google. */
add_shortcode( 'dcenova_home_faq', 'dcn_sc_home_faq' );
function dcn_sc_home_faq() {
	$items  = dcn_home_faq_items();
	$html   = '<h2 class="wp-block-heading dcn-home-h">Frequently Asked <span class="dcn-hl">Questions</span></h2><div class="dcn dcn-faq dcn-faq--home">';
	$schema = array();
	foreach ( $items as $item ) {
		$html    .= '<details class="dcn-faq__item"><summary>' . esc_html( $item[0] ) . '</summary><p>' . esc_html( $item[1] ) . '</p></details>';
		$schema[] = array(
			'@type'          => 'Question',
			'name'           => $item[0],
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => $item[1],
			),
		);
	}
	return $html . '</div>' . dcn_json_ld(
		array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $schema,
		)
	);
}

/* ---------- List your store ---------- */

/** [dcenova_list_store] - invitation for store owners (opens an email). */
add_shortcode( 'dcenova_list_store', 'dcn_sc_list_store' );
function dcn_sc_list_store() {
	$mail    = 'mailto:' . dcn_partners_email() . '?subject=' . rawurlencode( 'List my store on ' . get_bloginfo( 'name' ) );
	$partner = get_page_by_path( 'partners' );
	return '<div class="dcn dcn-cta"><div class="dcn-cta__text"><span class="dcn-cta__eyebrow">For store owners</span>'
		. '<h2 class="dcn-cta__title">List your store &amp; reach more shoppers</h2>'
		. '<ul class="dcn-cta__list"><li>Free listing for your store page</li><li>Share your codes, deals and sales</li><li>We work with major affiliate networks</li></ul></div>'
		. '<div class="dcn-cta__actions"><a class="dcn-btn dcn-cta__btn" href="' . esc_url( $mail ) . '">Submit your store &rarr;</a>'
		. ( $partner && 'publish' === $partner->post_status ? '<a class="dcn-cta__link" href="' . esc_url( get_permalink( $partner ) ) . '">How we work with brands</a>' : '' )
		. '</div></div>';
}

/* ===================== 2.5: stand-out sections ===================== */

/** Heading with the last word(s) in green: "Explore Popular <Brands>". */
function dcn_band_title( $title, $accent_words = 1 ) {
	$words = explode( ' ', esc_html( $title ) );
	if ( count( $words ) <= $accent_words ) {
		return '<span class="dcn-hl">' . implode( ' ', $words ) . '</span>';
	}
	$tail = array_splice( $words, -$accent_words );
	return implode( ' ', $words ) . ' <span class="dcn-hl">' . implode( ' ', $tail ) . '</span>';
}

/** [dcenova_brands_band title="Explore Popular Brands" limit="12"] - full-width black band with the moving brand row. */
add_shortcode( 'dcenova_brands_band', 'dcn_sc_brands_band' );
function dcn_sc_brands_band( $atts ) {
	$atts  = shortcode_atts(
		array(
			'title' => 'Explore Popular Brands',
			'limit' => 12,
		),
		$atts,
		'dcenova_brands_band'
	);
	$row   = dcn_sc_featured_stores_cached( array( 'limit' => $atts['limit'] ) );
	if ( '' === $row ) {
		return '';
	}
	$all   = get_page_by_path( 'stores' );
	return '<div class="dcn dcn-band dcn-band--dark dcn-band--brands dcn-anim"><div class="dcn-band__inner dcn-band__head">'
		. '<h2 class="dcn-band__title">' . dcn_band_title( $atts['title'] ) . '</h2>'
		. ( $all ? '<a class="dcn-band__more" href="' . esc_url( get_permalink( $all ) ) . '">View all stores &rarr;</a>' : '' )
		. '</div>' . $row . '</div>';
}

/**
 * 2.13: how strong an offer is, to compare offers fairly: a % as is, a money amount a bit less than the same number,
 * free shipping low. Offers checked in the last 30 days and offers that work everywhere get a small lead.
 */
function dcn_offer_strength( $offer, $prefer_everywhere = true ) {
	$num   = dcn_offer_number( $offer );
	// A money amount ("$45 off") is not a percentage: it ranks below a real % saving of a similar size.
	$score = 'pct' === $num[0] ? $num[1] : ( $num[1] ? min( 25, $num[1] * 0.5 ) : 0 );
	if ( ! $score && 'SHIPPING' === dcn_offer_value( $offer )[1] ) {
		$score = 5;
	}
	if ( ! $score ) {
		return 0;
	}
	$bonus  = dcn_recently_verified( $offer->ID ) ? 0.4 : 0;
	$region = strtolower( trim( (string) get_post_meta( $offer->ID, '_dcn_region', true ) ) );
	// Highlighted offers are seen by everyone: offers that work in every country come first (+100),
	// a country-only offer is picked only when nothing else is left.
	if ( $prefer_everywhere ) {
		$bonus += ( '' === $region || in_array( $region, array( 'worldwide', 'global', 'all' ), true ) ) ? 100 : 0;
	}
	return $score + $bonus;
}

/**
 * The strongest offers, one per store, best first. When several tie for the top, the first place rotates by day
 * (so "a new pick every day" stays true without ever picking a weak offer).
 *
 * @param int   $n    How many.
 * @param array $tags Event tags: offers tagged for the event go first when there are enough of them.
 */
function dcn_top_offers( $n = 3, $tags = array() ) {
	$pool = dcn_get_coupons( array( 'limit' => 300 ) );
	// 2.13: this event's own offers always come first, other offers only fill the free places.
	$event_ids = $tags ? wp_list_pluck( dcn_get_coupons( array( 'event' => implode( ',', (array) $tags ), 'limit' => 200 ) ), 'ID' ) : array();
	$scored    = array();
	foreach ( $pool as $o ) {
		$s = dcn_offer_strength( $o );
		if ( $s > 0 ) {
			$scored[] = array( $s + ( in_array( $o->ID, $event_ids, true ) ? 1000 : 0 ), $o );
		}
	}
	if ( ! $scored ) {
		return array();
	}
	usort(
		$scored,
		function ( $a, $b ) {
			return $b[0] <=> $a[0] ?: $a[1]->ID <=> $b[1]->ID;
		}
	);
	// Rotate the tie at the top by day.
	$top  = $scored[0][0];
	$ties = array_values( array_filter( $scored, function ( $x ) use ( $top ) { return $x[0] >= $top; } ) );
	if ( count( $ties ) > 1 ) {
		$k    = abs( crc32( dcn_today() ) ) % count( $ties );
		$pick = $ties[ $k ];
		$scored = array_values( array_filter( $scored, function ( $x ) use ( $pick ) { return $x[1]->ID !== $pick[1]->ID; } ) );
		array_unshift( $scored, $pick );
	}
	$out    = array();
	$stores = array();
	foreach ( $scored as $x ) {
		$sid = (int) get_post_meta( $x[1]->ID, '_dcn_store_id', true );
		if ( isset( $stores[ $sid ] ) ) {
			continue;
		}
		$stores[ $sid ] = true;
		$out[]          = $x[1];
		if ( count( $out ) >= $n ) {
			break;
		}
	}
	return $out;
}

/** Today's pick: the biggest verified saving on the site (ties rotate by day). */
function dcn_deal_of_the_day() {
	static $pick = null;
	if ( null === $pick ) {
		$top  = dcn_top_offers( 1 );
		$pick = $top ? $top[0] : false;
	}
	return $pick ? $pick : null;
}

/** [dcenova_deal_of_day] - 2.13: skipped when the hero above already shows today's pick. */
add_shortcode( 'dcenova_deal_of_day', 'dcn_sc_deal_of_day' );
function dcn_sc_deal_of_day() {
	if ( ! empty( $GLOBALS['dcn_dotd_done'] ) ) {
		return '';
	}
	$offer = dcn_deal_of_the_day();
	if ( ! $offer ) {
		return '';
	}
	$id       = $offer->ID;
	$store_id = (int) get_post_meta( $id, '_dcn_store_id', true );
	$type     = dcn_coupon_type( $id );
	$code     = (string) get_post_meta( $id, '_dcn_code', true );
	$value    = dcn_offer_value( $offer );
	$desc     = wp_trim_words( dcn_hide_code_in_text( wp_strip_all_tags( $offer->post_content ), (string) get_post_meta( $offer->ID, '_dcn_code', true ) ), 28 );
	$expiry   = get_post_meta( $id, '_dcn_expiry', true );
	$brand    = sanitize_hex_color( (string) get_post_meta( $store_id, '_dcn_brand_color', true ) );
	$go       = dcn_go_url( 'c', $id );
	if ( function_exists( 'dcn_show_as_code' ) ? dcn_show_as_code( $id, $type, $code ) : ( 'code' === $type && '' !== $code ) ) {
		$button = '<button type="button" class="dcn-btn dcn-dotd__btn dcn-reveal" data-go="' . esc_url( $go ) . '" data-code="' . esc_attr( $code ) . '"' . dcn_reveal_data_attrs( $id, $store_id ) . '><span class="dcn-reveal__label">Get Code</span><span class="dcn-reveal__peek" aria-hidden="true">' . esc_html( mb_substr( $code, -3 ) ) . '</span></button>';
	} else {
		$button = '<a class="dcn-btn dcn-dotd__btn" href="' . esc_url( $go ) . '" target="_blank" rel="nofollow sponsored noopener"' . dcn_action_attr( 'deal' ) . dcn_track_attr( $id, $store_id, $go ) . '>' . esc_html( function_exists( 'dcn_offer_button_label' ) ? dcn_offer_button_label( $id, $type ) : dcn_button_label( $type ) ) . ' &rarr;</a>';
	}
	return '<div class="dcn dcn-dotd dcn-anim"' . ( $brand ? ' style="--dcn-brand:' . esc_attr( $brand ) . '"' : '' ) . '>'
		. '<div class="dcn-dotd__media"><span class="dcn-dotd__eyebrow">&#9889; Deal of the Day</span>'
		. '<a' . dcn_logo_box_attrs( $store_id, 'dcn-dotd__logo' ) . ' href="' . esc_url( get_permalink( $store_id ) ) . '" tabindex="-1">' . dcn_store_logo_html( $store_id, 'medium' ) . '</a>'
		. ( 'OFF' === $value[1] || 'SHIPPING' === $value[1] ? '<span class="dcn-dotd__value"><b>' . esc_html( $value[0] ) . '</b>' . esc_html( $value[1] ) . '</span>' : '' ) . '</div>'
		. '<div class="dcn-dotd__body"><a class="dcn-dotd__store" href="' . esc_url( get_permalink( $store_id ) ) . '">' . esc_html( get_the_title( $store_id ) ) . '</a>'
		. '<h2 class="dcn-dotd__title">' . esc_html( get_the_title( $offer ) ) . '</h2>'
		. ( $desc ? '<p class="dcn-dotd__desc">' . esc_html( $desc ) . '</p>' : '' )
		. '<div class="dcn-dotd__actions">' . $button . '<span class="dcn-dotd__note">' . ( $expiry ? 'Ends ' . esc_html( dcn_format_date( $expiry ) ) : 'A new pick every day' ) . '</span></div>'
		. '</div></div>';
}

/** Wrap a section in a full-width coloured band with a heading. */
function dcn_band_wrap( $html, $color, $title ) {
	if ( '' === trim( $html ) ) {
		return '';
	}
	return '<div class="dcn dcn-band dcn-band--' . esc_attr( $color ) . ' dcn-anim"><div class="dcn-band__inner">'
		. ( $title ? '<h2 class="dcn-band__title">' . dcn_band_title( $title ) . '</h2>' : '' ) . $html . '</div></div>';
}

/* ---------- [dcenova_trust]: "3 simple steps" + "how we check" in one compact band ---------- */
add_shortcode( 'dcenova_trust', 'dcn_sc_trust' );
function dcn_sc_trust() {
	$steps  = array(
		array( 'Find your store', 'Search or browse to find the brand you want.', '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>' ),
		array( 'Grab the offer', 'Tap "Get Code" to copy it, or "Get Deal" to open the sale.', '<path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M9.5 14.5l5-5"/>' ),
		array( 'Save at checkout', 'Paste the code on the store\'s website and pay less.', '<path d="M4 5h2l2.2 10.2a1 1 0 0 0 1 .8H17a1 1 0 0 0 1-.8L19.5 8H7"/><circle cx="10" cy="19.5" r="1.3"/><circle cx="16.5" cy="19.5" r="1.3"/>' ),
	);
	$checks = array(
		array( 'Official store links', 'Every offer goes to the store\'s own website.' ),
		array( 'Expiry dates checked', 'Expired offers leave the list by themselves.' ),
		array( 'Where it works', 'Worldwide, US, UK, EU - shown on each offer.' ),
		array( 'Terms in plain words', 'Minimum order or new customers only - never hidden.' ),
	);
	$html = '<div class="dcn dcn-band dcn-band--grey dcn-trust dcn-anim"><div class="dcn-band__inner"><div class="dcn-trust__grid">';
	$html .= '<div class="dcn-trust__steps"><h2 class="dcn-band__title">Save in <span class="dcn-hl">3 simple steps</span></h2><ol>';
	foreach ( $steps as $i => $s ) {
		$html .= '<li><span class="dcn-trust__num"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $s[2] . '</svg><b>' . ( $i + 1 ) . '</b></span><strong>' . esc_html( $s[0] ) . '</strong><span>' . esc_html( $s[1] ) . '</span></li>';
	}
	$html .= '</ol></div>';
	$html .= '<div class="dcn-trust__checks"><h3>How we check every offer</h3><ul>';
	foreach ( $checks as $c ) {
		$html .= '<li><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="#16a34a"/><path d="M7 12.5l3.2 3L17 9" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span><strong>' . esc_html( $c[0] ) . '</strong> <em>' . esc_html( $c[1] ) . '</em></span></li>';
	}
	$html .= '</ul>';
	$verify = function_exists( 'dcn_verify_page_url' ) ? dcn_verify_page_url() : '';
	if ( $verify ) {
		$html .= '<p class="dcn-trust__more"><a href="' . esc_url( $verify ) . '">Learn how we verify deals &rarr;</a></p>';
	}
	if ( (int) wp_count_posts( 'dcn_store' )->publish >= (int) apply_filters( 'dcn_stats_min_stores', 25 ) ) {
		$stats = dcn_site_stats();
		$html .= '<p class="dcn-trust__stats"><b>' . esc_html( number_format_i18n( $stats['stores'] ) ) . '</b> stores &middot; <b>' . esc_html( number_format_i18n( $stats['offers'] ) ) . '</b> active offers' . ( $stats['last'] ? ' &middot; last updated <b>' . esc_html( dcn_format_date( $stats['last'] ) ) . '</b>' : '' ) . '</p>';
	}
	return $html . '</div></div></div></div>';
}
