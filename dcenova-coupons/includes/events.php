<?php
/**
 * Shopping events all year round: dates worked out every year, the red menu button,
 * the red bar under the header, the big homepage banner and the event pages.
 * When no event is near, the red parts switch to "Hot Deals" so they never disappear.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Dates ---------- */

function dcn_add_days( $date, $days ) {
	return gmdate( 'Y-m-d', strtotime( $date . ' ' . ( $days >= 0 ? '+' : '' ) . (int) $days . ' days' ) );
}

/** The n-th weekday (1 = Monday ... 7 = Sunday) of a month. */
function dcn_nth_weekday( $year, $month, $dow, $n ) {
	$first = strtotime( sprintf( '%d-%02d-01', $year, $month ) );
	$shift = ( $dow - (int) gmdate( 'N', $first ) + 7 ) % 7;
	return gmdate( 'Y-m-d', strtotime( sprintf( '%d-%02d-%02d', $year, $month, 1 + $shift + 7 * ( $n - 1 ) ) ) );
}

/** Black Friday: the day after the 4th Thursday of November. */
function dcn_black_friday( $year ) {
	return dcn_add_days( dcn_nth_weekday( $year, 11, 4, 4 ), 1 );
}

/** Easter Sunday (Gregorian). */
function dcn_easter( $year ) {
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$d = intdiv( $b, 4 );
	$e = $b % 4;
	$f = intdiv( $b + 8, 25 );
	$g = intdiv( $b - $f + 1, 3 );
	$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
	$i = intdiv( $c, 4 );
	$k = $c % 4;
	$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
	$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
	$month = intdiv( $h + $l - 7 * $m + 114, 31 );
	$day   = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
	return sprintf( '%d-%02d-%02d', $year, $month, $day );
}

/**
 * Every shopping event. slug = page slug. dates( year ) returns [ start, end ].
 * gift = a day you buy a gift for ("is in 9 days"); otherwise a sale period ("starts in").
 */
function dcn_event_defs() {
	static $defs = null;
	if ( null !== $defs ) {
		return $defs;
	}
	$defs = array(
		'new-year'       => array(
			'name'  => 'New Year Sale',
			'menu'  => 'New Year Sale',
			'emoji' => '&#127881;',
			'tags'  => array( 'new-year', 'boxing-day' ),
			'lead'  => 3,
			'dates' => function ( $y ) {
				return array( ( $y - 1 ) . '-12-26', $y . '-01-06' );
			},
			'intro' => 'Boxing Day and New Year sales from top global stores - clearance prices, extra-discount codes and free shipping to start the year.',
		),
		'valentines-day' => array(
			'name'  => "Valentine's Day",
			'menu'  => "Valentine's",
			'emoji' => '&#128157;',
			'gift'  => true,
			'tags'  => array( 'valentines-day', 'valentines' ),
			'lead'  => 30,
			'dates' => function ( $y ) {
				return array( $y . '-02-14', $y . '-02-14' );
			},
			'intro' => "Valentine's gift ideas and coupon codes - jewelry, beauty, fashion and more. Order early so your gift arrives in time.",
		),
		'womens-day'     => array(
			'name'  => "Women's Day",
			'menu'  => "Women's Day",
			'emoji' => '&#127799;',
			'gift'  => true,
			'tags'  => array( 'womens-day' ),
			'lead'  => 21,
			'dates' => function ( $y ) {
				return array( $y . '-03-08', $y . '-03-08' );
			},
			'intro' => "International Women's Day gift ideas and coupon codes - beauty, jewelry, fashion and more from stores that ship worldwide.",
		),
		'easter'         => array(
			'name'  => 'Easter',
			'menu'  => 'Easter Sale',
			'emoji' => '&#128035;',
			'tags'  => array( 'easter' ),
			'lead'  => 21,
			'dates' => function ( $y ) {
				$e = dcn_easter( $y );
				return array( dcn_add_days( $e, -3 ), dcn_add_days( $e, 1 ) );
			},
			'intro' => 'Spring and Easter sales from top global stores, with coupon codes updated every day.',
		),
		'mothers-day'    => array(
			'name'  => "Mother's Day",
			'menu'  => "Mother's Day",
			'emoji' => '&#128144;',
			'gift'  => true,
			'tags'  => array( 'mothers-day' ),
			'lead'  => 30,
			'dates' => function ( $y ) {
				$d = dcn_nth_weekday( $y, 5, 7, 2 );
				return array( $d, $d );
			},
			'intro' => "Mother's Day gift ideas and coupon codes - beauty, jewelry, home and more from stores that ship worldwide.",
		),
		'fathers-day'    => array(
			'name'  => "Father's Day",
			'menu'  => "Father's Day",
			'emoji' => '&#127873;',
			'gift'  => true,
			'tags'  => array( 'fathers-day' ),
			'lead'  => 25,
			'dates' => function ( $y ) {
				$d = dcn_nth_weekday( $y, 6, 7, 3 );
				return array( $d, $d );
			},
			'intro' => "Father's Day gift ideas and coupon codes - sportswear, gadgets, grooming and more.",
		),
		'summer-sale'    => array(
			'name'  => 'Summer Sale',
			'menu'  => 'Summer Sale',
			'emoji' => '&#9728;&#65039;',
			'tags'  => array( 'summer-sale', 'summer' ),
			'lead'  => 7,
			'dates' => function ( $y ) {
				return array( $y . '-06-24', $y . '-07-15' );
			},
			'intro' => 'Mid-year and summer sales from top global stores, with coupon codes you can stack on sale prices.',
		),
		'back-to-school' => array(
			'name'  => 'Back to School',
			'menu'  => 'Back to School',
			'emoji' => '&#127890;',
			'tags'  => array( 'back-to-school' ),
			'lead'  => 7,
			'dates' => function ( $y ) {
				return array( $y . '-07-20', $y . '-08-31' );
			},
			'intro' => 'Back to school deals on bags, clothes, shoes and supplies, with coupon codes updated every day.',
		),
		'labor-day'      => array(
			'name'  => 'Labor Day Sale',
			'menu'  => 'Labor Day',
			'emoji' => '&#127991;&#65039;',
			'tags'  => array( 'labor-day' ),
			'lead'  => 7,
			'dates' => function ( $y ) {
				$d = dcn_nth_weekday( $y, 9, 1, 1 );
				return array( dcn_add_days( $d, -3 ), $d );
			},
			'intro' => 'End-of-summer Labor Day sales from top stores - big markdowns and extra-discount codes.',
		),
		'halloween'      => array(
			'name'  => 'Halloween',
			'menu'  => 'Halloween',
			'emoji' => '&#127875;',
			'onday' => true,
			'tags'  => array( 'halloween' ),
			'lead'  => 30,
			'dates' => function ( $y ) {
				return array( $y . '-10-31', $y . '-10-31' );
			},
			'intro' => 'Halloween costumes, decor and party deals, plus coupon codes from top global stores.',
		),
		'singles-day'    => array(
			'name'  => "Singles' Day 11.11",
			'menu'  => '11.11 Sale',
			'emoji' => '&#128717;&#65039;',
			'tags'  => array( 'singles-day', '11-11' ),
			'lead'  => 10,
			'dates' => function ( $y ) {
				return array( $y . '-11-11', $y . '-11-11' );
			},
			'intro' => "11.11 Singles' Day deals - one of the biggest online sales of the year, with codes from top global stores.",
		),
		'black-friday'   => array(
			'name'  => 'Black Friday',
			'menu'  => 'Black Friday',
			'emoji' => '&#128293;',
			'tags'  => array( 'black-friday', 'cyber-monday' ),
			'lead'  => 45,
			'boost' => 14, // shown first once it is this close
			'dates' => function ( $y ) {
				$bf = dcn_black_friday( $y );
				return array( $bf, dcn_add_days( $bf, 4 ) ); // through Cyber Monday + 1 day
			},
			'intro' => 'The biggest sales of the year, all in one place. We add Black Friday and Cyber Monday codes and deals from top global stores as soon as they go live - bookmark this page and check back.',
		),
		'christmas'      => array(
			'name'  => 'Christmas',
			'menu'  => 'Christmas',
			'emoji' => '&#127876;',
			'gift'  => true,
			'tags'  => array( 'christmas' ),
			'lead'  => 45,
			'dates' => function ( $y ) {
				return array( $y . '-12-25', $y . '-12-25' );
			},
			'intro' => 'Gift ideas, holiday sales and coupon codes from top global stores - updated every day. Order early: international delivery can take one to three weeks in December.',
		),
	);
	foreach ( $defs as $slug => $def ) {
		$defs[ $slug ] = wp_parse_args(
			$def,
			array(
				'gift'  => false,
				'onday' => ! empty( $def['gift'] ),
				'boost' => 0,
				'lead'  => 30,
			)
		);
	}
	$defs = apply_filters( 'dcn_event_defs', $defs );
	return $defs;
}

