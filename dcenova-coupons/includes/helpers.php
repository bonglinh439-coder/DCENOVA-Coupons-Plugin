<?php
/**
 * Shared helpers: option lists, dates, links and coupon queries.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Offer types: key => label shown on the badge. */
function dcn_offer_types() {
	return array(
		'code'          => 'Coupon Code',
		'deal'          => 'Deal',
		'free_shipping' => 'Free Shipping',
		'signup'        => 'Sign-up Offer',
		'free_trial'    => 'Free Trial',
		'store_link'    => 'Shop Now',
	);
}

/** Text on the action button for each offer type. */
function dcn_button_label( $type ) {
	$labels = array(
		'code'          => 'Get Code',
		'deal'          => 'Get Deal',
		'free_shipping' => 'Get Offer',
		'signup'        => 'Sign Up & Save',
		'free_trial'    => 'Start Free Trial',
		'store_link'    => 'Shop Now',
	);
	return $labels[ $type ] ?? 'Get Deal';
}

function dcn_default_categories() {
	return array(
		'Fashion & Apparel',
		'Sportswear',
		'Beauty & Fragrance',
		'Jewelry & Accessories',
		'Home & Decor',
		'Bedding',
		'Baby & Kids',
		'Arts & Crafts',
	);
}

/** Region suggestions (the field also accepts free text). */
function dcn_region_suggestions() {
	return array( 'Worldwide', 'US', 'UK', 'EU', 'US & Canada', 'Canada', 'Australia', 'Asia' );
}

/** Today's date in the site's time zone (Settings > General), Y-m-d. */
function dcn_today() {
	return (string) apply_filters( 'dcn_today', current_time( 'Y-m-d' ) );
}

/**
 * Strict date reader for CSV files. Returns Y-m-d, '' for an empty cell, or false when unreadable.
 * Accepts YYYY-MM-DD, YYYY/MM/DD, DD/MM/YYYY, DD-MM-YYYY, DD.MM.YYYY and Excel serial numbers.
 */
function dcn_parse_date_strict( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^\d{5}$/', $value ) ) { // Excel serial day number.
		return gmdate( 'Y-m-d', ( (int) $value - 25569 ) * DAY_IN_SECONDS );
	}
	$value = preg_replace( '/[ T]\d{1,2}:\d{2}(:\d{2})?$/', '', $value ); // drop a time part
	foreach ( array( 'Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y' ) as $format ) {
		$date = DateTime::createFromFormat( '!' . $format, $value, new DateTimeZone( 'UTC' ) );
		if ( $date && $date->format( $format ) === $value ) {
			return $date->format( 'Y-m-d' );
		}
		// Allow single-digit day/month, e.g. 1/2/2027.
		if ( $date && ! DateTime::getLastErrors() && $date->format( 'Y' ) >= 2000 && preg_match( '/^\d{1,4}[\/.-]\d{1,2}[\/.-]\d{1,4}$/', $value ) ) {
			$parts = preg_split( '/[\/.-]/', $value );
			$check = 'Y-m-d' === $format || 'Y/m/d' === $format ? array( (int) $parts[0], (int) $parts[1], (int) $parts[2] ) : array( (int) $parts[2], (int) $parts[1], (int) $parts[0] );
			if ( checkdate( $check[1], $check[2], $check[0] ) && $date->format( 'Y-n-j' ) === implode( '-', $check ) ) {
				return $date->format( 'Y-m-d' );
			}
		}
	}
	return false;
}

/** "Coupon Code" without a code is a deal; unknown types become deals. */
function dcn_normalise_type( $type, $code ) {
	if ( ! array_key_exists( (string) $type, dcn_offer_types() ) ) {
		$type = '' !== (string) $code ? 'code' : 'deal';
	}
	if ( 'code' === $type && '' === (string) $code ) {
		$type = 'deal';
	}
	return $type;
}

/** The offer's type as shown on the site. */
function dcn_coupon_type( $coupon_id ) {
	return dcn_normalise_type( get_post_meta( $coupon_id, '_dcn_type', true ), get_post_meta( $coupon_id, '_dcn_code', true ) );
}

