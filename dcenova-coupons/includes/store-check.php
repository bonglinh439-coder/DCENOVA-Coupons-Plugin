<?php
/**
 * 2.13: checks of each store's own website (never an affiliate or short link).
 *
 * - Every day: does the website still open? Problems are listed for review (Stores > Store checks).
 * - Every week: which countries the store ships to, read from three places on the store's own site:
 *     1. the shipping page (shipping policy / delivery / FAQ),
 *     2. the shipping data stores publish for Google Shopping (schema.org shippingDetails),
 *     3. the country selector on the site.
 *   A country is shown as "Ships to" only when two places agree. Nothing found = nothing claimed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** EU member countries (our codes). */
function dcn_eu_codes() {
	return array( 'at', 'be', 'bg', 'hr', 'cy', 'cz', 'dk', 'ee', 'fi', 'fr', 'de', 'gr', 'hu', 'ie', 'it', 'lv', 'lt', 'lu', 'mt', 'nl', 'pl', 'pt', 'ro', 'sk', 'si', 'es', 'se' );
}

/** Country names (and common short forms) => our code ("uk" for the United Kingdom, like offer regions). */
function dcn_country_name_map() {
	return array(
		'united states of america' => 'us', 'united states' => 'us', 'usa' => 'us', 'u.s.a.' => 'us', 'u.s.' => 'us', 'the us' => 'us', 'contiguous us' => 'us', 'continental us' => 'us', 'lower 48' => 'us',
		'canada' => 'ca', 'mexico' => 'mx', 'united kingdom' => 'uk', 'great britain' => 'uk', 'the uk' => 'uk', 'england' => 'uk', 'scotland' => 'uk', 'wales' => 'uk', 'northern ireland' => 'uk',
		'australia' => 'au', 'new zealand' => 'nz', 'ireland' => 'ie', 'germany' => 'de', 'france' => 'fr', 'italy' => 'it', 'spain' => 'es', 'portugal' => 'pt', 'netherlands' => 'nl', 'the netherlands' => 'nl', 'belgium' => 'be',
		'luxembourg' => 'lu', 'austria' => 'at', 'switzerland' => 'ch', 'sweden' => 'se', 'norway' => 'no', 'denmark' => 'dk', 'finland' => 'fi', 'iceland' => 'is', 'poland' => 'pl', 'czech republic' => 'cz', 'czechia' => 'cz',
		'slovakia' => 'sk', 'slovenia' => 'si', 'hungary' => 'hu', 'romania' => 'ro', 'bulgaria' => 'bg', 'greece' => 'gr', 'croatia' => 'hr', 'estonia' => 'ee', 'latvia' => 'lv', 'lithuania' => 'lt', 'malta' => 'mt', 'cyprus' => 'cy',
		'india' => 'in', 'japan' => 'jp', 'south korea' => 'kr', 'korea' => 'kr', 'china' => 'cn', 'hong kong' => 'hk', 'taiwan' => 'tw', 'singapore' => 'sg', 'malaysia' => 'my', 'thailand' => 'th', 'vietnam' => 'vn', 'philippines' => 'ph', 'indonesia' => 'id',
		'united arab emirates' => 'ae', 'uae' => 'ae', 'saudi arabia' => 'sa', 'israel' => 'il', 'south africa' => 'za', 'brazil' => 'br', 'chile' => 'cl', 'colombia' => 'co', 'argentina' => 'ar', 'puerto rico' => 'pr',
	);
}

/** "GB" / "gb" / "UK" -> "uk"; other ISO codes lowercased. */
function dcn_norm_country( $code ) {
	$code = strtolower( trim( (string) $code ) );
	return 'gb' === $code ? 'uk' : $code;
}

/* ---------- Scheduling (runs inside the hourly batch from daily.php) ---------- */

add_action( 'dcn_hourly_batch', 'dcn_store_checks_batch', 20 );
function dcn_store_checks_batch() {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	if ( ! get_option( 'dcn_ship_part_fix' ) ) {
		// 2.25.1, once: look again at stores where the old reading left out the United States or Canada.
		foreach ( $ids as $id ) {
			$old = (array) get_post_meta( $id, '_dcn_ship', true );
			if ( array_intersect( array( 'us', 'ca' ), (array) ( $old['no'] ?? array() ) ) ) {
				delete_post_meta( $id, '_dcn_ship_checked' );
			}
		}
		update_option( 'dcn_ship_part_fix', 1, false );
	}
	if ( ! get_option( 'dcn_ship_not_now_fix' ) ) {
		// 2.25.2, once: look again at stores where only one source names Canada (it may be a "not shipping to Canada" line).
		foreach ( $ids as $id ) {
			$old = (array) get_post_meta( $id, '_dcn_ship', true );
			if ( in_array( 'ca', (array) ( $old['one'] ?? array() ), true ) ) {
				delete_post_meta( $id, '_dcn_ship_checked' );
			}
		}
		update_option( 'dcn_ship_not_now_fix', 1, false );
	}
	$site = 0;
	$ship = 0;
	foreach ( $ids as $id ) {
		if ( ! dcn_clean_url( get_post_meta( $id, '_dcn_website', true ) ) ) {
			continue;
		}
		if ( $site < (int) apply_filters( 'dcn_site_checks_per_hour', 8 ) && get_post_meta( $id, '_dcn_site_checked', true ) !== dcn_today() ) {
			dcn_check_store_site( $id );
			++$site;
		}
		$last = (string) get_post_meta( $id, '_dcn_ship_checked', true );
		if ( $ship < (int) apply_filters( 'dcn_ship_checks_per_hour', 3 ) && ( '' === $last || $last <= dcn_add_days( dcn_today(), -7 ) ) && ! dcn_store_is_digital( $id ) ) {
			dcn_check_store_shipping( $id );
			++$ship;
		}
		if ( $site >= 8 && $ship >= 3 ) {
			break;
		}
	}
}