/** Days before an event when it may show (each event has its own; this filter can cap them). */
function dcn_event_lead_days( $slug = '' ) {
	$defs = dcn_event_defs();
	$lead = $slug && isset( $defs[ $slug ] ) ? (int) $defs[ $slug ]['lead'] : 45;
	return (int) apply_filters( 'dcn_event_lead_days', $lead, $slug );
}

/**
 * The current or next run of an event.
 *
 * @return array{name:string,start:string,end:string,year:string}
 */
function dcn_event_occurrence( $slug ) {
	$defs  = dcn_event_defs();
	$today = dcn_today();
	$year  = (int) substr( $today, 0, 4 );
	if ( ! isset( $defs[ $slug ] ) ) {
		return array( 'name' => '', 'start' => '', 'end' => '', 'year' => (string) $year );
	}
	foreach ( array( $year, $year + 1, $year + 2 ) as $y ) {
		list( $start, $end ) = call_user_func( $defs[ $slug ]['dates'], $y );
		if ( $today <= $end ) {
			return array(
				'name'  => $defs[ $slug ]['name'],
				'start' => $start,
				'end'   => $end,
				'year'  => substr( $end, 0, 4 ),
			);
		}
	}
	return array( 'name' => $defs[ $slug ]['name'], 'start' => '', 'end' => '', 'year' => (string) $year );
}

/**
 * Upcoming runs as rows [ name, start, end, slug ] (Cyber Monday gets its own row on the Black Friday page).
 * Kept for older code; add events with the dcn_event_defs filter.
 */
function dcn_events() {
	$rows = array();
	foreach ( dcn_event_defs() as $slug => $def ) {
		$occ = dcn_event_occurrence( $slug );
		if ( ! $occ['start'] ) {
			continue;
		}
		if ( 'black-friday' === $slug ) {
			$rows[] = array( 'Black Friday', $occ['start'], dcn_add_days( $occ['start'], 2 ), $slug );
			$cm     = dcn_add_days( $occ['start'], 3 );
			$rows[] = array( 'Cyber Monday', $cm, dcn_add_days( $cm, 1 ), $slug );
		} else {
			$rows[] = array( $def['name'], $occ['start'], $occ['end'], $slug );
		}
	}
	usort(
		$rows,
		function ( $a, $b ) {
			return strcmp( $a[1], $b[1] );
		}
	);
	return apply_filters( 'dcn_events', $rows );
}

/**
 * URL of an event page. A page that was unpublished or deleted switches the event off (null).
 * No page at all yet: the Deals page stands in.
 */
function dcn_event_url( $slug ) {
	$page = get_page_by_path( $slug );
	if ( $page ) {
		return 'publish' === $page->post_status ? get_permalink( $page ) : null;
	}
	if ( in_array( $slug, (array) get_option( 'dcn_event_pages_created', array() ), true ) ) {
		return null; // we made it once and the owner removed it
	}
	return dcn_hot_deals_url();
}

/** Events that are live now or coming within their lead time, best first. */
function dcn_active_events() {
	$today = dcn_today();
	$list  = array();
	foreach ( dcn_event_defs() as $slug => $def ) {
		$occ = dcn_event_occurrence( $slug );
		if ( ! $occ['start'] || $occ['start'] > dcn_add_days( $today, dcn_event_lead_days( $slug ) ) ) {
			continue;
		}
		$url = dcn_event_url( $slug );
		if ( ! $url ) {
			continue;
		}
		$live   = $today >= $occ['start'];
		$days   = (int) round( ( strtotime( $occ['start'] . ' UTC' ) - strtotime( $today . ' UTC' ) ) / DAY_IN_SECONDS );
		$list[] = array(
			'name'  => $def['name'],
			'menu'  => $def['menu'],
			'emoji' => $def['emoji'],
			'gift'  => $def['gift'],
			'onday' => $def['onday'],
			'tags'  => $def['tags'],
			'start' => $occ['start'],
			'end'   => $occ['end'],
			'year'  => $occ['year'],
			'slug'  => $slug,
			'live'  => $live,
			'days'  => max( 0, $days ),
			'url'   => $url,
			// Sort key: live first (the most recently started), then a close big event, then the nearest.
			'rank'  => $live ? 'a' . ( 99999999 - (int) str_replace( '-', '', $occ['start'] ) ) : ( $def['boost'] && $days <= $def['boost'] ? 'b' : 'c' . $occ['start'] ),
		);
	}
	usort(
		$list,
		function ( $a, $b ) {
			return strcmp( $a['rank'], $b['rank'] );
		}
	);
	return $list;
}