/** Does an offer's region text cover the wanted region? "Worldwide" covers everything. */
function dcn_region_matches( $region_text, $wanted ) {
	$tokens = array_filter( array_map( 'trim', preg_split( '/[,|\/&;]+|\band\b/i', strtolower( (string) $region_text ) ) ) );
	$wanted = strtolower( trim( (string) $wanted ) );
	return in_array( $wanted, $tokens, true ) || in_array( 'worldwide', $tokens, true ) || in_array( 'global', $tokens, true );
}

/** Normalise a date string to Y-m-d, or '' when empty/invalid. */
function dcn_parse_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	$ts = strtotime( $value . ' UTC' );
	return $ts ? gmdate( 'Y-m-d', $ts ) : '';
}

/** Human date, e.g. "Nov 30, 2026". */
function dcn_format_date( $ymd ) {
	if ( ! $ymd ) {
		return '';
	}
	$ts = strtotime( $ymd . ' UTC' );
	return $ts ? gmdate( 'M j, Y', $ts ) : '';
}

/** Make sure a URL has a scheme and is http(s); returns '' otherwise. */
function dcn_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . ltrim( $url, '/' );
	}
	$url = esc_url_raw( $url, array( 'http', 'https' ) );
	return $url ? $url : '';
}

/** Tracked redirect URL. $kind is 'c' (coupon) or 's' (store). */
function dcn_go_url( $kind, $id ) {
	$id = absint( $id );
	if ( get_option( 'permalink_structure' ) ) {
		return home_url( "/go/{$kind}/{$id}/" );
	}
	return add_query_arg(
		array(
			'dcn_go_type' => $kind,
			'dcn_go_id'   => $id,
		),
		home_url( '/' )
	);
}

/** Where a coupon sends the shopper: its own link, else the store's affiliate link, else the store website. */
function dcn_coupon_target_url( $coupon_id ) {
	$url = get_post_meta( $coupon_id, '_dcn_affiliate_url', true );
	if ( ! $url ) {
		$url = dcn_store_target_url( (int) get_post_meta( $coupon_id, '_dcn_store_id', true ) );
	}
	return $url;
}

function dcn_store_target_url( $store_id ) {
	if ( ! $store_id ) {
		return '';
	}
	$url = get_post_meta( $store_id, '_dcn_affiliate_url', true );
	if ( ! $url ) {
		$url = get_post_meta( $store_id, '_dcn_website', true );
	}
	return $url;
}

function dcn_coupon_is_active( $coupon_id ) {
	$expiry = get_post_meta( $coupon_id, '_dcn_expiry', true );
	return ! $expiry || $expiry >= dcn_today();
}

/**
 * Query active (not expired) coupons.
 *
 * @param array $args type ('code' | 'deal' = anything but code | a single type key), store (ID),
 *                    category (term slug), region (text), limit, include_expired.
 * @return WP_Post[]
 */