/** GET a page of the store's own website. @return array{code:int, html:string, url:string, error:string} */
function dcn_store_get( $url, $timeout = 10 ) {
	$cache = &$GLOBALS['dcn_store_get_cache']; // one read per page per run (reset between test runs by unsetting it)
	if ( ! is_array( $cache ) ) {
		$cache = array();
	}
	if ( isset( $cache[ $url ] ) ) {
		return $cache[ $url ];
	}
	$res = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => $timeout,
			'redirection'         => 5,
			'limit_response_size' => 3 * MB_IN_BYTES,
			'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
			'headers'             => array( 'Accept-Language' => 'en-US,en;q=0.9' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		$out = array( 'code' => 0, 'html' => '', 'url' => $url, 'error' => $res->get_error_message() );
	} else {
		$final = $url;
		if ( isset( $res['http_response'] ) && is_object( $res['http_response'] ) && method_exists( $res['http_response'], 'get_response_object' ) ) {
			$obj   = $res['http_response']->get_response_object();
			$final = ! empty( $obj->url ) ? (string) $obj->url : $url;
		}
		$out = array( 'code' => (int) wp_remote_retrieve_response_code( $res ), 'html' => (string) wp_remote_retrieve_body( $res ), 'url' => $final, 'error' => '' );
	}
	$cache[ $url ] = $out;
	return $out;
}

/* ---------- Daily: does the website open? ---------- */

/**
 * Result in _dcn_site: status ok | blocked | moved | error, with the day it started and how many days in a row.
 * "blocked" (the site refuses robots) is not an error: the site works for shoppers.
 */
function dcn_check_store_site( $store_id ) {
	$website = dcn_clean_url( get_post_meta( $store_id, '_dcn_website', true ) );
	update_post_meta( $store_id, '_dcn_site_checked', dcn_today() );
	if ( ! $website ) {
		return '';
	}
	$r    = dcn_store_get( $website );
	$host = function ( $u ) {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
	};
	if ( 200 === $r['code'] ) {
		$status = $host( $r['url'] ) && $host( $r['url'] ) !== $host( $website ) ? 'moved' : 'ok';
	} elseif ( in_array( $r['code'], array( 401, 403, 429, 503 ), true ) ) {
		$status = 'blocked';
	} else {
		$status = 'error';
	}
	$old  = (array) get_post_meta( $store_id, '_dcn_site', true );
	$days = ( ! empty( $old['status'] ) && $old['status'] === $status ) ? (int) ( $old['days'] ?? 1 ) + 1 : 1;
	update_post_meta(
		$store_id,
		'_dcn_site',
		array(
			'status' => $status,
			'code'   => $r['code'],
			'final'  => 'moved' === $status ? $r['url'] : '',
			'error'  => $r['error'],
			'since'  => ( ! empty( $old['status'] ) && $old['status'] === $status && ! empty( $old['since'] ) ) ? $old['since'] : dcn_today(),
			'days'   => $days,
		)
	);
	return $status;
}

/* ---------- Weekly: where does the store ship? ---------- */

/**
 * Read the three sources and save the result in _dcn_ship:
 *   yes   => countries two sources agree on,
 *   one   => countries only one source names,
 *   no    => countries the shipping page clearly leaves out ("we only ship to the US"),
 *   world => two sources say worldwide,
 *   level => confirmed | partial | unknown | conflict, plus where each source was found.
 */