/** The event to feature now (menu button, red bar, banner), or null. */
function dcn_next_event() {
	// 2.13: a big event that owns the homepage also leads the red bar and the menu button (one story everywhere).
	$hero = function_exists( 'dcn_hero_event' ) ? dcn_hero_event() : null;
	if ( $hero ) {
		return $hero;
	}
	$list = dcn_active_events();
	return $list ? $list[0] : null;
}

/**
 * 2.13: how big an event is on the homepage.
 *   big    - takes over the homepage hero (Black Friday / Cyber Monday from Nov 1, Christmas from Dec 1, New Year Sale),
 *   medium - the green hero stays, a slim strip in the event's colours goes under it,
 *   small  - only the red bar and the menu button.
 * Every event keeps its own full page all year.
 */
function dcn_event_tier( $slug ) {
	$tiers = apply_filters(
		'dcn_event_tiers',
		array(
			'black-friday'   => array( 'big', 26 ),
			'christmas'      => array( 'big', 24 ),
			'new-year'       => array( 'big', 3 ),
			'valentines-day' => array( 'medium', 0 ),
			'easter'         => array( 'medium', 0 ),
			'mothers-day'    => array( 'medium', 0 ),
			'fathers-day'    => array( 'medium', 0 ),
			'summer-sale'    => array( 'medium', 0 ),
			'back-to-school' => array( 'medium', 0 ),
			'halloween'      => array( 'medium', 0 ),
		)
	);
	return isset( $tiers[ $slug ] ) ? $tiers[ $slug ] : array( 'small', 0 );
}

/** The big event that owns the homepage hero right now (live, or starting within its hero lead), or null. */
function dcn_hero_event() {
	foreach ( dcn_active_events() as $e ) {
		list( $tier, $lead ) = dcn_event_tier( $e['slug'] );
		if ( 'big' === $tier && ( $e['live'] || $e['days'] <= $lead ) ) {
			return $e;
		}
	}
	return null;
}

/** The medium event shown as a slim strip under the green hero, or null. */
function dcn_strip_event() {
	foreach ( dcn_active_events() as $e ) {
		if ( 'medium' === dcn_event_tier( $e['slug'] )[0] ) {
			return $e;
		}
	}
	return null;
}

/** Slim strip under the green hero: "💝 Valentine's Day is in 12 days · See gift deals →". */
function dcn_event_strip_html( $e ) {
	if ( ! $e ) {
		return '';
	}
	if ( $e['live'] ) {
		$when = $e['name'] . ( $e['onday'] ? ' is today' : ' deals are live' );
	} else {
		$when = $e['name'] . ' ' . ( $e['onday'] ? 'is' : 'starts' ) . ' ' . ( 1 === (int) $e['days'] ? 'tomorrow' : 'in ' . (int) $e['days'] . ' days' );
	}
	$cta = $e['gift'] ? 'See gift deals' : 'See ' . $e['menu'] . ' deals';
	return '<a class="dcn dcn-estrip dcn-estrip--' . esc_attr( $e['slug'] ) . '" href="' . esc_url( $e['url'] ) . '"><span class="dcn-estrip__emoji" aria-hidden="true">' . $e['emoji'] . '</span><span class="dcn-estrip__text"><b>' . esc_html( $when ) . '</b></span><span class="dcn-estrip__cta">' . esc_html( $cta ) . ' &rarr;</span></a>';
}

/* Event page titles carry the year of the coming run ("... 2026" becomes "... 2027" by itself). */
add_filter( 'the_title', 'dcn_event_title_year', 10, 2 );
add_filter( 'single_post_title', 'dcn_event_title_year', 10, 2 );
function dcn_event_title_year( $title, $post = 0 ) {
	$post = get_post( $post );
	if ( ! $post || 'page' !== $post->post_type || ! isset( dcn_event_defs()[ $post->post_name ] ) ) {
		return $title;
	}
	$occ = dcn_event_occurrence( $post->post_name );
	return preg_replace( '/\b20\d\d\b/', $occ['year'], (string) $title );
}

/* ---------- "Hot Deals": what the red parts show between events ---------- */

function dcn_hot_deals_url() {
	foreach ( array( 'deals', 'coupons' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			return get_permalink( $page );
		}
	}
	return home_url( '/' );
}

/** Offers added in the last 7 days (real count, for the "12 new" chip). */
function dcn_new_offer_count() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'dcn_coupon' AND post_status = 'publish' AND post_date >= %s", dcn_add_days( dcn_today(), -7 ) . ' 00:00:00' ) );
}

/** Monday of this week and the moment the weekly picks change (next Monday 00:00). */
function dcn_week_bounds() {
	$today  = dcn_today();
	$monday = dcn_add_days( $today, 1 - (int) gmdate( 'N', strtotime( $today . ' UTC' ) ) );
	return array( $monday, dcn_add_days( $monday, 7 ) );
}