function dcn_get_coupons( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'type'            => '',
			'store'           => 0,
			'category'        => '',
			'region'          => '',
			'limit'           => 50,
			'include_expired' => false,
			'expired'         => false, // true = only offers that expired in the last 180 days
			'event'           => '',    // e.g. "black-friday,cyber-monday"
			'with_adult'      => false, // 2.13.5: adult stores show only on their own pages, their category and search
		)
	);

	$meta_query = array( 'relation' => 'AND' );

	if ( $args['expired'] ) {
		$meta_query[] = array(
			'key'     => '_dcn_expiry',
			'value'   => array( gmdate( 'Y-m-d', strtotime( dcn_today() . ' -180 days' ) ), gmdate( 'Y-m-d', strtotime( dcn_today() . ' -1 day' ) ) ),
			'compare' => 'BETWEEN',
			'type'    => 'DATE',
		);
	} elseif ( ! $args['include_expired'] ) {
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_dcn_expiry',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => '_dcn_expiry',
				'value' => '',
			),
			array(
				'key'     => '_dcn_expiry',
				'value'   => dcn_today(),
				'compare' => '>=',
				'type'    => 'DATE',
			),
		);
	}

	if ( 'deal' === $args['type'] ) {
		// Everything that is not a real coupon code (also offers with no type saved).
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_dcn_type',
				'value'   => 'code',
				'compare' => '!=',
			),
			array(
				'key'     => '_dcn_type',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => '_dcn_code',
				'value' => '',
			),
		);
	} elseif ( 'code' === $args['type'] ) {
		$meta_query[] = array(
			'key'   => '_dcn_type',
			'value' => 'code',
		);
		$meta_query[] = array(
			'key'     => '_dcn_code',
			'value'   => '',
			'compare' => '!=',
		);
	} elseif ( $args['type'] ) {
		$meta_query[] = array(
			'key'   => '_dcn_type',
			'value' => sanitize_key( $args['type'] ),
		);
	}

	if ( $args['store'] ) {
		if ( 'publish' !== get_post_status( absint( $args['store'] ) ) ) {
			return array();
		}
		$meta_query[] = array(
			'key'   => '_dcn_store_id',
			'value' => absint( $args['store'] ),
		);
	} else {
		// 2.12.5: only offers of stores that are live (a deleted / draft store takes its offers off the site).
		$live = dcn_live_store_ids();
		if ( ! $args['with_adult'] && ! in_array( (string) $args['category'], dcn_adult_category_slugs(), true ) ) {
			$live = array_values( array_diff( $live, dcn_adult_store_ids() ) );
		}
		if ( ! $live ) {
			return array();
		}
		$meta_query[] = array(
			'key'     => '_dcn_store_id',
			'value'   => $live,
			'compare' => 'IN',
		);
	}

	$region = sanitize_text_field( $args['region'] );
	if ( $region ) {
		// Rough filter in SQL, exact check below.
		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_dcn_region',
				'value'   => $region,
				'compare' => 'LIKE',
			),
			array(
				'key'     => '_dcn_region',
				'value'   => 'worldwide',
				'compare' => 'LIKE',
			),
			array(
				'key'     => '_dcn_region',
				'value'   => 'global',
				'compare' => 'LIKE',
			),
		);
	}

	$event = sanitize_text_field( $args['event'] );
	if ( $event ) {
		$event_clause = array( 'relation' => 'OR' );
		foreach ( array_filter( array_map( 'sanitize_title', explode( ',', $event ) ) ) as $slug ) {
			$event_clause[] = array(
				'key'     => '_dcn_event',
				'value'   => $slug,
				'compare' => 'LIKE',
			);
		}
		$meta_query[] = $event_clause;
	}

	$query_args = array(
		'post_type'      => 'dcn_coupon',
		'post_status'    => 'publish',
		'posts_per_page' => max( 1, (int) $args['limit'] ) * ( $region ? 3 : 1 ),
		'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'        => 'date',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	);

	if ( $args['category'] ) {
		$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => 'dcn_category',
				'field'    => 'slug',
				'terms'    => sanitize_title( $args['category'] ),
			),
		);
	}

	// Featured offers first (even older ones), then the newest of the rest.
	$featured_args               = $query_args;
	$featured_args['meta_query'] = array_merge(
		$meta_query,
		array(
			array(
				'key'   => '_dcn_featured',
				'value' => '1',
			),
		)
	);
	$featured = get_posts( $featured_args );
	$limit    = $query_args['posts_per_page'];
	$rest     = array();
	if ( count( $featured ) < $limit ) {
		$query_args['posts_per_page'] = $limit - count( $featured );
		$query_args['post__not_in']   = wp_list_pluck( $featured, 'ID' ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
		$rest                         = get_posts( $query_args );
	}

	$coupons = dcn_only_live_stores( array_merge( $featured, $rest ) );
	if ( $event ) {
		$coupons = array_values(
			array_filter(
				$coupons,
				function ( $coupon ) use ( $event ) {
					return dcn_event_matches( get_post_meta( $coupon->ID, '_dcn_event', true ), $event );
				}
			)
		);
	}
	if ( $region ) {
		$coupons = array_values(
			array_filter(
				$coupons,
				function ( $coupon ) use ( $region ) {
					return dcn_region_matches( get_post_meta( $coupon->ID, '_dcn_region', true ), $region );
				}
			)
		);
	}
	return array_slice( $coupons, 0, max( 1, (int) $args['limit'] ) );
}

/** Drop offers whose store is missing, deleted or not published. */
function dcn_only_live_stores( $coupons ) {
	$store_ids = array();
	foreach ( $coupons as $coupon ) {
		$store_ids[] = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
	}
	$store_ids = array_filter( array_unique( $store_ids ) );
	if ( $store_ids ) {
		_prime_post_caches( $store_ids, false, false );
	}
	return array_values(
		array_filter(
			$coupons,
			function ( $coupon ) {
				$store_id = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
				return $store_id && 'dcn_store' === get_post_type( $store_id ) && 'publish' === get_post_status( $store_id );
			}
		)
	);
}