function dcn_check_store_shipping( $store_id ) {
	update_post_meta( $store_id, '_dcn_ship_checked', dcn_today() );
	$website = dcn_clean_url( get_post_meta( $store_id, '_dcn_website', true ) );
	if ( ! $website ) {
		return array();
	}
	$home = dcn_store_get( $website );
	$html = 200 === $home['code'] ? $home['html'] : '';
	$base = untrailingslashit( preg_replace( '#^(https?://[^/]+).*$#', '$1', 200 === $home['code'] ? $home['url'] : $website ) );

	$sources = array();

	// 1. Shipping page.
	$policy = $html ? dcn_find_shipping_page( $html, $base ) : array( '', '' );
	if ( '' !== $policy[1] ) {
		$read = dcn_read_shipping_text( dcn_page_text( $policy[1] ) );
		if ( $read['world'] || $read['codes'] || $read['no'] ) {
			$read['where']     = $policy[0];
			$sources['policy'] = $read;
		}
	}

	// 2. Shipping data for Google Shopping (homepage, else one product page).
	$feed = $html ? dcn_read_schema_shipping( $html ) : array();
	if ( ! $feed ) {
		$product = dcn_store_sample_product_url( $store_id, $html, $base );
		if ( $product ) {
			$p    = dcn_store_get( $product );
			$feed = 200 === $p['code'] ? dcn_read_schema_shipping( $p['html'] ) : array();
		}
	}
	if ( $feed ) {
		$sources['feed'] = array(
			'world' => false,
			'codes' => $feed,
			'no'    => array(),
			'only'  => false,
		);
	}

	// 3. Country selector.
	$sel = $html ? dcn_read_country_selector( $html ) : array();
	if ( count( $sel ) >= 2 ) {
		$sources['selector'] = array(
			'world' => count( $sel ) >= 150,
			'codes' => $sel,
			'no'    => array(),
			'only'  => false,
		);
	}

	$result = dcn_combine_shipping( $sources );
	$result['checked'] = dcn_today();
	$result['policy']  = isset( $sources['policy'] ) ? $sources['policy']['where'] : '';
	$result['found']   = array_keys( $sources );
	$result['readable'] = '' !== $html;

	$old = (array) get_post_meta( $store_id, '_dcn_ship', true );
	if ( ! empty( $old['level'] ) && ( $old['yes'] ?? array() ) != $result['yes'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
		$result['changed'] = dcn_today(); // listed for a look in the report
	}
	update_post_meta( $store_id, '_dcn_ship', $result );
	dcn_bump_cache_version();
	return $result;
}

/** @return array{0:string,1:string} [ url, html ] of the store's shipping page, or [ '', '' ]. */
function dcn_find_shipping_page( $html, $base ) {
	$tried = array();
	$links = array();
	if ( preg_match_all( '#<a\b[^>]*href=["\']([^"\'\#]+)["\'][^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $a ) {
			$href = html_entity_decode( $a[1] );
			$text = strtolower( trim( wp_strip_all_tags( $a[2] ) ) );
			$h    = strtolower( $href );
			if ( preg_match( '#/(collections|products|product|cart|account)/#', $h ) ) {
				continue; // "Free shipping" banners link to products, not to the policy
			}
			$score = 0;
			if ( false !== strpos( $h, 'shipping-policy' ) || false !== strpos( $h, 'policies/shipping' ) ) {
				$score = 5;
			} elseif ( preg_match( '/shipping|delivery|international/', $h ) || preg_match( '/^(shipping|delivery|shipping (policy|info|information|& returns|and returns)|international shipping)/', $text ) ) {
				$score = 3;
			} elseif ( preg_match( '/^(faq|faqs|help)$/', $text ) ) {
				$score = 1;
			}
			if ( $score ) {
				$links[ dcn_absolute_url( $href, $base ) ] = $score;
			}
		}
	}
	arsort( $links );
	$candidates = array_keys( array_filter( $links ) );
	foreach ( array( '/policies/shipping-policy', '/pages/shipping', '/pages/shipping-policy', '/shipping', '/shipping-policy', '/pages/shipping-delivery', '/pages/shipping-information', '/pages/faq' ) as $path ) {
		$candidates[] = $base . $path;
	}
	$host = wp_parse_url( $base, PHP_URL_HOST );
	foreach ( $candidates as $url ) {
		if ( ! $url || isset( $tried[ $url ] ) || count( $tried ) >= 5 || wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
			continue;
		}
		$tried[ $url ] = true;
		$r             = dcn_store_get( $url, 8 );
		if ( 200 === $r['code'] && preg_match( '/\bship(s|ping|ped)?\b|\bdeliver/i', dcn_page_text( $r['html'] ) ) ) {
			return array( $url, $r['html'] );
		}
	}
	return array( '', '' );
}

/**
 * What a shipping page says.
 *
 * @return array{world:bool, codes:string[], no:string[], only:bool}
 */
function dcn_read_shipping_text( $text ) {
	$out   = array( 'world' => false, 'codes' => array(), 'no' => array(), 'only' => false );
	$names = dcn_country_name_map();
	$lower = strtolower( (string) $text );
	$sentences = preg_split( '/(?<=[.!?])\s+/', $lower );
	foreach ( $sentences as $s ) {
		if ( ! preg_match( '/\bship|\bdeliver/', $s ) || strlen( $s ) > 400 ) {
			continue;
		}
		// "ships from China", "based in the UK", "made in Germany" say nothing about where it ships to.
		$s   = preg_replace( '/\b(?:ships? from|shipped from|dispatched from|sent from|from our|from the|from|based in|located in|made in|warehouses? in|headquartered in|designed in)\s+(?:the\s+)?[a-z]+(?:\s+(?!to\b)[a-z]+){0,3}/', ' ', $s );
		$neg = preg_match( '/\b(do not|don\'t|does not|cannot|can\'t|unable to|not able to|no longer)\b[^.]{0,30}\b(ship|deliver)/', $s )
			// 2.25.1: "Delivery is unavailable to ...", but not "Express / free shipping is not available to ...".
			|| ( preg_match( '/\b(ship|deliver)\w*[^.]{0,20}\b(?:unavailable|not available)\b/', $s ) && ! preg_match( '/\b(free|express|expedited|overnight|next[- ]day|same[- ]day|two[- ]day|2[- ]day|weekend|saturday|cash on)\b/', $s ) )
			// 2.25.2: "We are currently not shipping to Canada", "not currently able to ship to ...", "stopped shipping to ...", "Shipping to ... is suspended".
			|| preg_match( '/(?:\bnot|n\'t|n\x{2019}t)\s+(?:(?:currently|presently|yet|temporarily|now)\s+)?(?:able to\s+)?(?:ship|deliver)(?:ping|ing)?\s+(?:(?:orders|products|items|anything)\s+)?to\b/u', $s )
			|| preg_match( '/\b(?:stopped|paused|suspended|discontinued)\s+(?:all\s+)?(?:shipping|shipments|delivering|deliveries|delivery)\s+to\b/', $s )
			|| preg_match( '/\b(?:shipping|shipments|deliveries|delivery)\s+to\b[^.]{0,40}\b(?:is|are)\s+(?:currently\s+|temporarily\s+)?(?:suspended|paused|on hold)\b/', $s );
		if ( ! $neg && preg_match( '/\b(worldwide|internationally|globally|all over the world|to (?:most|all|every) countr|to over \d+ countries|to \d{2,3}\+? countries|international (?:shipping|orders|customers) (?:is|are) (?:available|welcome|accepted))/', $s ) ) {
			$out['world'] = true;
		}
		$only = ! $neg && preg_match( '/\b(only|exclusively)\b[^.]{0,25}\b(ship|deliver)|\b(ship|deliver)\w*[^.]{0,40}\bonly\b|\bwithin the (?:contiguous|continental)\b/', $s );
		$hit  = array();
		foreach ( $names as $name => $code ) {
			if ( preg_match( '/(?<![a-z])' . preg_quote( $name, '/' ) . '(?![a-z])/', $s ) ) {
				$hit[ $code ] = true;
			}
		}
		if ( preg_match( '/(?<![a-z])(?:the )?(?:eu|european union|europe)(?![a-z])/', $s ) ) {
			foreach ( dcn_eu_codes() as $c ) {
				$hit[ $c ] = true;
			}
		}
		if ( ! $hit ) {
			continue;
		}
		if ( $neg && preg_match( '/\boutside\s+(?:of\s+)?(?:the\s+)?(?:contiguous\s+|continental\s+)?(?:united|us|usa|u\.s|canada|uk|eu|european|australia)\b/', $s ) ) {
			$neg  = false; // 2.25.1: "We do not ship outside the United States" means only the United States.
			$only = true;
		}
		if ( $neg ) {
			// 2.25.1: "In the United States we do not deliver to Hawaii or Alaska" leaves out a part of the country, not the country.
			$part = array_intersect( array_keys( $hit ), dcn_part_of_country_left_out( $s ) );
			$out['codes'] = array_merge( $out['codes'], $part );
			$out['no']    = array_merge( $out['no'], array_diff( array_keys( $hit ), $part ) );
		} else {
			$out['codes'] = array_merge( $out['codes'], array_keys( $hit ) );
			if ( $only ) {
				$out['only'] = true;
			}
		}
	}
	$out['codes'] = array_values( array_unique( $out['codes'] ) );
	$out['no']    = array_values( array_diff( array_unique( $out['no'] ), $out['codes'] ) );
	if ( $out['only'] ) {
		$out['world'] = false; // "we only ship within the US" beats a general "international customers" line
	}
	return $out;
}

/**
 * 2.25.1: countries of which a "we do not deliver to ..." sentence names only a part (Hawaii, Yukon, ...).
 * The country itself must be named as the place that part is in ("in the United States", "Yukon (YT) in Canada").
 * "We do not ship to Canada, Alaska or Hawaii" still leaves Canada out. @return string[]
 */
function dcn_part_of_country_left_out( $s ) {
	$parts = array(
		'us' => array( 'hawaii|alaska|guam|puerto rico|u\.?s\.? territories|p\.?o\.? box(?:es)?', 'united states(?: of america)?|usa|us|u\.s\.' ),
		'ca' => array( 'yukon|nunavut|northwest territories|newfoundland|labrador|p\.?o\.? box(?:es)?', 'canada' ),
	);
	$out = array();
	foreach ( $parts as $code => $p ) {
		if ( preg_match( '/\b(?:' . $p[0] . ')\b/', $s ) && preg_match( '/\b(?:in|within)\s+(?:the\s+)?(?:' . $p[1] . ')(?![a-z])/', $s ) ) {
			$out[] = $code;
		}
	}
	return $out;
}

/** Countries in schema.org shippingDetails > shippingDestination > addressCountry (JSON-LD). @return string[] */
function dcn_read_schema_shipping( $html ) {
	$codes = array();
	if ( ! preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', (string) $html, $m ) ) {
		return $codes;
	}
	$walk = function ( $node, $in_dest ) use ( &$walk, &$codes ) {
		if ( ! is_array( $node ) ) {
			return;
		}
		foreach ( $node as $k => $v ) {
			if ( 'shippingDestination' === $k ) {
				$walk( is_array( $v ) ? $v : array(), true );
			} elseif ( $in_dest && 'addressCountry' === $k ) {
				foreach ( (array) $v as $c ) {
					$c = is_array( $c ) ? ( $c['name'] ?? '' ) : $c;
					if ( preg_match( '/^[A-Za-z]{2}$/', (string) $c ) ) {
						$codes[] = dcn_norm_country( $c );
					}
				}
			} elseif ( is_array( $v ) ) {
				$walk( $v, $in_dest );
			}
		}
	};
	foreach ( $m[1] as $json ) {
		$data = json_decode( html_entity_decode( trim( $json ) ), true );
		$walk( is_array( $data ) ? $data : array(), false );
	}
	return array_values( array_unique( $codes ) );
}

/** Country codes offered in the site's country / region selector. @return string[] */
function dcn_read_country_selector( $html ) {
	$codes = array();
	$zones = array();
	if ( preg_match_all( '#<localization-form\b.*?</localization-form>#is', $html, $m ) ) {
		$zones = $m[0];
	}
	if ( preg_match_all( '#<select\b[^>]*name=["\'](?:country_code|localization\[country\]|country)["\'][^>]*>.*?</select>#is', $html, $m2 ) ) {
		$zones = array_merge( $zones, $m2[0] );
	}
	foreach ( $zones as $z ) {
		if ( preg_match_all( '/(?:data-value|value)=["\']([A-Za-z]{2})["\']/', $z, $c ) ) {
			foreach ( $c[1] as $code ) {
				$codes[] = dcn_norm_country( $code );
			}
		}
	}
	return array_values( array_unique( $codes ) );
}

/** One product page of the store (for its shipping data). */
function dcn_store_sample_product_url( $store_id, $html, $base ) {
	$items = array_filter( (array) get_post_meta( $store_id, '_dcn_products', true ), 'is_array' );
	foreach ( $items as $it ) {
		if ( ! empty( $it['url'] ) ) {
			return $it['url'];
		}
	}
	if ( preg_match( '#href=["\']((?:https?://[^"\']+)?/products?/[^"\'\#?]+)#i', (string) $html, $m ) ) {
		return dcn_absolute_url( html_entity_decode( $m[1] ), $base );
	}
	return '';
}

/** Put the sources together. A country counts as "yes" only when two sources name it (or say worldwide). */
function dcn_combine_shipping( $sources ) {
	$all = array();
	foreach ( $sources as $s ) {
		$all = array_merge( $all, $s['codes'] );
	}
	$all     = array_values( array_unique( $all ) );
	$world_n = count(
		array_filter(
			$sources,
			function ( $s ) {
				return $s['world'];
			}
		)
	);
	$yes = array();
	$one = array();
	foreach ( $all as $code ) {
		$n = 0;
		foreach ( $sources as $s ) {
			if ( in_array( $code, $s['codes'], true ) || ( $s['world'] && ! in_array( $code, $s['no'], true ) ) ) {
				++$n;
			}
		}
		if ( $n >= 2 ) {
			$yes[] = $code;
		} else {
			$one[] = $code;
		}
	}
	$no = array();
	if ( isset( $sources['policy'] ) ) {
		$no = $sources['policy']['no'];
		if ( $sources['policy']['only'] ) {
			// "We only ship to the US": every country the page does not name is a "no", unless another source lists it.
			$no = array_merge( $no, array( '*' ) );
		}
	}
	$conflict = false;
	foreach ( $sources as $k => $s ) {
		if ( 'policy' !== $k && isset( $sources['policy'] ) && ( array_intersect( $s['codes'], $sources['policy']['no'] ) || ( $sources['policy']['only'] && array_diff( $s['codes'], $sources['policy']['codes'] ) && count( $s['codes'] ) > count( $sources['policy']['codes'] ) + 2 ) ) ) {
			$conflict = true;
		}
	}
	$world = $world_n >= 2;
	if ( $conflict ) {
		$level = 'conflict';
	} elseif ( $world || $yes ) {
		$level = 'confirmed';
	} elseif ( $one || $world_n ) {
		$level = 'partial';
	} else {
		$level = 'unknown';
	}
	return array(
		'world'      => $world,
		'world_one'  => 1 === $world_n,
		'yes'        => $yes,
		'one'        => $one,
		'no'         => array_values( array_unique( $no ) ),
		'level'      => $level,
		'n_sources'  => count( $sources ),
	);
}

/**
 * How a store ships to one country: 'yes' (2 sources), 'likely' (1 source), 'no' (the shipping page leaves it out),
 * or '' (not known). Used for the order of lists and the store page.
 */
/**
 * 2.13.5: software and online services (every category of the store is a digital one) have nothing to ship,
 * so the weekly shipping lookup, the "Ships to" box and the shipping report rows skip them.
 */
function dcn_store_is_digital( $store_id ) {
	static $memo = array();
	$store_id = (int) $store_id;
	if ( ! isset( $memo[ $store_id ] ) ) {
		$digital = (array) apply_filters( 'dcn_digital_categories', array( 'ai-software', 'business-marketing', 'finance-investing' ) );
		$terms   = get_the_terms( $store_id, 'dcn_category' ); // uses the term cache
		$slugs   = $terms && ! is_wp_error( $terms ) ? wp_list_pluck( $terms, 'slug' ) : array();
		$memo[ $store_id ] = $slugs && ! array_diff( $slugs, $digital );
	}
	return $memo[ $store_id ];
}

function dcn_ship_answer( $store_id, $code ) {
	$s = (array) get_post_meta( $store_id, '_dcn_ship', true );
	if ( empty( $s['level'] ) || 'conflict' === $s['level'] ) {
		return '';
	}
	$code = dcn_norm_country( $code );
	if ( in_array( $code, $s['yes'], true ) ) {
		return 'yes';
	}
	if ( in_array( $code, $s['no'], true ) || ( in_array( '*', $s['no'], true ) && ! in_array( $code, $s['one'], true ) ) ) {
		return 'no';
	}
	if ( $s['world'] ) {
		return 'yes';
	}
	if ( in_array( $code, $s['one'], true ) || ! empty( $s['world_one'] ) ) {
		return 'likely';
	}
	return '';
}

/** data-ship="us ca uk" data-ship-no="..." data-ship-world="1" for the browser (country order). */
function dcn_ship_data_attrs( $store_id ) {
	if ( dcn_store_is_digital( $store_id ) ) {
		return '';
	}
	$s = (array) get_post_meta( $store_id, '_dcn_ship', true );
	if ( empty( $s['level'] ) || 'conflict' === $s['level'] || 'unknown' === $s['level'] ) {
		return '';
	}
	$no   = in_array( '*', $s['no'], true ) ? array( '*' ) : $s['no'];
	$attr = ' data-ship="' . esc_attr( implode( ' ', $s['yes'] ) ) . '"';
	$attr .= $s['one'] ? ' data-ship-one="' . esc_attr( implode( ' ', $s['one'] ) ) . '"' : '';
	$attr .= $no ? ' data-ship-no="' . esc_attr( implode( ' ', $no ) ) . ( in_array( '*', $no, true ) ? '" data-ship-only="' . esc_attr( implode( ' ', array_merge( $s['yes'], $s['one'] ) ) ) : '' ) . '"' : '';
	$attr .= $s['world'] ? ' data-ship-world="1"' : ( ! empty( $s['world_one'] ) ? ' data-ship-world="likely"' : '' );
	return $attr;
}

/** Store page line: "Ships to: Worldwide · checked Nov 20" or the honest "not listed" note. */
function dcn_ship_summary_html( $store_id ) {
	if ( dcn_store_is_digital( $store_id ) ) {
		return '';
	}
	$s = (array) get_post_meta( $store_id, '_dcn_ship', true );
	if ( empty( $s['checked'] ) ) {
		return ''; // not looked at yet: say nothing
	}
	$names = dcn_country_display_names();
	$label = function ( $codes ) use ( $names ) {
		$codes = array_values( array_intersect( array_keys( $names ), $codes ) ); // main countries first, in a fixed order
		$shown = array_slice( $codes, 0, 4 );
		$more  = count( $codes ) - count( $shown );
		return implode( ', ', array_map( function ( $c ) use ( $names ) { return $names[ $c ]; }, $shown ) ) . ( $more > 0 ? ' + ' . $more . ' more' : '' ); // phpcs:ignore
	};
	$date = ' <span class="dcn-ship__date">Checked ' . esc_html( dcn_format_date( $s['checked'] ) ) . '</span>';
	if ( 'confirmed' === $s['level'] ) {
		$text = $s['world'] ? 'Worldwide' : $label( $s['yes'] );
		if ( '' === $text ) {
			$text = count( $s['yes'] ) . ' countries';
		}
		return '<span class="dcn-ship dcn-ship--yes">&#10003; ' . esc_html( $text ) . '</span>' . $date;
	}
	if ( 'partial' === $s['level'] ) {
		$text = ! empty( $s['world_one'] ) ? 'Worldwide' : $label( $s['one'] );
		$text = '' !== $text ? $text : count( $s['one'] ) . ' countries';
		$src  = ! empty( $s['policy'] ) ? ' (store&#8217;s shipping page)' : ' (store&#8217;s website)';
		return '<span class="dcn-ship">' . esc_html( $text ) . $src . '</span>' . $date;
	}
	return '<span class="dcn-ship dcn-ship--unknown">Countries not listed on the store&#8217;s website. Check at checkout.</span>' . $date;
}

/** Names of the countries in the picker (fixed order). */
function dcn_country_display_names() {
	return array(
		'us' => 'United States', 'uk' => 'United Kingdom', 'ca' => 'Canada', 'au' => 'Australia', 'nz' => 'New Zealand', 'ie' => 'Ireland',
		'de' => 'Germany', 'fr' => 'France', 'it' => 'Italy', 'es' => 'Spain', 'nl' => 'Netherlands', 'be' => 'Belgium', 'at' => 'Austria', 'ch' => 'Switzerland',
		'se' => 'Sweden', 'dk' => 'Denmark', 'no' => 'Norway', 'fi' => 'Finland', 'pl' => 'Poland', 'pt' => 'Portugal',
		'in' => 'India', 'sg' => 'Singapore', 'jp' => 'Japan', 'ae' => 'United Arab Emirates', 'mx' => 'Mexico',
	);
}

/* ---------- Admin: Stores > Store checks (what needs a look) ---------- */

add_action( 'admin_menu', 'dcn_store_checks_menu' );
function dcn_store_checks_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Store checks', 'Store checks', 'edit_posts', 'dcn-store-checks', 'dcn_store_checks_page' );
}