/** This week's top offers (biggest % first; the pick changes every Monday). */
function dcn_hot_deals( $limit = 3 ) {
	$offers = dcn_get_coupons( array( 'limit' => 80 ) );
	$scored = array();
	$week   = dcn_week_bounds()[0];
	foreach ( $offers as $o ) {
		$num = dcn_offer_number( $o );
		$val = 'pct' === $num[0] ? $num[1] : ( $num[1] ? min( 90, (int) round( $num[1] * 0.8 ) ) : ( 'SHIPPING' === dcn_offer_value( $o )[1] ? 8 : 0 ) );
		if ( get_post_meta( $o->ID, '_dcn_featured', true ) ) {
			$val += 15;
		}
		// Small weekly shuffle so the same value does not always win.
		$scored[] = array( $val * 1000 + ( abs( crc32( $week . $o->ID ) ) % 1000 ), $o );
	}
	usort(
		$scored,
		function ( $a, $b ) {
			return $b[0] - $a[0];
		}
	);
	$out  = array();
	$seen = array();
	foreach ( $scored as $row ) {
		$sid = (int) get_post_meta( $row[1]->ID, '_dcn_store_id', true );
		if ( isset( $seen[ $sid ] ) ) {
			continue; // one offer per store
		}
		$seen[ $sid ] = true;
		$out[]        = $row[1];
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/* ---------- Red menu button (used by dcn_header_items) ---------- */

/** [ label, url, class, icon, chip html ] for the red button: the event, or Hot Deals. */
function dcn_red_menu_item() {
	$event = dcn_next_event();
	if ( $event ) {
		// Only big moments glow: an event that is live, or Black Friday / Christmas coming up.
		$glow = $event['live'] || in_array( $event['slug'], array( 'black-friday', 'christmas' ), true );
		return array( $event['menu'], $event['url'], 'dcn-nav__hot' . ( $glow ? ' dcn-nav__hot--glow' : '' ), 'event', $event );
	}
	$new = dcn_new_offer_count();
	return array( 'Hot Deals', dcn_hot_deals_url(), 'dcn-nav__hot', 'event', array( 'hot' => true, 'new' => $new ) );
}

/* ---------- Red bar under the header ---------- */

add_shortcode( 'dcenova_event_bar', 'dcn_sc_event_bar_with_country' );
/** 2.13: the red bar also carries the country button on computers (the header row is full there). */
function dcn_sc_event_bar_with_country() {
	$bar = dcn_sc_event_bar();
	if ( '' === $bar || ! function_exists( 'dcn_country_picker_html' ) ) {
		return $bar;
	}
	$pick = str_replace( 'class="dcn-cpick"', 'class="dcn-cpick dcn-cpick--bar"', dcn_country_picker_html() );
	$pos  = strrpos( $bar, '</div>' );
	return false === $pos ? $bar : substr( $bar, 0, $pos ) . $pick . substr( $bar, $pos );
}
function dcn_sc_event_bar() {
	$events = dcn_active_events();
	$lead   = dcn_next_event();
	if ( $lead ) {
		// The featured event first, the others after it.
		$events = array_values( array_merge( array( $lead ), array_filter( $events, function ( $x ) use ( $lead ) { return $x['slug'] !== $lead['slug']; } ) ) ); // phpcs:ignore
	}
	// 2.13: on the homepage the hero already shows the countdown / Deal of the Day - the bar only links the other events.
	$home_hero = is_front_page() && function_exists( 'dcn_front_has' ) && dcn_front_has( 'dcenova_hero' );
	if ( $events ) {
		$e = $events[0];
		if ( $home_hero && ! apply_filters( 'dcn_event_hero', true, $e ) ) {
			$home_hero = false;
		}
		if ( $home_hero ) {
			$lead = '<a class="dcn-eventbar__lead" href="' . esc_url( $e['url'] ) . '">' . $e['emoji'] . ' All ' . esc_html( $e['name'] ) . ' deals &rarr;</a>';
		} elseif ( $e['live'] ) {
			$lead = '<a class="dcn-eventbar__lead" href="' . esc_url( $e['url'] ) . '"><span class="dcn-eventbar__live">Live now</span> ' . esc_html( $e['name'] ) . ' deals &rarr;</a>';
		} else {
			$when = 1 === $e['days'] ? 'tomorrow' : 'in ' . $e['days'] . ' days';
			$lead = '<a class="dcn-eventbar__lead" href="' . esc_url( $e['url'] ) . '">' . $e['emoji'] . ' ' . esc_html( $e['name'] ) . ( $e['onday'] ? ' is ' : ' starts ' ) . esc_html( $when ) . ' &middot; <u>' . ( $e['gift'] ? 'Shop gift deals' : 'See early deals' ) . '</u></a>';
		}
		$links = array();
		foreach ( dcn_events() as $row ) {
			list( $name, $start, $end, $slug ) = $row;
			if ( $name === $e['name'] || dcn_today() > $end || $start > dcn_add_days( dcn_today(), dcn_event_lead_days( $slug ) ) ) {
				continue;
			}
			$url = dcn_event_url( $slug );
			if ( $url && count( $links ) < 3 ) {
				$links[ $name ] = '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
			}
		}
		return '<div class="dcn dcn-eventbar dcn-eventbar--' . esc_attr( $e['slug'] ) . '">' . $lead . ( $links ? '<span class="dcn-eventbar__more">' . implode( '', $links ) . '</span>' : '' ) . '</div>';
	}
	// Between events: today's pick, so the red bar is always there (on the homepage the hero shows it, so the bar points to all deals).
	if ( $home_hero ) {
		return '<div class="dcn dcn-eventbar"><a class="dcn-eventbar__lead" href="' . esc_url( dcn_hot_deals_url() ) . '">&#9889; New codes and deals added every day &middot; <u>See all hot deals</u></a></div>';
	}
	return dcn_cached(
		'event_bar_hot',
		array(),
		function () {
			$offer = function_exists( 'dcn_deal_of_the_day' ) ? dcn_deal_of_the_day() : null;
			if ( ! $offer ) {
				return '<div class="dcn dcn-eventbar"><a class="dcn-eventbar__lead" href="' . esc_url( dcn_hot_deals_url() ) . '">&#9889; Hot deals from top global stores, updated every day &middot; <u>See today\'s deals</u></a></div>';
			}
			$sid = (int) get_post_meta( $offer->ID, '_dcn_store_id', true );
			return '<div class="dcn dcn-eventbar"><a class="dcn-eventbar__lead" href="' . esc_url( get_permalink( $sid ) ) . '"><span class="dcn-eventbar__live">Deal of the day</span> ' . esc_html( get_the_title( $sid ) . ': ' . get_the_title( $offer ) ) . ' &middot; <u>Get it</u></a>'
				. '<span class="dcn-eventbar__more"><a href="' . esc_url( dcn_hot_deals_url() ) . '">All hot deals</a></span></div>';
		}
	);
}

/* ---------- Big homepage banner ---------- */

add_shortcode( 'dcenova_event_banner', 'dcn_sc_event_banner' );
function dcn_sc_event_banner() {
	// 2.13: on the homepage the hero above already carries the event (or today's pick) - no second big block.
	if ( ! empty( $GLOBALS['dcn_hero_done'] ) ) {
		return '';
	}
	$e = dcn_next_event();
	if ( ! $e ) {
		return dcn_cached( 'hot_banner', array( dcn_week_bounds()[0] ), 'dcn_hot_banner_html' );
	}
	$count = count(
		dcn_get_coupons(
			array(
				'event' => implode( ',', $e['tags'] ),
				'limit' => 200,
			)
		)
	);
	$name  = $e['name'];
	if ( $e['live'] ) {
		$title = $e['gift'] ? $name . ' deals are on' : $name . ' deals are live';
		$text  = 'The best discounts of the season - grab them before they are gone.';
	} elseif ( $e['gift'] ) {
		$title = $name . ' gift deals';
		$text  = 'Gift ideas and coupon codes from top global stores. Order early so your gift arrives on time.';
	} else {
		$title = $name . ' is coming';
		$text  = 'Early deals are already here. Bookmark the page - we add new codes every day.';
	}
	$html = '<div class="dcn dcn-ebanner dcn-ebanner--' . esc_attr( $e['slug'] ) . ' ' . dcn_event_style_class( $e['slug'] ) . ' dcn-anim">' . dcn_banner_fx( $e['slug'] ) . '<span class="dcn-ebanner__deco" aria-hidden="true">' . $e['emoji'] . '</span><div class="dcn-ebanner__text">'
		. '<span class="dcn-ebanner__eyebrow">' . ( $e['live'] ? '<i></i>Live now' : '<span class="dcn-ebanner__ico" aria-hidden="true">' . $e['emoji'] . '</span>' . esc_html( $name . ' ' . $e['year'] ) ) . '</span>'
		. '<h2 class="dcn-ebanner__title">' . esc_html( $title ) . '</h2>'
		. '<p>' . esc_html( $text ) . ( $count ? ' <strong>' . esc_html( sprintf( _n( '%d offer ready.', '%d offers ready.', $count, 'dcenova-coupons' ), $count ) ) . '</strong>' : '' ) . '</p>'
		. '<a class="dcn-btn dcn-ebanner__btn" href="' . esc_url( $e['url'] ) . '">' . esc_html( 'Shop ' . ( 'Black Friday' === $name ? 'Black Friday' : $e['menu'] ) . ' deals' ) . ' &rarr;</a></div>';
	if ( ! $e['live'] ) {
		$html .= dcn_banner_clock( $e['start'], $name . ( $e['onday'] ? ' is on ' : ' starts on ' ) . dcn_format_date( $e['start'] ) );
	} else {
		// Live: real numbers only - offers tagged for the event, or the best saving on the site today.
		$savings = dcn_all_store_savings();
		$top     = $savings ? max( wp_list_pluck( $savings, 'pct' ) ) : 0;
		if ( $count ) {
			$html .= '<div class="dcn-ebanner__clock dcn-ebanner__clock--live"><span class="dcn-ebanner__big">' . (int) $count . '</span><small>offers live</small></div>';
		} elseif ( $top ) {
			$html .= '<div class="dcn-ebanner__clock dcn-ebanner__clock--live"><small>Up to</small><span class="dcn-ebanner__big">' . (int) $top . '%</span><small>off today</small></div>';
		}
	}
	return $html . '</div>';
}

/**
 * Layer for the gentle seasonal motion (snow for Christmas, hearts for Valentine's, gifts for Women's Day...).
 * Drawn by CSS per event; hidden for visitors who turn motion off. Hot Deals stays calm.
 */
function dcn_banner_fx( $slug = '' ) {
	if ( 'hot' === $slug ) {
		return '';
	}
	return '<span class="dcn-ebanner__fx" aria-hidden="true">' . str_repeat( '<i></i>', 14 ) . '</span>';
}

function dcn_banner_clock( $date, $label ) {
	$html = '<div class="dcn-ebanner__clock dcn-countdown" data-target="' . esc_attr( $date ) . 'T00:00:00-05:00" aria-label="' . esc_attr( $label ) . '">';
	foreach ( array( 'd' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs' ) as $u => $l ) {
		$html .= '<span class="dcn-ebanner__unit"><b data-u="' . $u . '">-</b><small>' . $l . '</small></span>';
	}
	return $html . '</div>';
}

/** Between events: "Hot Deals This Week" - the 3 biggest savings, and a clock to the weekly refresh. */
function dcn_hot_banner_html() {
	$deals = dcn_hot_deals( 3 );
	if ( ! $deals ) {
		return '';
	}
	dcn_prime_store_logos(
		array_map(
			function ( $o ) {
				return (int) get_post_meta( $o->ID, '_dcn_store_id', true );
			},
			$deals
		)
	);
	$cards = '';
	foreach ( $deals as $i => $o ) {
		$sid    = (int) get_post_meta( $o->ID, '_dcn_store_id', true );
		$v      = dcn_offer_value( $o );
		$big    = 'OFF' === $v[1] ? $v[0] : ( 'SHIPPING' === $v[1] ? 'FREE' : '' );
		$small  = 'OFF' === $v[1] ? 'OFF' : ( 'SHIPPING' === $v[1] ? 'SHIPPING' : '' );
		$cards .= '<a class="dcn-hotcard" href="' . esc_url( get_permalink( $sid ) ) . '">'
			. '<span class="dcn-hotcard__rank">#' . ( $i + 1 ) . '</span>'
			. '<span' . dcn_logo_box_attrs( $sid, 'dcn-hotcard__logo' ) . '>' . dcn_store_logo_html( $sid, 'thumbnail' ) . '</span>'
			. '<span class="dcn-hotcard__text"><span class="dcn-hotcard__store">' . esc_html( get_the_title( $sid ) ) . '</span><span class="dcn-hotcard__title">' . esc_html( get_the_title( $o ) ) . '</span></span>'
			. ( $big ? '<span class="dcn-hotcard__val"><b>' . esc_html( $big ) . '</b>' . esc_html( $small ) . '</span>' : '' )
			. '</a>';
	}
	$next = dcn_week_bounds()[1];
	return '<div class="dcn dcn-ebanner dcn-ebanner--hot dcn-anim">' . dcn_banner_fx( 'hot' ) . '<div class="dcn-ebanner__text">'
		. '<span class="dcn-ebanner__eyebrow">&#9889; This week\'s picks</span>'
		. '<h2 class="dcn-ebanner__title">Hot Deals This Week</h2>'
		. '<p>The biggest savings of the week. A fresh list every Monday.</p>'
		. '<div class="dcn-hotcards">' . $cards . '</div>'
		. '<a class="dcn-btn dcn-ebanner__btn" href="' . esc_url( dcn_hot_deals_url() ) . '">See all hot deals &rarr;</a></div>'
		. '<div class="dcn-ebanner__side"><span class="dcn-ebanner__sidelabel">New picks in</span>' . dcn_banner_clock( $next, 'New picks on ' . dcn_format_date( $next ) ) . '</div>'
		. '</div>';
}

/* ---------- Event pages ---------- */

/**
 * [dcenova_event event="valentines-day"] - countdown, the event's offers (or today's best until stores
 * announce theirs) and FAQ. Older pages use events="black-friday,cyber-monday" name="Black Friday".
 */
add_shortcode( 'dcenova_event', 'dcn_sc_event' );
function dcn_sc_event( $atts ) {
	$atts = shortcode_atts(
		array(
			'event'  => '',
			'events' => '',
			'name'   => '',
			'date'   => '',
			'end'    => '',
		),
		$atts,
		'dcenova_event'
	);
	$defs = dcn_event_defs();
	$slug = sanitize_title( $atts['event'] );
	if ( ! isset( $defs[ $slug ] ) ) {
		$slug = 'black-friday';
		foreach ( $defs as $key => $def ) {
			if ( '' !== $atts['events'] && dcn_event_matches( $atts['events'], implode( ',', $def['tags'] ) ) ) {
				$slug = $key;
				break;
			}
		}
	}
	$def   = $defs[ $slug ];
	$name  = $def['name'];
	$occ   = dcn_event_occurrence( $slug );
	$start = $occ['start'];
	$end   = $occ['end'];
	$today = dcn_today();

	$offers = dcn_get_coupons(
		array(
			'event' => implode( ',', $def['tags'] ),
			'limit' => 60,
		)
	);
	$html = '<div class="dcn dcn-event">';
	// 2.13: before and during the event: the same dark banner as the homepage (countdown or "live" + 3 offers).
	// The rest of the year: a calmer "get ready" banner with a reminder sign-up and last time's best deals.
	$mine = null;
	foreach ( dcn_active_events() as $ev ) {
		if ( $ev['slug'] === $slug ) {
			$mine = $ev;
			break;
		}
	}
	if ( $mine && function_exists( 'dcn_event_hero_html' ) ) {
		$html = dcn_event_hero_html( $mine, array( 'on_page' => true ) ) . $html;
	} elseif ( $start && $today < $start ) {
		$html  = dcn_event_offseason_html( $slug, $def, $occ ) . dcn_upcoming_sales_html( $slug ) . $html;
		$html .= '<h2 class="dcn-section-title">Today&#8217;s best deals</h2></div>' . dcn_coupon_list_html( dcn_get_coupons( array( 'limit' => 12 ) ) ) . '<div class="dcn">';
		$offers = array(); // event offers are listed again when the season starts
		$skip_list = true;
	} elseif ( $start && $today <= $end ) {
		$html .= '<div class="dcn-countdown dcn-countdown--live"><span class="dcn-countdown__label">' . esc_html( $name ) . ' deals are live now</span></div>';
	}
	if ( ! empty( $skip_list ) ) {
		$html .= ''; // off-season: the list above is today's deals
	} elseif ( $offers ) {
		$html .= '<h2 class="dcn-section-title">' . esc_html( sprintf( '%d %s offers', count( $offers ), $name ) ) . '</h2></div>' . dcn_coupon_list_html( $offers ) . '<div class="dcn">';
	} else {
		$html .= '<p class="dcn-empty">Our team is collecting the best ' . esc_html( $name ) . ' deals right now - they appear here as soon as stores announce them. Meanwhile, here are today\'s top offers.</p>';
		$html .= '</div>' . dcn_coupon_list_html( dcn_get_coupons( array( 'limit' => 12 ) ) ) . '<div class="dcn">';
	}

	$year = $occ['year'];
	$day  = $start ? gmdate( 'l, F j', strtotime( $start ) ) : '';
	if ( 'black-friday' === $slug ) {
		$faq = array(
			array( sprintf( 'When is Black Friday %s?', $year ), sprintf( 'Black Friday %1$s is on %2$s. Many stores start their sales earlier in the week.', $year, $day ) ),
			array( sprintf( 'When is Cyber Monday %s?', $year ), sprintf( 'Cyber Monday %1$s is on %2$s, the Monday after Black Friday.', $year, gmdate( 'l, F j', strtotime( $start . ' +3 days' ) ) ) ),
			array( 'How do I get the best Black Friday deal?', 'Make a list before the sale, add items to your cart early, and check this page for a coupon code you can use on top of the sale price. Some stores only allow one code per order.' ),
		);
	} elseif ( 'christmas' === $slug ) {
		$faq = array(
			array( sprintf( 'When should I order Christmas gifts in %s?', $year ), 'Order as early as you can in December. International delivery can take one to three weeks, so check each store\'s shipping times and holiday cut-off dates before you buy.' ),
			array( 'Are there coupon codes for Christmas?', 'Yes - many stores run gift sales, free shipping and extra-discount codes through December. This page shows the Christmas offers we have listed, and the best offers of the day.' ),
			array( 'What if a gift needs to be returned?', 'Many stores extend their return window over the holidays. Read the store\'s return policy before you buy, especially for international orders.' ),
		);
	} else {
		$when = $start === $end ? sprintf( '%1$s %2$s is on %3$s.', $name, $year, $day ) : sprintf( '%1$s %2$s runs from %3$s to %4$s. Some stores start earlier or end later.', $name, $year, gmdate( 'F j', strtotime( $start ) ), gmdate( 'F j', strtotime( $end ) ) );
		$faq  = array(
			array( sprintf( 'When is %1$s %2$s?', $name, $year ), $when ),
			array( sprintf( 'Are there coupon codes for %s?', $name ), sprintf( 'Yes - many stores run %s sales, free shipping and extra-discount codes. This page shows the offers we have listed, and the best offers of the day.', $name ) ),
			array( 'How do I make sure a code works?', 'Read the terms on each offer (minimum order, new customers only, excluded items) and apply the code at checkout before you pay. If a code does not work, tell us with the thumbs-down button so we can check it.' ),
		);
	}
	$html .= '<section class="dcn-faq"><h2 class="dcn-section-title">' . esc_html( $name ) . ' FAQ</h2>';
	foreach ( $faq as $item ) {
		$html .= '<details class="dcn-faq__item"><summary>' . esc_html( $item[0] ) . '</summary><p>' . esc_html( $item[1] ) . '</p></details>';
	}
	return $html . '</section></div>';
}

/** Title of an event page (the year updates by itself). */
function dcn_event_page_title( $slug ) {
	$defs = dcn_event_defs();
	$year = dcn_event_occurrence( $slug )['year'];
	if ( 'black-friday' === $slug ) {
		return 'Black Friday & Cyber Monday Deals ' . $year;
	}
	if ( 'christmas' === $slug ) {
		return 'Christmas Deals & Gift Coupons ' . $year;
	}
	if ( 'new-year' === $slug ) {
		return 'Boxing Day & New Year Sales ' . $year;
	}
	return $defs[ $slug ]['name'] . ( $defs[ $slug ]['gift'] ? ' Gift Deals & Coupons ' : ' Deals & Coupon Codes ' ) . $year;
}

/** Create the event pages that are missing (each one only once, so a page you delete stays deleted). */
function dcn_setup_event_pages() {
	$made    = (array) get_option( 'dcn_event_pages_created', array() );
	$created = array();
	foreach ( dcn_event_defs() as $slug => $def ) {
		$page = get_page_by_path( $slug );
		if ( $page || in_array( $slug, $made, true ) ) {
			if ( $page && ! in_array( $slug, $made, true ) ) {
				$made[] = $slug;
			}
			continue;
		}
		$content = '<!-- wp:paragraph {"fontSize":"large"} -->' . "\n" . '<p class="has-large-font-size">' . esc_html( $def['intro'] ) . '</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n"
			. '<!-- wp:shortcode -->' . "\n" . '[dcenova_event event="' . $slug . '"]' . "\n" . '<!-- /wp:shortcode -->';
		$id      = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => dcn_event_page_title( $slug ),
				'post_name'    => $slug,
				'post_content' => $content,
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_wp_page_template', 'dcenova-wide' );
			$made[]    = $slug;
			$created[] = $def['name'];
		}
	}
	update_option( 'dcn_event_pages_created', array_values( array_unique( $made ) ), false );
	return $created ? array( 'Event pages ready: ' . implode( ', ', $created ) . '.' ) : array( 'Event pages: all in place.' );
}

/* After an update, add the new event pages by themselves (once), for sites that ran Site Setup before. */
add_action( 'admin_init', 'dcn_maybe_add_event_pages' );
function dcn_maybe_add_event_pages() {
	if ( ! current_user_can( 'publish_pages' ) || ! get_option( 'dcn_setup_done' ) || get_option( 'dcn_event_pages_version' ) === DCN_VERSION ) {
		return;
	}
	dcn_setup_event_pages();
	update_option( 'dcn_event_pages_version', DCN_VERSION, false );
}


/**
 * 2.13: an event page outside its season. Same page address all year (it keeps its place in Google):
 * days to go, a "Remind me" sign-up, and the best deals of the last run, marked "Ended" (real offers from this site).
 */
function dcn_event_offseason_html( $slug, $def, $occ ) {
	$name  = $def['name'];
	$days  = (int) round( ( strtotime( $occ['start'] . ' UTC' ) - strtotime( dcn_today() . ' UTC' ) ) / DAY_IN_SECONDS );
	$when  = gmdate( 'l, F j', strtotime( $occ['start'] ) );
	$html  = '<div class="dcn dcn-ebanner dcn-ebanner--hero dcn-ebanner--off dcn-ebanner--' . esc_attr( $slug ) . ' ' . dcn_event_style_class( $slug ) . '">' . dcn_banner_fx( $slug ) . '<span class="dcn-ebanner__deco" aria-hidden="true">' . $def['emoji'] . '</span>';
	$html .= '<div class="dcn-ebanner__text"><span class="dcn-ebanner__eyebrow"><span class="dcn-ebanner__ico" aria-hidden="true">' . $def['emoji'] . '</span>Next: ' . esc_html( $name . ' ' . $occ['year'] ) . '</span>'
		. '<h2 class="dcn-ebanner__title">' . esc_html( $name . ' ' . $occ['year'] ) . ': <span class="dcn-ebanner__hl">get ready</span></h2>'
		. '<p>' . esc_html( sprintf( '%1$s %2$s starts on %3$s. Stores often begin early deals a few weeks before - we add them as soon as they are announced.', $name, $occ['year'], $when ) ) . '</p>';
	if ( function_exists( 'dcn_sc_newsletter' ) ) {
		$html .= '<div class="dcn-ebanner__remind">' . dcn_sc_newsletter(
			array(
				'title'   => 'Remind me when ' . $name . ' deals go live',
				'compact' => '1',
				'source'  => 'event-' . $slug,
			)
		) . '</div>';
	}
	$html .= '</div>';
	// Right side: a date card - days to go, the key dates (worked out from the calendar, nothing guessed) and "Add to calendar".
	$html .= '<div class="dcn-ebanner__datecard"><div class="dcn-ebanner__clock dcn-ebanner__clock--days"><span class="dcn-ebanner__big" data-dcn-count="' . $days . '">' . $days . '</span><small>' . esc_html( 1 === $days ? 'day to go' : 'days to go' ) . '</small></div>'
		. dcn_event_dates_html( $slug, $def, $occ ) . dcn_event_calendar_links( $slug, $def, $occ ) . '</div>';

	// Last run's best deals (ended), only real offers that were on this site.
	$past = array_values(
		array_filter(
			dcn_get_coupons(
				array(
					'event'           => implode( ',', $def['tags'] ),
					'include_expired' => true,
					'limit'           => 100,
				)
			),
			function ( $o ) {
				$exp = (string) get_post_meta( $o->ID, '_dcn_expiry', true );
				return '' !== $exp && $exp < dcn_today() && $exp >= dcn_add_days( dcn_today(), -400 );
			}
		)
	);
	usort(
		$past,
		function ( $a, $b ) {
			return dcn_offer_strength( $b, false ) <=> dcn_offer_strength( $a, false );
		}
	);
	// "Black Friday 2026 in numbers" - counted from the offers this site really had.
	$stats = '';
	if ( count( $past ) >= 3 ) {
		$stores = array();
		$pcts   = array();
		$best   = null;
		foreach ( $past as $o ) {
			$stores[ (int) get_post_meta( $o->ID, '_dcn_store_id', true ) ] = true;
			$n = dcn_offer_number( $o );
			if ( 'pct' === $n[0] && $n[1] ) {
				$pcts[] = $n[1];
				if ( ! $best || $n[1] > $best[0] ) {
					$best = array( $n[1], get_the_title( (int) get_post_meta( $o->ID, '_dcn_store_id', true ) ) );
				}
			}
		}
		$bits = array( count( $past ) . ' offers', count( $stores ) . ' stores' );
		if ( count( $pcts ) >= 3 ) {
			$bits[] = 'average ' . (int) round( array_sum( $pcts ) / count( $pcts ) ) . '% off';
		}
		if ( $best ) {
			$bits[] = 'biggest ' . $best[0] . '% at ' . $best[1];
		}
		$stats = '<p class="dcn-ebanner__past-stats">' . esc_html( implode( ' · ', $bits ) ) . '</p>';
	}
	$seen  = array();
	$tiles = '';
	foreach ( $past as $o ) {
		$sid = (int) get_post_meta( $o->ID, '_dcn_store_id', true );
		if ( ! $sid || isset( $seen[ $sid ] ) || 'publish' !== get_post_status( $sid ) ) {
			continue;
		}
		$seen[ $sid ] = true;
		list( $big, $small ) = dcn_offer_value( $o );
		$tiles .= '<a class="dcn-htile dcn-htile--past" href="' . esc_url( get_permalink( $sid ) ) . '"><span' . dcn_logo_box_attrs( $sid, 'dcn-htile__logo' ) . '>' . dcn_store_logo_html( $sid, 'medium' ) . '</span>'
			. '<span class="dcn-htile__text"><span class="dcn-htile__store">' . esc_html( get_the_title( $sid ) ) . '</span><span class="dcn-htile__val"><b>' . esc_html( $big ) . '</b> ' . esc_html( $small ? $small : '' ) . '</span>'
			. '<span class="dcn-htile__ended">Ended ' . esc_html( dcn_format_date( (string) get_post_meta( $o->ID, '_dcn_expiry', true ) ) ) . '</span></span></a>';
		if ( count( $seen ) >= 3 ) {
			break;
		}
	}
	if ( $tiles ) {
		$prev = (string) ( (int) $occ['year'] - 1 );
		$html .= '<div class="dcn-ebanner__past"><p class="dcn-ebanner__past-title">' . esc_html( sprintf( '%1$s %2$s on %3$s', $name, $prev, get_bloginfo( 'name' ) ) ) . '</p>' . $stats . '<div class="dcn-ebanner__tiles">' . $tiles . '</div></div>';
	}
	return $html . '</div>';
}


/** "Add to calendar": Google Calendar link and an .ics file (Apple, Outlook). The note links back to this page. */
function dcn_event_calendar_links( $slug, $def, $occ ) {
	if ( empty( $occ['start'] ) ) {
		return '';
	}
	$url     = dcn_event_url( $slug );
	$title   = $def['name'] . ' ' . $occ['year'];
	$end     = gmdate( 'Ymd', strtotime( $occ['end'] . ' +1 day' ) );
	$details = $def['name'] . ' deals: ' . $url;
	$google  = add_query_arg(
		array(
			'action'  => 'TEMPLATE',
			'text'    => rawurlencode( $title ),
			'dates'   => str_replace( '-', '', $occ['start'] ) . '/' . $end,
			'details' => rawurlencode( $details ),
		),
		'https://calendar.google.com/calendar/render'
	);
	$ics = add_query_arg( 'dcn_ics', $slug, home_url( '/' ) );
	return '<div class="dcn-ebanner__cal"><span class="dcn-ebanner__cal-label"><span aria-hidden="true">&#128197;</span> Add to calendar</span><a class="dcn-ebanner__cal-btn" href="' . esc_url( $google ) . '" target="_blank" rel="noopener nofollow">Google</a><a class="dcn-ebanner__cal-btn" href="' . esc_url( $ics ) . '" rel="nofollow">Apple / Outlook</a></div>';
}

/* The .ics file for "Add to calendar". */
add_action( 'template_redirect', 'dcn_event_ics' );
function dcn_event_ics() {
	if ( empty( $_GET['dcn_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$slug = sanitize_title( wp_unslash( $_GET['dcn_ics'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$defs = dcn_event_defs();
	if ( ! isset( $defs[ $slug ] ) ) {
		return;
	}
	$occ = dcn_event_occurrence( $slug );
	if ( empty( $occ['start'] ) ) {
		return;
	}
	$url  = dcn_event_url( $slug );
	$esc  = function ( $t ) {
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $t );
	};
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$ics  = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//" . $host . "//Events//EN\r\nBEGIN:VEVENT\r\n"
		. 'UID:' . $slug . '-' . $occ['year'] . '@' . $host . "\r\n"
		. 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ) . "\r\n"
		. 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $occ['start'] ) . "\r\n"
		. 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $occ['end'] . ' +1 day' ) ) . "\r\n"
		. 'SUMMARY:' . $esc( $defs[ $slug ]['name'] . ' ' . $occ['year'] ) . "\r\n"
		. 'DESCRIPTION:' . $esc( $defs[ $slug ]['name'] . ' deals: ' . $url ) . "\r\n"
		. 'URL:' . $url . "\r\n"
		. "END:VEVENT\r\nEND:VCALENDAR\r\n";
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // page caches (LiteSpeed) must not keep this
	}
	do_action( 'litespeed_control_set_nocache', 'dcenova private file' );
	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $slug . '-' . $occ['year'] . '.ics"' );
	header( 'X-Robots-Tag: noindex' );
	echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}