/**
 * Active offer counts for every store, in one query: [ store_id => count ].
 */
/** IDs of published stores (one query per page load). */
function dcn_live_store_ids() {
	static $ids = null;
	if ( null === $ids ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'dcn_store' AND post_status = 'publish'" ) );
	}
	return $ids;
}

function dcn_offer_counts() {
	static $counts = null;
	if ( null !== $counts ) {
		return $counts;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT s.meta_value AS store_id, COUNT(*) AS total
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_dcn_store_id'
			INNER JOIN {$wpdb->posts} st ON st.ID = s.meta_value AND st.post_type = 'dcn_store' AND st.post_status = 'publish'
			LEFT JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_dcn_expiry'
			WHERE p.post_type = 'dcn_coupon' AND p.post_status = 'publish'
			AND ( e.meta_value IS NULL OR e.meta_value = '' OR e.meta_value >= %s )
			GROUP BY s.meta_value",
			dcn_today()
		)
	);
	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (int) $row->store_id ] = (int) $row->total;
	}
	return $counts;
}

/** Number of active offers for a store. */
function dcn_store_offer_count( $store_id ) {
	$counts = dcn_offer_counts();
	return $counts[ (int) $store_id ] ?? 0;
}

/* ---------- Page-part cache: heavy homepage sections are built once, then reused ---------- */

/** Changes whenever a store or offer changes, so cached parts are rebuilt at once. */
function dcn_cache_version() {
	return (int) get_option( 'dcn_cache_version', 1 );
}

/**
 * Cached HTML for a page part. Rebuilt when stores/offers change, every new day (expiry dates),
 * and at least every 6 hours. Off for logged-in editors so they always see fresh content.
 */
function dcn_cached( $name, $args, $build ) {
	if ( is_user_logged_in() && current_user_can( 'edit_posts' ) || ! apply_filters( 'dcn_use_cache', true ) ) {
		return call_user_func( $build );
	}
	$key  = 'dcn_fc_' . md5( $name . '|' . wp_json_encode( $args ) . '|' . dcn_cache_version() . '|' . dcn_today() . '|' . DCN_VERSION );
	$html = get_transient( $key );
	if ( false === $html ) {
		$html = (string) call_user_func( $build );
		set_transient( $key, $html, 6 * HOUR_IN_SECONDS );
	}
	return $html;
}

function dcn_bump_cache_version() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	update_option( 'dcn_cache_version', dcn_cache_version() + 1, false );
}

add_action( 'save_post', 'dcn_maybe_bump_cache_on_post' );
add_action( 'before_delete_post', 'dcn_maybe_bump_cache_on_post' ); // deleted_post is too late: the post type is gone by then.
add_action( 'transition_post_status', 'dcn_bump_cache_on_status', 10, 3 );
function dcn_bump_cache_on_status( $new, $old, $post ) {
	if ( $new !== $old && in_array( $post->post_type, array( 'dcn_store', 'dcn_coupon' ), true ) ) {
		dcn_bump_cache_version();
	}
}
add_action( 'trashed_post', 'dcn_maybe_bump_cache_on_post' );
add_action( 'untrashed_post', 'dcn_maybe_bump_cache_on_post' );
function dcn_maybe_bump_cache_on_post( $post_id ) {
	if ( in_array( get_post_type( $post_id ), array( 'dcn_store', 'dcn_coupon', 'post', 'page' ), true ) ) {
		dcn_bump_cache_version();
	}
}

add_action( 'added_post_meta', 'dcn_maybe_bump_cache_on_meta', 10, 3 );
add_action( 'updated_post_meta', 'dcn_maybe_bump_cache_on_meta', 10, 3 );
add_action( 'deleted_post_meta', 'dcn_maybe_bump_cache_on_meta', 10, 3 );
function dcn_maybe_bump_cache_on_meta( $meta_ids, $post_id, $meta_key ) {
	// Clicks and votes change all the time and do not need a rebuild.
	if ( in_array( $meta_key, array( '_dcn_clicks', '_dcn_votes_up', '_dcn_votes_down', '_edit_lock', '_edit_last' ), true ) ) {
		return;
	}
	if ( in_array( get_post_type( $post_id ), array( 'dcn_store', 'dcn_coupon' ), true ) ) {
		dcn_bump_cache_version();
	}
}
add_action( 'set_object_terms', 'dcn_maybe_bump_cache_on_post' );
add_action( 'edited_dcn_category', 'dcn_bump_cache_version' );
add_action( 'created_dcn_category', 'dcn_bump_cache_version' );
add_action( 'delete_dcn_category', 'dcn_bump_cache_version' );