/** Rows that need a look: website problems, unknown or changed shipping. */
function dcn_store_check_report() {
	$rows = array();
	$ids  = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		$site = (array) get_post_meta( $id, '_dcn_site', true );
		$ship = (array) get_post_meta( $id, '_dcn_ship', true );
		$name = get_the_title( $id );
		$web  = (string) get_post_meta( $id, '_dcn_website', true );
		if ( ! empty( $site['status'] ) && 'error' === $site['status'] && (int) $site['days'] >= 2 ) {
			$rows[] = array( 'LINK', $name, $web, 'Website does not open (' . ( $site['code'] ? 'error ' . $site['code'] : 'no answer' ) . ') since ' . $site['since'] );
		} elseif ( ! empty( $site['status'] ) && 'moved' === $site['status'] ) {
			$rows[] = array( 'LINK', $name, $web, 'Website now goes to ' . $site['final'] . ' - check the WEBSITE column' );
		} elseif ( ! empty( $site['status'] ) && 'blocked' === $site['status'] && (int) $site['days'] >= 7 ) {
			$rows[] = array( 'CHECK', $name, $web, 'Website refuses automatic checks for ' . (int) $site['days'] . ' days - needs a manual look' );
		}
		if ( dcn_store_is_digital( $id ) ) {
			$ship = array(); // nothing to ship
		}
		if ( ! empty( $ship['level'] ) && in_array( $ship['level'], array( 'unknown', 'conflict' ), true ) ) {
			$rows[] = array( 'SHIPPING', $name, $web, 'unknown' === $ship['level'] ? ( empty( $ship['readable'] ) ? 'Website could not be read - look up shipping by hand' : 'No shipping countries found on the website - look up by hand' ) : 'Shipping sources disagree - look up by hand' );
		} elseif ( ! empty( $ship['changed'] ) && $ship['changed'] >= dcn_add_days( dcn_today(), -7 ) ) {
			$rows[] = array( 'SHIPPING', $name, $web, 'Shipping countries changed on ' . $ship['changed'] );
		}
	}
	return apply_filters( 'dcn_store_check_report', $rows );
}