/** "Upcoming sales": the next events that have their own page, soonest first. */
function dcn_upcoming_sales_html( $current = '' ) {
	$rows = array();
	foreach ( dcn_event_defs() as $slug => $def ) {
		$page = get_page_by_path( $slug );
		if ( ! $page || 'publish' !== $page->post_status ) {
			continue;
		}
		$occ = dcn_event_occurrence( $slug );
		if ( empty( $occ['start'] ) ) {
			continue;
		}
		$days   = (int) round( ( strtotime( $occ['start'] . ' UTC' ) - strtotime( dcn_today() . ' UTC' ) ) / DAY_IN_SECONDS );
		$rows[] = array( max( 0, $days ), $slug, $def, get_permalink( $page ) );
	}
	if ( count( $rows ) < 2 ) {
		return '';
	}
	usort(
		$rows,
		function ( $a, $b ) {
			return $a[0] <=> $b[0];
		}
	);
	$html = '<nav class="dcn dcn-upcoming" aria-label="Upcoming sales"><p class="dcn-upcoming__title">Upcoming sales</p><ol class="dcn-upcoming__list">';
	foreach ( array_slice( $rows, 0, 6 ) as $r ) {
		$when  = 0 === $r[0] ? 'live now' : ( 1 === $r[0] ? 'tomorrow' : 'in ' . $r[0] . ' days' );
		$html .= '<li' . ( $r[1] === $current ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $r[3] ) . '"' . ( $r[1] === $current ? ' aria-current="page"' : '' ) . '><span class="dcn-upcoming__emoji" aria-hidden="true">' . $r[2]['emoji'] . '</span><span class="dcn-upcoming__name">' . esc_html( $r[2]['menu'] ) . '</span><span class="dcn-upcoming__when">' . esc_html( $when ) . '</span></a></li>';
	}
	return $html . '</ol></nav>';
}