/**
 * 2.12.2: region label with a small flag (SVG, so it also shows on Windows where flag emoji do not).
 */
function dcn_region_flag_svg( $region ) {
	$r   = strtolower( trim( remove_accents( (string) $region ) ) );
	$map = array(
		'de'  => array( 'germany', 'deutschland', 'de' ),
		'fr'  => array( 'france', 'fr' ),
		'in'  => array( 'india', 'in' ),
		'us'  => array( 'us', 'usa', 'united states', 'united states of america', 'america' ),
		'gb'  => array( 'uk', 'united kingdom', 'great britain', 'england', 'gb' ),
		'au'  => array( 'australia', 'au' ),
		'ca'  => array( 'canada', 'ca' ),
		'eu'  => array( 'eu', 'europe', 'european union' ),
		'any' => array( 'worldwide', 'global', 'international', 'all countries', 'world' ),
	);
	$code = '';
	foreach ( $map as $k => $names ) {
		if ( in_array( $r, $names, true ) ) {
			$code = $k;
			break;
		}
	}
	$f = array(
		'de'  => '<rect width="24" height="5.34" fill="#000"/><rect y="5.33" width="24" height="5.34" fill="#DD0000"/><rect y="10.66" width="24" height="5.34" fill="#FFCE00"/>',
		'fr'  => '<rect width="8" height="16" fill="#0055A4"/><rect x="8" width="8" height="16" fill="#fff"/><rect x="16" width="8" height="16" fill="#EF4135"/>',
		'in'  => '<rect width="24" height="5.34" fill="#FF9933"/><rect y="5.33" width="24" height="5.34" fill="#fff"/><rect y="10.66" width="24" height="5.34" fill="#138808"/><circle cx="12" cy="8" r="2" fill="none" stroke="#000080" stroke-width=".7"/>',
		'us'  => '<rect width="24" height="16" fill="#fff"/><g fill="#B22234"><rect width="24" height="1.23"/><rect y="2.46" width="24" height="1.23"/><rect y="4.92" width="24" height="1.23"/><rect y="7.38" width="24" height="1.23"/><rect y="9.84" width="24" height="1.23"/><rect y="12.3" width="24" height="1.23"/><rect y="14.77" width="24" height="1.23"/></g><rect width="10" height="8.6" fill="#3C3B6E"/>',
		'gb'  => '<rect width="24" height="16" fill="#012169"/><path d="M0 0L24 16M24 0L0 16" stroke="#fff" stroke-width="3.2"/><path d="M0 0L24 16M24 0L0 16" stroke="#C8102E" stroke-width="1.3"/><path d="M12 0V16M0 8H24" stroke="#fff" stroke-width="5"/><path d="M12 0V16M0 8H24" stroke="#C8102E" stroke-width="3"/>',
		'au'  => '<rect width="24" height="16" fill="#012169"/><path d="M0 0L10 7M10 0L0 7" stroke="#fff" stroke-width="1.6"/><path d="M5 0V7M0 3.5H10" stroke="#fff" stroke-width="2.4"/><path d="M5 0V7M0 3.5H10" stroke="#C8102E" stroke-width="1.2"/><circle cx="5" cy="12" r="1.4" fill="#fff"/><circle cx="18" cy="4" r=".9" fill="#fff"/><circle cx="16" cy="9" r=".9" fill="#fff"/><circle cx="20" cy="8" r=".9" fill="#fff"/><circle cx="18" cy="13" r=".9" fill="#fff"/>',
		'ca'  => '<rect width="24" height="16" fill="#fff"/><rect width="6" height="16" fill="#D80621"/><rect x="18" width="6" height="16" fill="#D80621"/><path d="M12 3.2l1 2 1.6-.6-.5 2.7 1.7-1.2.3 1.2 1.4-.2-.8 1.6.8.5-3.2 2.1.3 1.2-2.1-.3V14h-1v-1.8l-2.1.3.3-1.2-3.2-2.1.8-.5-.8-1.6 1.4.2.3-1.2 1.7 1.2-.5-2.7 1.6.6z" fill="#D80621"/>',
		'eu'  => '<rect width="24" height="16" fill="#003399"/><g fill="#FFCC00">' . implode( '', array_map( function ( $i ) {
			$a = $i * M_PI / 6;
			return '<circle cx="' . round( 12 + 5 * sin( $a ), 2 ) . '" cy="' . round( 8 - 5 * cos( $a ), 2 ) . '" r=".75"/>';
		}, range( 0, 11 ) ) ) . '</g>',
		'any' => '',
	);
	if ( 'any' === $code ) {
		return '<svg class="dcn-flag dcn-flag--globe" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><circle cx="12" cy="12" r="9.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M2.5 12h19M12 2.5c3 3.2 3 15.8 0 19M12 2.5c-3 3.2-3 15.8 0 19" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>';
	}
	return $code ? '<svg class="dcn-flag" viewBox="0 0 24 16" width="21" height="14" aria-hidden="true">' . $f[ $code ] . '</svg>' : '';
}