function dcn_store_checks_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$rows = dcn_store_check_report();
	echo '<div class="wrap"><h1>Store checks</h1><p>Checked by themselves: every website each day, shipping countries each week. Only stores that need a look are listed.</p>';
	echo '<div class="notice notice-info inline"><p><strong>See this list in your Google Sheet:</strong> add a tab named <em>CẢNH BÁO</em>, click cell A1 and paste this formula (it refreshes by itself):<br><input type="text" readonly class="large-text code" onclick="this.select()" value="' . esc_attr( '=IMPORTDATA("' . dcn_report_url() . '")' ) . '"></p></div>';
	if ( ! $rows ) {
		echo '<p><strong>Nothing to look at - every store checked fine.</strong></p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Type</th><th>Store</th><th>Website</th><th>What we found</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* ---------- Report for the owner's Google Sheet (no connector needed) ----------
 * In the Sheet, a tab "CẢNH BÁO" with one formula: =IMPORTDATA("<report url>")
 * Google Sheets refreshes it by itself (about every hour). The address carries a read-only key:
 * it can only read this list, it cannot change anything on the site.
 */
function dcn_report_token() {
	$t = (string) get_option( 'dcn_report_token' );
	if ( strlen( $t ) < 24 ) {
		$t = wp_generate_password( 32, false, false );
		update_option( 'dcn_report_token', $t, false );
	}
	return $t;
}

function dcn_report_url() {
	return add_query_arg( 'dcn_report', dcn_report_token(), home_url( '/' ) );
}

/** Every row for the owner: [ type, store, website, what we found ]. */
function dcn_owner_report_rows() {
	$rows = dcn_store_check_report();
	// Codes hidden after shoppers said they did not work, and offers waiting for review.
	foreach ( get_posts( array( 'post_type' => 'dcn_coupon', 'post_status' => 'pending', 'posts_per_page' => 200 ) ) as $p ) {
		$sid    = (int) get_post_meta( $p->ID, '_dcn_store_id', true );
		$type   = 'votes' === get_post_meta( $p->ID, '_dcn_hidden_reason', true ) ? 'CODE HIDDEN' : ( get_post_meta( $p->ID, '_dcn_auto', true ) ? 'NEW DEAL (being checked)' : 'TO REVIEW' );
		$rows[] = array( $type, get_the_title( $sid ), (string) get_post_meta( $sid, '_dcn_website', true ), html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) . ' - ' . (string) get_post_meta( $p->ID, '_dcn_note', true ) );
	}
	// 2.13.8: deals that went live by themselves today or yesterday (for a look in the Sheet).
	$since = gmdate( 'Y-m-d', strtotime( dcn_today() . ' -1 day' ) );
	foreach ( get_posts( array( 'post_type' => 'dcn_coupon', 'post_status' => 'publish', 'posts_per_page' => 100, 'meta_query' => array( array( 'key' => '_dcn_auto_published', 'value' => $since, 'compare' => '>=' ) ) ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		$sid    = (int) get_post_meta( $p->ID, '_dcn_store_id', true );
		$rows[] = array( 'NEW DEAL (published)', get_the_title( $sid ), (string) get_post_meta( $sid, '_dcn_website', true ), html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) . ' - ' . (string) get_post_meta( $p->ID, '_dcn_note', true ) );
	}
	// 2.13.7: stores whose logo could not be found by itself.
	if ( function_exists( 'dcn_missing_logo_report_rows' ) ) {
		$rows = array_merge( $rows, dcn_missing_logo_report_rows() );
	}
	// 2.14.6: store pages hidden because they left the Sheet, and Sheet rows with a duplicate name.
	if ( function_exists( 'dcn_sheet_owner_report_rows' ) ) {
		$rows = array_merge( $rows, dcn_sheet_owner_report_rows(), dcn_sheet_logo_report_rows() );
	}
	// 2.14.2: codes shoppers said did not work (still on the site, waiting for Claude's check).
	if ( function_exists( 'dcn_reported_codes_report_rows' ) ) {
		$rows = array_merge( $rows, dcn_reported_codes_report_rows() );
	}
	// 2.14.1: lines of the MÃ CLAUDE TÌM tab that could not be used.
	if ( function_exists( 'dcn_claude_offers_report_rows' ) ) {
		$rows = array_merge( $rows, dcn_claude_offers_report_rows() );
	}
	// Articles waiting for the owner's "Publish" click (drafts and pending posts).
	foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'draft', 'pending' ), 'posts_per_page' => 50 ) ) as $p ) {
		$link   = function_exists( 'dcn_quick_publish_url' ) ? dcn_quick_publish_url( $p->ID ) : admin_url( 'post.php?post=' . $p->ID . '&action=edit' );
		$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
		// 2.15.5: drafts written by Claude (BÀI VIẾT tab) are checked again by Claude the next morning and then
		// published by themselves - nothing for the owner to do, unless that check has not happened for 2 days.
		if ( get_post_meta( $p->ID, '_dcn_article_key', true ) && strtotime( $p->post_date ) > strtotime( dcn_add_days( dcn_today(), -2 ) . ' 00:00:00' ) ) {
			$rows[] = array( 'ARTICLE IN REVIEW', '', get_preview_post_link( $p ), $title . ' - Claude checks it again tomorrow morning and then it is published by itself. Nothing to do.' );
			continue;
		}
		$rows[] = array( 'ARTICLE TO PUBLISH', '', get_preview_post_link( $p ), $title . ' - read it (link in WEBSITE), then publish with ONE click: ' . $link );
	}
	// Codes whose saving is not known (OFFER cell empty and not found on the store's site).
	foreach ( dcn_get_coupons( array( 'type' => 'code', 'limit' => 300, 'with_adult' => true ) ) as $c ) {
		list( $big ) = dcn_offer_value( $c );
		if ( 'CODE' === $big ) {
			$sid    = (int) get_post_meta( $c->ID, '_dcn_store_id', true );
			$rows[] = array( 'OFFER UNKNOWN', get_the_title( $sid ), (string) get_post_meta( $sid, '_dcn_website', true ), 'Saving of the code is not known - fill the OFFER cell if you know it (optional).' );
		}
	}
	return $rows;
}