/* Event page outside its season: the banner says it all, so the short intro above it is left out. */
add_filter( 'the_content', 'dcn_event_offseason_drop_intro', 21 );
function dcn_event_offseason_drop_intro( $content ) {
	if ( ! is_page() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$post = get_queried_object();
	if ( ! $post || ! isset( dcn_event_defs()[ $post->post_name ] ) || ! has_shortcode( $post->post_content, 'dcenova_event' ) ) {
		return $content;
	}
	foreach ( dcn_active_events() as $ev ) {
		if ( $ev['slug'] === $post->post_name ) {
			return $content; // in season: keep it
		}
	}
	return preg_replace( '#^\s*<p[^>]*>.*?</p>#s', '', $content, 1 );
}


/**
 * 2.13: two clean looks, no repeating patterns. Big events (Black Friday, Christmas, New Year) use the dark look
 * (near-black with the event's accent colours); the others use the light look (soft tint, solid colour blocks).
 */
function dcn_event_style_class( $slug ) {
	$tier = function_exists( 'dcn_event_tier' ) ? dcn_event_tier( $slug )[0] : 'small';
	return 'big' === $tier ? 'dcn-ebanner--dark' : 'dcn-ebanner--light';
}


/** The key dates of an event run: "Black Friday Fri, Nov 27 / Cyber Monday Mon, Nov 30" (from the calendar). */
function dcn_event_dates_html( $slug, $def, $occ ) {
	$dates = array( array( $def['name'], gmdate( 'D, M j', strtotime( $occ['start'] ) ) ) );
	if ( 'black-friday' === $slug ) {
		$dates[] = array( 'Cyber Monday', gmdate( 'D, M j', strtotime( $occ['start'] . ' +3 days' ) ) );
	} elseif ( $occ['end'] !== $occ['start'] ) {
		$dates[0][1] .= ' &ndash; ' . gmdate( 'M j', strtotime( $occ['end'] ) );
	}
	$list = '';
	foreach ( $dates as $d ) {
		$list .= '<li><span>' . esc_html( $d[0] ) . '</span><b>' . $d[1] . '</b></li>';
	}
	return '<ul class="dcn-ebanner__dates">' . $list . '</ul>';
}