function dcn_region_html( $region, $extra_class = '' ) {
	$region = trim( (string) $region );
	if ( '' === $region ) {
		return '';
	}
	$flag  = dcn_region_flag_svg( $region );
	$label = strtolower( $region ) === 'worldwide' ? 'Worldwide' : $region;
	$only  = $flag && ! str_contains( $flag, 'dcn-flag--globe' ) ? ' only' : '';
	return '<span class="dcn-region' . ( $flag ? ' dcn-region--flag' : '' ) . ( $extra_class ? ' ' . esc_attr( $extra_class ) : '' ) . '" title="' . esc_attr( 'This offer works in: ' . $region ) . '">' . $flag . '<span>' . esc_html( $label . $only ) . '</span></span>';
}


/** 2.13: does the front page use this shortcode? (Header and footer run outside the page content, so they ask here.) */
function dcn_front_has( $tag ) {
	static $content = null;
	if ( null === $content ) {
		$id      = (int) get_option( 'page_on_front' );
		$content = $id ? (string) get_post_field( 'post_content', $id ) : '';
	}
	return '' !== $content && has_shortcode( $content, $tag );
}


/**
 * 2.13: the visitor's real IP. The site sits behind Cloudflare, so REMOTE_ADDR is a Cloudflare server shared by many
 * visitors; Cloudflare's own header is used, but only when the request really comes from a Cloudflare address.
 */
function dcn_client_ip() {
	$remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$cf     = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' ) );
	if ( $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && dcn_is_cloudflare_ip( $remote ) ) {
		return $cf;
	}
	return $remote;
}

/** Cloudflare's published address ranges (cloudflare.com/ips). */
function dcn_is_cloudflare_ip( $ip ) {
	$ranges = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);
	$bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( false === $bin || null === $bin ) {
		return false;
	}
	foreach ( $ranges as $range ) {
		list( $net, $bits ) = explode( '/', $range );
		$nbin = inet_pton( $net );
		if ( strlen( $nbin ) !== strlen( $bin ) ) {
			continue;
		}
		$bytes = intdiv( (int) $bits, 8 );
		$rest  = (int) $bits % 8;
		if ( substr( $bin, 0, $bytes ) !== substr( $nbin, 0, $bytes ) ) {
			continue;
		}
		if ( ! $rest ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		if ( ( ord( $bin[ $bytes ] ) & $mask ) === ( ord( $nbin[ $bytes ] ) & $mask ) ) {
			return true;
		}
	}
	return false;
}