add_action( 'template_redirect', 'dcn_owner_report_csv', 1 );
function dcn_owner_report_csv() {
	if ( empty( $_GET['dcn_report'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	if ( ! hash_equals( dcn_report_token(), sanitize_text_field( wp_unslash( $_GET['dcn_report'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		status_header( 403 );
		exit;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // page caches (LiteSpeed) must not keep this
	}
	do_action( 'litespeed_control_set_nocache', 'dcenova private file' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	// 2.15.7: &dcn_list=web (deals the site found by itself, tab MÃ WEB TÌM) or &dcn_list=all (every live offer,
	// tab TẤT CẢ ƯU ĐÃI). Same read-only key; affiliate links are never in the file.
	$list = isset( $_GET['dcn_list'] ) ? sanitize_key( wp_unslash( $_GET['dcn_list'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( in_array( $list, array( 'web', 'all' ), true ) ) {
		foreach ( dcn_offer_list_rows( $list ) as $r ) {
			fputcsv( $out, array_map( fn( $v ) => html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ), $r ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
	fputcsv( $out, array( 'CHECKED', 'TYPE', 'STORE', 'WEBSITE', 'WHAT WE FOUND' ) );
	$rows = dcn_owner_report_rows();
	if ( ! $rows ) {
		fputcsv( $out, array( dcn_today(), 'ALL OK', '', '', 'Nothing needs a look today.' ) );
	}
	foreach ( $rows as $r ) {
		// 2.14.7: plain text in the Sheet ("Physician's Choice", not "Physician&#8217;s Choice").
		$r = array_map( fn( $v ) => html_entity_decode( (string) $v, ENT_QUOTES, 'UTF-8' ), $r );
		fputcsv( $out, array_merge( array( dcn_today() ), $r ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

/**
 * 2.15.7: live offers for the Sheet tabs MÃ WEB TÌM ($list = 'web') and TẤT CẢ ƯU ĐÃI ($list = 'all').
 * First row = column names. NGUỒN: CHỦ WEB (Sheet code), CLAUDE TÌM (tab MÃ CLAUDE TÌM), WEB TÌM (found by the site).
 */
function dcn_offer_list_rows( $list ) {
	$types = array( 'code' => 'mã', 'deal' => 'deal', 'free_shipping' => 'freeship', 'signup' => 'đăng ký', 'free_trial' => 'dùng thử', 'store_link' => 'link hãng' );
	$rows  = array( array( 'NGUỒN', 'TÊN DỰ ÁN', 'LOẠI', 'MÃ', 'ƯU ĐÃI', 'KHU VỰC', 'HẾT HẠN', 'NGÀY KIỂM', 'LINK NGUỒN (WEB HÃNG)', 'TRANG TRÊN DCENOVA' ) );
	$body  = array();
	foreach ( dcn_get_coupons( array( 'limit' => 3000, 'with_adult' => true ) ) as $c ) {
		if ( get_post_meta( $c->ID, '_dcn_sheet', true ) ) {
			$src = 'CHỦ WEB';
		} elseif ( get_post_meta( $c->ID, '_dcn_claude', true ) ) {
			$src = 'CLAUDE TÌM';
		} elseif ( get_post_meta( $c->ID, '_dcn_auto', true ) ) {
			$src = 'WEB TÌM';
		} else {
			$src = 'THÊM TAY';
		}
		if ( 'web' === $list && 'WEB TÌM' !== $src ) {
			continue;
		}
		$sid = (int) get_post_meta( $c->ID, '_dcn_store_id', true );
		if ( ! $sid || 'publish' !== get_post_status( $sid ) ) {
			continue;
		}
		$type   = dcn_coupon_type( $c->ID );
		$body[] = array(
			$src,
			get_the_title( $sid ),
			$types[ $type ] ?? $type,
			'code' === $type ? (string) get_post_meta( $c->ID, '_dcn_code', true ) : '',
			get_the_title( $c ),
			(string) get_post_meta( $c->ID, '_dcn_region', true ),
			(string) get_post_meta( $c->ID, '_dcn_expiry', true ),
			(string) ( get_post_meta( $c->ID, '_dcn_verified', true ) ?: get_post_meta( $c->ID, '_dcn_auto_seen', true ) ),
			(string) ( get_post_meta( $c->ID, '_dcn_source', true ) ?: get_post_meta( $c->ID, '_dcn_source_url', true ) ),
			get_permalink( $sid ),
		);
	}
	usort(
		$body,
		function ( $a, $b ) {
			return strcasecmp( $a[1], $b[1] ) ?: strcmp( $a[0], $b[0] );
		}
	);
	return array_merge( $rows, $body );
}