/** 2.13: is this the sample store of the example CSV file (or a store on a reserved example domain)? */
function dcn_is_sample_store( $name, $website = '' ) {
	$host = strtolower( (string) wp_parse_url( dcn_clean_url( $website ), PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', (string) $host );
	return 'example store' === strtolower( trim( (string) $name ) ) || in_array( $host, array( 'example.com', 'example.org', 'example.net' ), true );
}

/* 2.13: sample stores left over from a test import go to the Trash by themselves (their offers follow). */
add_action( 'admin_init', 'dcn_trash_sample_stores' );
function dcn_trash_sample_stores() {
	if ( get_option( 'dcn_sample_check' ) === DCN_VERSION || ! current_user_can( 'delete_posts' ) ) {
		return;
	}
	update_option( 'dcn_sample_check', DCN_VERSION, false );
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	$done = array();
	foreach ( $ids as $id ) {
		if ( dcn_is_sample_store( get_the_title( $id ), (string) get_post_meta( $id, '_dcn_website', true ) ) ) {
			wp_trash_post( $id );
			$done[] = get_the_title( $id );
		}
	}
	if ( $done ) {
		set_transient( 'dcn_sample_msg', implode( ', ', $done ), 300 );
		dcn_bump_cache_version();
	}
}
add_action( 'admin_notices', 'dcn_sample_notice' );
function dcn_sample_notice() {
	$names = get_transient( 'dcn_sample_msg' );
	if ( $names ) {
		delete_transient( 'dcn_sample_msg' );
		echo '<div class="notice notice-success is-dismissible"><p><strong>DCENOVA:</strong> sample store moved to the Trash: ' . esc_html( $names ) . '.</p></div>';
	}
}

/* ---------- 2.13.5: adult stores (e.g. Sexual Wellness) ---------- */

/** Category slugs whose stores are adult products. */
function dcn_adult_category_slugs() {
	return (array) apply_filters( 'dcn_adult_category_slugs', array( 'sexual-wellness', 'adult', 'adult-products' ) );
}

/**
 * IDs of stores in an adult category. They stay on the site (store page, their category, Stores A-Z, search)
 * but are left out of the homepage, event pages and the general Coupons / Deals lists, and no product pictures are fetched for them.
 */
function dcn_adult_store_ids() {
	static $ids = null;
	if ( null === $ids ) {
		$ids = get_posts(
			array(
				'post_type'      => 'dcn_store',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'dcn_category',
						'field'    => 'slug',
						'terms'    => dcn_adult_category_slugs(),
					),
				),
			)
		);
		$ids = array_map( 'intval', (array) $ids );
	}
	return $ids;
}

function dcn_is_adult_store( $store_id ) {
	return in_array( (int) $store_id, dcn_adult_store_ids(), true );
}

/**
 * 2.14.1: one sync at a time. Two syncs running together (a double click on "Save & sync now", or the button at the
 * same moment as the automatic run) both saw "no article yet" and created the same article twice ("...-2").
 * add_option() is atomic: only one caller can create the lock; a lock older than $ttl seconds is stale and replaced.
 */
function dcn_lock( $name, $ttl = 300 ) {
	$key = 'dcn_lock_' . $name;
	if ( add_option( $key, time(), '', false ) ) {
		return true;
	}
	$since = (int) get_option( $key );
	if ( $since && time() - $since > $ttl ) {
		delete_option( $key );
		return add_option( $key, time(), '', false );
	}
	return false;
}
function dcn_unlock( $name ) {
	delete_option( 'dcn_lock_' . $name );
}

/*
 * 2.14.5: the Google Sheet is the source of truth. When a code, a store link, an expiry date or what is published
 * really changes (from the Sheet, the MÃ CLAUDE TÌM tab, an article or by hand), the LiteSpeed page cache is emptied
 * once at the end of the request, so visitors never see an old code on a cached page.
 * WordPress fires updated_post_meta only when the value really changes, so a sync that changes nothing purges nothing.
 */
function dcn_note_content_change() {
	// 2.16.5: ask LiteSpeed to purge at once, while the response headers can still carry the purge.
	// At shutdown LiteSpeed has already sent its headers (its own shutdown hook runs at priority 0), so a purge
	// asked there only waits in a queue for the next uncached request.
	if ( empty( $GLOBALS['dcn_content_changed'] ) ) {
		do_action( 'litespeed_purge_all' );
	}
	$GLOBALS['dcn_content_changed'] = true;
}
add_action(
	'updated_post_meta',
	function ( $meta_id, $post_id, $key ) {
		if ( in_array( $key, array( '_dcn_code', '_dcn_affiliate_url', '_dcn_expiry', '_dcn_featured', '_dcn_website', '_dcn_test_result', '_dcn_test_date', '_dcn_claim', '_dcn_test_cart', '_dcn_tips', '_dcn_local' ), true ) ) { // 2.17.0: + cart example, buying tips; 2.21.2: + text in another language
			dcn_note_content_change();
		}
	},
	10,
	3
);
add_action(
	'added_post_meta',
	function ( $meta_id, $post_id, $key ) {
		if ( in_array( $key, array( '_dcn_code', '_dcn_affiliate_url', '_dcn_test_result', '_dcn_test_date', '_dcn_claim', '_dcn_test_cart', '_dcn_tips', '_dcn_local' ), true ) ) { // 2.17.0: + cart example, buying tips; 2.21.2: + text in another language
			dcn_note_content_change();
		}
	},
	10,
	3
);
// 2.21.2: buying tips or a text in another language taken off a store also empties the page cache.
add_action(
	'deleted_post_meta',
	function ( $meta_ids, $post_id, $key ) {
		if ( in_array( $key, array( '_dcn_tips', '_dcn_local' ), true ) ) {
			dcn_note_content_change();
		}
	},
	10,
	3
);
add_action(
	'transition_post_status',
	function ( $new, $old, $post ) {
		if ( $new !== $old && in_array( $post->post_type, array( 'dcn_coupon', 'dcn_store', 'post' ), true ) && ( 'publish' === $new || 'publish' === $old ) ) {
			dcn_note_content_change();
		}
	},
	10,
	3
);
add_action( 'post_updated', function ( $post_id, $after, $before ) {
	if ( 'dcn_coupon' === $after->post_type && 'publish' === $after->post_status && ( $after->post_title !== $before->post_title || $after->post_content !== $before->post_content ) ) {
		dcn_note_content_change();
	}
}, 10, 3 );
add_action( 'shutdown', 'dcn_purge_page_cache_if_changed', 1 );
function dcn_purge_page_cache_if_changed() {
	if ( empty( $GLOBALS['dcn_content_changed'] ) ) {
		return;
	}
	$GLOBALS['dcn_content_changed'] = false;
	do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (does nothing when the plugin is not installed).
	update_option( 'dcn_last_cache_purge', current_time( 'mysql' ), false );
}

/**
 * 2.15.7: every Sheet tab the site reads may keep one or more note rows ("📌 MỤC ĐÍCH TAB NÀY") above the column
 * names. Reads up to 5 rows from an open CSV handle and returns the first one that has one of $names as a column
 * (names compared without accents). The handle is left just after that row.
 *
 * @return array{0: array|false, 1: int} The header cells (false when none found) and its Sheet row number.
 */
function dcn_csv_find_header( $fh, $names ) {
	for ( $i = 0; $i < 5; $i++ ) {
		$try = fgetcsv( $fh, 0, ',', '"', '\\' );
		if ( false === $try ) {
			break;
		}
		if ( array_intersect( array_map( 'dcn_sheet_key', (array) $try ), (array) $names ) ) {
			return array( $try, $i + 1 );
		}
	}
	return array( false, 0 );
}

/**
 * 2.15.7: download a picture like a browser does. download_url() says "WordPress/x.y" and some store CDNs answer
 * "403 Forbidden" to that (cdnimg.vivaia.com). Same result as download_url(): a temporary file path, or WP_Error.
 */
function dcn_download_url( $url, $timeout = 15 ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$host   = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
	$filter = function ( $args, $req_url ) use ( $url, $host ) {
		if ( $req_url !== $url && (string) wp_parse_url( $req_url, PHP_URL_HOST ) !== $host ) {
			return $args; // a redirect to another host keeps the browser headers too, other requests are left alone
		}
		$args['user-agent'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
		$args['headers']    = array_merge(
			(array) ( $args['headers'] ?? array() ),
			array(
				// 2.24.0: no "image/avif" here. An image store (Shopify) answers with the first type it reads in this list,
				// and an AVIF logo cannot be used by the site (NIKOLATOY kept its letter instead of its logo).
				'Accept'          => 'image/webp,image/png,image/jpeg,image/gif;q=0.9,*/*;q=0.5',
				'Accept-Language' => 'en-US,en;q=0.9',
				'Referer'         => $host ? 'https://' . preg_replace( '/^(cdn|cdnimg|img|images|static|assets)\./', '', $host ) . '/' : '',
			)
		);
		return $args;
	};
	add_filter( 'http_request_args', $filter, 10, 2 );
	$tmp = download_url( $url, $timeout );
	remove_filter( 'http_request_args', $filter, 10 );
	return $tmp;
}
