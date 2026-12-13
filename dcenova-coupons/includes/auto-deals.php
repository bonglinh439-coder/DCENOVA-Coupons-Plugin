<?php
/**
 * 2.13: deals found by themselves on each store's own website (never an affiliate link), every day:
 *   - sale      : products on sale in the store's public product list (Shopify products.json),
 *   - shipping  : "Free shipping on orders over $50" written on the store's homepage,
 *   - gift      : "Free gift with orders over $X" written on the homepage,
 *   - signup    : "X% off your first order when you sign up" written on the homepage.
 * New deals are saved as Pending (not shown) with the source and the sentence found, for review.
 * A published auto deal that can no longer be found two days in a row is taken offline (Draft) with a note.
 * Review: Stores > Deals to review, or the private review feed (see dcn_review_feed_url()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'dcn_hourly_batch', 'dcn_auto_deals_batch', 30 );
function dcn_auto_deals_batch() {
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
	$n     = 0;
	$start = microtime( true );
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_deals_checked', true ) === dcn_today() || ! dcn_clean_url( get_post_meta( $id, '_dcn_website', true ) ) ) {
			continue;
		}
		dcn_find_store_deals( $id );
		// 2.15.1: every store is looked at every day (10 an hour, at most ~45 seconds a run), so short sales are not missed.
		if ( ++$n >= (int) apply_filters( 'dcn_deal_checks_per_hour', 10 ) || microtime( true ) - $start > 45 ) {
			break;
		}
	}
}

/**
 * Look at one store and create / refresh / retire its automatic deals.
 *
 * @return array<string, array> What was found, by kind.
 */
function dcn_find_store_deals( $store_id ) {
	update_post_meta( $store_id, '_dcn_deals_checked', dcn_today() );
	$website = dcn_clean_url( get_post_meta( $store_id, '_dcn_website', true ) );
	$home    = function_exists( 'dcn_store_get' ) ? dcn_store_get( $website ) : array( 'code' => 0, 'html' => '', 'url' => $website );
	if ( 200 !== (int) $home['code'] ) {
		return array(); // site not readable today: change nothing (deals are only retired after two clean reads)
	}
	$base  = untrailingslashit( preg_replace( '#^(https?://[^/]+).*$#', '$1', $home['url'] ) );
	$text  = dcn_page_text( $home['html'] );
	$found = array();

	$sale = dcn_find_sale( $base );
	if ( $sale ) {
		$found['sale'] = $sale;
	}
	foreach ( dcn_find_text_offers( $text ) as $kind => $offer ) {
		$offer['source'] = $home['url'];
		$found[ $kind ]  = $offer;
	}
	// 2.15.1: sales written in the store's announcement bar ("Cyber Monday: Buy One, Get Second 20% OFF").
	foreach ( dcn_find_banner_offers( $home['html'], $store_id ) as $kind => $offer ) {
		if ( isset( $found[ $kind ] ) ) {
			continue; // the homepage check already found this kind (sign-up)
		}
		$offer['source'] = $home['url'];
		$found[ $kind ]  = $offer;
	}

	// 2.15.4: free shipping / sign-up offers already on the page from Claude (MÃ CLAUDE TÌM) or the Sheet are not
	// shown a second time by this check ("Free Shipping On All Orders" + "Free Shipping on All Orders").
	$covered = dcn_store_offer_types_covered( $store_id );
	foreach ( array( 'shipping' => 'free_shipping', 'signup' => 'signup' ) as $kind => $type ) {
		if ( isset( $covered[ $type ] ) ) {
			unset( $found[ $kind ] );
			$dupe = dcn_auto_deal( $store_id, $kind );
			if ( $dupe && 'publish' === $dupe->post_status ) {
				wp_update_post( array( 'ID' => $dupe->ID, 'post_status' => 'draft' ) );
				update_post_meta( $dupe->ID, '_dcn_note', 'Taken offline on ' . dcn_today() . ': the same kind of offer is already on the store page from MÃ CLAUDE TÌM or the Sheet.' );
				dcn_bump_cache_version();
			}
		}
	}

	// 2.15.8: a banner / sale deal with the same top figure as a deal Claude or the Sheet already shows
	// ("Up To 32% Off + Free Shipping Above $40" next to "Christmas Sale: Up To 32% Off") is not shown twice.
	$pcts = dcn_store_deal_figures( $store_id );
	foreach ( array( 'sale', 'promo', 'promo2' ) as $kind ) {
		if ( ! isset( $found[ $kind ] ) || empty( $found[ $kind ]['title'] ) || ! empty( $found[ $kind ]['code'] ) ) {
			continue;
		}
		$fig = dcn_offer_top_figure( $found[ $kind ]['title'] );
		if ( '' !== $fig && isset( $pcts[ $fig ] ) ) {
			unset( $found[ $kind ] );
			$dupe = dcn_auto_deal( $store_id, $kind );
			if ( $dupe && 'publish' === $dupe->post_status ) {
				wp_update_post( array( 'ID' => $dupe->ID, 'post_status' => 'draft' ) );
				update_post_meta( $dupe->ID, '_dcn_note', 'Taken offline on ' . dcn_today() . ': the same saving (' . $fig . ') is already on the store page from MÃ CLAUDE TÌM or the Sheet.' );
				dcn_bump_cache_version();
			}
			$covered[ 'fig_' . $kind ] = true;
		}
	}
	// 2.15.8: old offers from the first CSV import (October) that repeat a free-shipping / sign-up offer Claude
	// keeps up to date are taken offline ("Free Worldwide Shipping on Orders Over $20" + "Free Shipping Over $20").
	dcn_hide_old_import_dupes( $store_id, $covered );

	foreach ( array( 'sale', 'shipping', 'gift', 'signup', 'promo', 'promo2' ) as $kind ) {
		$existing = dcn_auto_deal( $store_id, $kind );
		if ( ! isset( $found[ $kind ] ) && $existing && 'draft' === $existing->post_status && isset( $covered[ 'fig_' . $kind ] ) ) {
			continue; // taken offline above as a duplicate
		}
		if ( ! isset( $found[ $kind ] ) && $existing && 'draft' === $existing->post_status && in_array( $kind, array( 'shipping', 'signup' ), true ) && isset( $covered[ 'shipping' === $kind ? 'free_shipping' : 'signup' ] ) ) {
			continue; // taken offline above as a duplicate
		}
		if ( isset( $found[ $kind ] ) ) {
			$id = dcn_save_auto_deal( $store_id, $kind, $found[ $kind ], $existing );
			if ( $id && ! empty( $found[ $kind ]['code'] ) ) {
				update_post_meta( $id, '_dcn_code', $found[ $kind ]['code'] );
				update_post_meta( $id, '_dcn_type', 'code' );
			}
		} elseif ( $existing ) {
			dcn_retire_auto_deal( $existing );
		}
	}
	return $found;
}

/** Biggest sale in the store's product list. Needs at least 3 items on sale. @return array|null */
function dcn_find_sale( $base ) {
	$r    = dcn_store_get( $base . '/products.json?limit=250', 12 );
	$data = 200 === (int) $r['code'] ? json_decode( $r['html'], true ) : null;
	if ( empty( $data['products'] ) || ! is_array( $data['products'] ) ) {
		return null;
	}
	$pcts = array();
	foreach ( $data['products'] as $p ) {
		foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
			$price = (float) ( $v['price'] ?? 0 );
			$was   = (float) ( $v['compare_at_price'] ?? 0 );
			$avail = ! isset( $v['available'] ) || $v['available'];
			if ( $avail && $price > 0 && $was > $price ) {
				$pcts[] = (int) floor( ( $was - $price ) / $was * 100 );
				break; // one figure per product
			}
		}
	}
	$pcts = array_values( array_filter( $pcts, function ( $x ) { return $x >= 5; } ) ); // phpcs:ignore
	if ( count( $pcts ) < 3 ) {
		return null;
	}
	rsort( $pcts );
	// "Up to" uses the 2nd biggest when the biggest stands alone far above the rest (one odd price is not the sale).
	$top = ( isset( $pcts[1] ) && $pcts[0] > $pcts[1] + 25 ) ? $pcts[1] : $pcts[0];
	// 2.13.8: over 60% is often an inflated "was" price. Use the cut that at least 3 items reach;
	// still over 60% -> say only that items are marked down (no percent), so the title is always safe to publish.
	if ( $top > 60 ) {
		$top = $pcts[2];
	}
	$title = $top > 60
		? 'Sale: ' . count( $pcts ) . ' Items Marked Down'
		: 'Sale: Up to ' . $top . '% Off ' . count( $pcts ) . ' Items';
	return array(
		'title'    => $title,
		'type'     => 'deal',
		'value'    => $top > 60 ? 0 : $top,
		'items'    => count( $pcts ),
		'sentence' => count( $pcts ) . ' products are marked down in the store\'s own product list (biggest cut ' . $pcts[0] . '%).',
		'source'   => $base . '/products.json',
		'check'    => false, // 2.13.8: the title above is already safe
	);
}

/** Free shipping, free gift and sign-up offers written on the homepage. @return array<string, array> */
function dcn_find_text_offers( $text ) {
	$out       = array();
	$sentences = preg_split( '/(?<=[.!?])\s+|\s*[|•·]\s*|\s{2,}/u', (string) $text );
	foreach ( $sentences as $s ) {
		if ( strlen( $s ) > 200 ) {
			continue;
		}
		$region = preg_match( '/\b(US|U\.S\.|USA|United States|domestic|contiguous)\b/', $s ) ? 'US' : ( preg_match( '/\b(worldwide|international|global)\b/i', $s ) ? 'Worldwide' : '' );
		if ( ! isset( $out['shipping'] ) && preg_match( '/free\s+(?:standard\s+|express\s+|worldwide\s+|us\s+|u\.s\.\s+|domestic\s+)?(?:shipping|delivery)\b[^.]{0,40}?\b(?:on\s+|for\s+)?(?:all\s+)?(?:(?:us|u\.s\.|domestic|worldwide)\s+)?orders?\s+(?:over|above|of|\$?\d+\+?)\s*([$£€])\s?(\d{1,4})/i', $s, $m ) ) {
			$out['shipping'] = array( 'title' => 'Free Shipping on Orders Over ' . $m[1] . $m[2], 'type' => 'free_shipping', 'region' => $region, 'sentence' => trim( $s ) );
		} elseif ( ! isset( $out['shipping'] ) && preg_match( '/free\s+(?:standard\s+|worldwide\s+)?(?:shipping|delivery)\s+on\s+(?:all|every)\s+orders?\b/i', $s ) ) {
			$out['shipping'] = array( 'title' => 'Free Shipping on All Orders', 'type' => 'free_shipping', 'region' => $region, 'sentence' => trim( $s ) );
		}
		if ( ! isset( $out['gift'] ) && preg_match( '/free\s+gift\s+(?:with|on)\s+(?:(?:any|every|all)\s+)?(?:purchase|orders?)(?:\s+(?:over|above)\s*([$£€])\s?(\d{1,4}))?/i', $s, $m ) ) {
			$out['gift'] = array( 'title' => 'Free Gift with ' . ( ! empty( $m[2] ) ? 'Orders Over ' . $m[1] . $m[2] : 'Your Order' ), 'type' => 'deal', 'region' => $region, 'sentence' => trim( $s ) );
		}
		if ( ! isset( $out['signup'] ) && preg_match( '/(\d{1,2})\s?%\s*off\b[^.]{0,40}\bfirst\s+(?:order|purchase)\b/i', $s, $m ) && preg_match( '/sign\s?up|subscribe|join|newsletter|email/i', $s ) ) {
			$out['signup'] = array( 'title' => $m[1] . '% Off Your First Order When You Sign Up', 'type' => 'signup', 'region' => $region, 'sentence' => trim( $s ) );
		}
	}
	return $out;
}

/** The store's automatic deal of one kind (any status except trash), or null. */
function dcn_auto_deal( $store_id, $kind ) {
	$found = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => array( 'publish', 'pending', 'draft' ),
			'posts_per_page' => 1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $store_id ),
				array( 'key' => '_dcn_auto', 'value' => $kind ),
			),
		)
	);
	return $found ? $found[0] : null;
}

/** Create a new Pending deal, or refresh the existing one. A changed offer goes back to Pending for review. */
function dcn_save_auto_deal( $store_id, $kind, $offer, $existing ) {
	$note = 'Found by itself on ' . dcn_today() . ' at ' . $offer['source'] . ': "' . wp_html_excerpt( $offer['sentence'], 180, '...' ) . '"'
		. ( ! empty( $offer['check'] ) ? ' - over 60% off: compare a few product pages before publishing.' : '' );
	if ( $existing ) {
		update_post_meta( $existing->ID, '_dcn_auto_seen', dcn_today() );
		delete_post_meta( $existing->ID, '_dcn_auto_missing' );
		if ( html_entity_decode( $existing->post_title, ENT_QUOTES, 'UTF-8' ) === $offer['title'] ) {
			if ( 'publish' === $existing->post_status ) {
				update_post_meta( $existing->ID, '_dcn_verified', dcn_today() ); // still on the store's own site today
				update_post_meta( $existing->ID, '_dcn_verify_src', 'store_site' ); // 2.14.0: "Seen on store site <date>"
			} elseif ( 'pending' === $existing->post_status && dcn_auto_publish_on() ) {
				dcn_auto_publish_deal( $existing->ID );
			}
			return $existing->ID;
		}
		// The offer changed (e.g. "over $50" became "over $35"): new text, back to review.
		wp_update_post(
			array(
				'ID'          => $existing->ID,
				'post_title'  => $offer['title'],
				'post_status' => 'pending',
			)
		);
		update_post_meta( $existing->ID, '_dcn_note', 'Changed. ' . $note );
		update_post_meta( $existing->ID, '_dcn_source_url', esc_url_raw( $offer['source'] ) );
		if ( isset( $offer['region'] ) ) {
			update_post_meta( $existing->ID, '_dcn_region', $offer['region'] );
		}
		if ( dcn_auto_publish_on() ) {
			dcn_auto_publish_deal( $existing->ID );
		}
		dcn_bump_cache_version();
		return $existing->ID;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'dcn_coupon',
			'post_status'  => 'pending',
			'post_title'   => $offer['title'],
			'post_content' => '',
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_dcn_store_id', (int) $store_id );
	update_post_meta( $id, '_dcn_type', $offer['type'] );
	update_post_meta( $id, '_dcn_auto', $kind );
	update_post_meta( $id, '_dcn_auto_seen', dcn_today() );
	update_post_meta( $id, '_dcn_source_url', esc_url_raw( $offer['source'] ) );
	update_post_meta( $id, '_dcn_note', $note );
	if ( ! empty( $offer['region'] ) ) {
		update_post_meta( $id, '_dcn_region', $offer['region'] );
	}
	if ( 'sale' === $kind ) {
		update_post_meta( $id, '_dcn_terms', 'Prices and items on sale are set by the store and change often.' );
	}
	if ( dcn_auto_publish_on() ) {
		dcn_auto_publish_deal( $id );
	}
	return $id;
}

/* ---------- 2.13.8: deals found on the store's own website go live by themselves ----------
 * Safe because: the text is taken from the store's own site; sale titles never claim over 60% (see dcn_find_sale);
 * a deal no longer on the store's site goes offline after 2 days (dcn_retire_auto_deal).
 * Turn off with: add_filter( 'dcn_auto_publish_deals', '__return_false' );
 */
function dcn_auto_publish_on() {
	return (bool) apply_filters( 'dcn_auto_publish_deals', true );
}

function dcn_auto_publish_deal( $id ) {
	$title = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
	if ( preg_match( '/Up to (\d+)% Off/i', $title, $m ) && (int) $m[1] > 60 ) {
		return false; // old title from before 2.13.8: wait until the next check writes a safe one
	}
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	update_post_meta( $id, '_dcn_verified', dcn_today() );
	update_post_meta( $id, '_dcn_verify_src', 'store_site' ); // 2.14.0: "Seen on store site <date>"
	update_post_meta( $id, '_dcn_auto_published', dcn_today() );
	delete_post_meta( $id, '_dcn_auto_missing' );
	dcn_bump_cache_version();
	return true;
}

/* Once after updating to 2.13.8: publish the automatic deals already waiting (safe titles only). */
add_action( 'dcn_hourly_batch', 'dcn_auto_publish_backlog', 5 );
function dcn_auto_publish_backlog() {
	if ( '2.13.8' === get_option( 'dcn_autopub_backlog' ) || ! dcn_auto_publish_on() ) {
		return;
	}
	update_option( 'dcn_autopub_backlog', '2.13.8', false );
	$waiting = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'pending',
			'posts_per_page' => 200,
			'meta_query'     => array( array( 'key' => '_dcn_auto', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $waiting as $p ) {
		if ( 'votes' === get_post_meta( $p->ID, '_dcn_hidden_reason', true ) ) {
			continue;
		}
		if ( 'sale' === get_post_meta( $p->ID, '_dcn_auto', true ) && preg_match( '/Up to (\d+)% Off/i', $p->post_title, $m ) && (int) $m[1] > 60 ) {
			// Fix the title now from the store's product list; publish only if it comes out safe.
			$sid  = (int) get_post_meta( $p->ID, '_dcn_store_id', true );
			$src  = (string) get_post_meta( $p->ID, '_dcn_source_url', true );
			$base = preg_replace( '#/products\.json.*$#', '', $src );
			$sale = $base ? dcn_find_sale( $base ) : null;
			if ( $sale && $sid ) {
				dcn_save_auto_deal( $sid, 'sale', $sale, get_post( $p->ID ) );
			}
			continue;
		}
		dcn_auto_publish_deal( $p->ID );
	}
}

/** Not found today: a published deal goes offline after two days in a row; a pending one is dropped. */
function dcn_retire_auto_deal( $post ) {
	if ( 'pending' === $post->post_status || 'draft' === $post->post_status ) {
		if ( 'pending' === $post->post_status ) {
			wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ) );
			update_post_meta( $post->ID, '_dcn_note', 'No longer on the store\'s website (' . dcn_today() . ') - not published.' );
		}
		return;
	}
	$missing = (string) get_post_meta( $post->ID, '_dcn_auto_missing', true );
	if ( '' === $missing ) {
		update_post_meta( $post->ID, '_dcn_auto_missing', dcn_today() );
		return;
	}
	if ( $missing < dcn_today() ) {
		wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ) );
		update_post_meta( $post->ID, '_dcn_note', 'Taken offline on ' . dcn_today() . ': not found on the store\'s website since ' . $missing . '.' );
		dcn_bump_cache_version();
	}
}

/* Publishing an automatic deal = it was reviewed today: it gets the "Verified" date. */
add_action( 'transition_post_status', 'dcn_auto_deal_published', 10, 3 );
function dcn_auto_deal_published( $new, $old, $post ) {
	if ( 'publish' === $new && 'publish' !== $old && 'dcn_coupon' === $post->post_type && get_post_meta( $post->ID, '_dcn_auto', true ) ) {
		update_post_meta( $post->ID, '_dcn_verified', dcn_today() );
		update_post_meta( $post->ID, '_dcn_verify_src', 'store_site' ); // 2.14.0: "Seen on store site <date>"
		delete_post_meta( $post->ID, '_dcn_auto_missing' );
	}
}

/* ---------- Review: admin list + private feed ---------- */

add_action( 'admin_menu', 'dcn_review_menu' );
function dcn_review_menu() {
	$count = count( dcn_review_items() );
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Deals to review', 'Deals to review' . ( $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '' ), 'edit_posts', 'dcn-review', 'dcn_review_page' );
}

/** Pending offers waiting for a look (automatic deals and shopper-hidden codes). */
function dcn_review_items() {
	return get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'pending',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
}

function dcn_review_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$items = dcn_review_items();
	echo '<div class="wrap"><h1>Deals to review</h1><p>Found by themselves on the stores\' own websites, or hidden after shoppers said a code did not work. Nothing here is shown on the site until it is published.</p>';
	if ( ! $items ) {
		echo '<p><strong>Nothing to review.</strong></p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Store</th><th>Offer</th><th>What we found</th><th></th></tr></thead><tbody>';
	foreach ( $items as $p ) {
		$sid = (int) get_post_meta( $p->ID, '_dcn_store_id', true );
		echo '<tr><td>' . esc_html( get_the_title( $sid ) ) . '</td><td><strong>' . esc_html( get_the_title( $p ) ) . '</strong></td><td>' . esc_html( (string) get_post_meta( $p->ID, '_dcn_note', true ) ) . '</td><td><a class="button" href="' . esc_url( get_edit_post_link( $p->ID ) ) . '">Open</a></td></tr>';
	}
	echo '</tbody></table></div>';
}

/** Secret token of the review feed (made once). */
function dcn_review_token() {
	$t = (string) get_option( 'dcn_review_token' );
	if ( strlen( $t ) < 32 ) {
		$t = wp_generate_password( 40, false, false );
		update_option( 'dcn_review_token', $t, false );
	}
	return $t;
}

/** Private feed address for the reviewer (Claude): pending deals + store checks, with one-click approve / reject links. */
function dcn_review_feed_url() {
	return add_query_arg( 'token', dcn_review_token(), rest_url( 'dcenova/v1/review' ) );
}

add_action( 'rest_api_init', 'dcn_review_routes' );
function dcn_review_routes() {
	register_rest_route(
		'dcenova/v1',
		'/review',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dcn_review_token_ok',
			'callback'            => 'dcn_review_feed',
		)
	);
	register_rest_route(
		'dcenova/v1',
		'/review/(?P<id>\d+)/(?P<action>approve|reject)',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dcn_review_token_ok',
			'callback'            => 'dcn_review_action',
		)
	);
}

function dcn_review_token_ok( WP_REST_Request $request ) {
	return hash_equals( dcn_review_token(), (string) $request['token'] );
}

function dcn_review_feed() {
	do_action( 'litespeed_control_set_nocache', 'dcenova review feed' );
	$items = array();
	foreach ( dcn_review_items() as $p ) {
		$sid     = (int) get_post_meta( $p->ID, '_dcn_store_id', true );
		$items[] = array(
			'id'      => $p->ID,
			'store'   => get_the_title( $sid ),
			'website' => (string) get_post_meta( $sid, '_dcn_website', true ),
			'offer'   => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'type'    => dcn_coupon_type( $p->ID ),
			'region'  => (string) get_post_meta( $p->ID, '_dcn_region', true ),
			'source'  => (string) get_post_meta( $p->ID, '_dcn_source_url', true ),
			'note'    => (string) get_post_meta( $p->ID, '_dcn_note', true ),
			'approve' => add_query_arg( 'token', dcn_review_token(), rest_url( 'dcenova/v1/review/' . $p->ID . '/approve' ) ),
			'reject'  => add_query_arg( 'token', dcn_review_token(), rest_url( 'dcenova/v1/review/' . $p->ID . '/reject' ) ),
		);
	}
	$response = rest_ensure_response(
		array(
			'date'         => dcn_today(),
			'to_review'    => $items,
			'store_checks' => function_exists( 'dcn_store_check_report' ) ? dcn_store_check_report() : array(),
		)
	);
	$response->header( 'X-Robots-Tag', 'noindex' );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

function dcn_review_action( WP_REST_Request $request ) {
	do_action( 'litespeed_control_set_nocache', 'dcenova review action' );
	$id = (int) $request['id'];
	if ( 'dcn_coupon' !== get_post_type( $id ) || 'pending' !== get_post_status( $id ) ) {
		return new WP_Error( 'dcn_not_pending', 'Not waiting for review.', array( 'status' => 404 ) );
	}
	$approve = 'approve' === $request['action'];
	wp_update_post(
		array(
			'ID'          => $id,
			'post_status' => $approve ? 'publish' : 'draft',
		)
	);
	update_post_meta( $id, '_dcn_note', ( $approve ? 'Approved' : 'Rejected' ) . ' on ' . dcn_today() . ' by the reviewer. ' . (string) get_post_meta( $id, '_dcn_note', true ) );
	if ( $approve ) {
		update_post_meta( $id, '_dcn_verified', dcn_today() );
		update_post_meta( $id, '_dcn_verify_src', 'store_site' ); // 2.14.0: "Seen on store site <date>"
	}
	dcn_bump_cache_version();
	return array(
		'ok'     => true,
		'id'     => $id,
		'status' => $approve ? 'published' : 'rejected',
	);
}

/* ---------- 2.15.1: sales in the store's announcement bar ---------- */

/** Text of the announcement bar(s) at the top of a store's homepage (Shopify and most themes), one piece per message. */
function dcn_banner_texts( $html ) {
	if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
		return array();
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8">' . preg_replace( '#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', (string) $html ) );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$xp    = new DOMXPath( $doc );
	$lower = "translate(concat(' ',@class,' ',@id,' '),'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
	$cond  = "contains($lower,'announcement') or contains($lower,'promo-bar') or contains($lower,'promobar') or contains($lower,'promo_bar') or contains($lower,'top-bar') or contains($lower,'topbar') or contains($lower,'ticker') or contains($lower,'marquee') or contains($lower,'notification-bar') or contains($lower,'header__message') or contains($lower,'site-banner') or contains($lower,'header-banner') or contains($lower,'promo-banner')";
	$out   = array();
	foreach ( $xp->query( "//announcement-bar | //*[$cond]" ) as $node ) {
		// Only the innermost matching boxes: a wrapper would run two messages together.
		if ( $xp->query( ".//announcement-bar | .//*[$cond]", $node )->length > 0 ) {
			continue;
		}
		$bits = array();
		foreach ( $xp->query( './/text()', $node ) as $t ) {
			$bits[] = $t->nodeValue; // each text box on its own line ("<span>A</span><span>B</span>" is two messages)
		}
		$raw = html_entity_decode( implode( "\n", $bits ), ENT_QUOTES, 'UTF-8' );
		if ( '' === trim( $raw ) || strlen( $raw ) > 2000 ) {
			continue;
		}
		foreach ( preg_split( '/\s*[|•·]\s*|(?<=[.!?])\s+|\s*\n\s*|\s{2,}/u', $raw ) as $piece ) {
			$piece = trim( preg_replace( '/\s+/u', ' ', $piece ), " \t\n\r\0\x0B-–—:" );
			if ( strlen( $piece ) >= 8 && strlen( $piece ) <= 160 ) {
				$out[ strtolower( $piece ) ] = $piece;
			}
		}
	}
	return array_values( $out );
}

/**
 * Sales in the announcement bar: buy-X-get-Y, % or $ off, BOGO, with a code when one is written.
 * Free shipping, free gift and first-order sign-up offers are left to dcn_find_text_offers. Over 60% is skipped.
 * An offer that already exists on the store page (same words, e.g. added from MÃ CLAUDE TÌM) is not added twice.
 *
 * @return array<string, array> kind ('promo', 'promo2') => offer.
 */
function dcn_find_banner_offers( $html, $store_id = 0 ) {
	$offers = array();
	$have   = array();
	if ( $store_id ) {
		$posts = get_posts(
			array(
				'post_type'      => 'dcn_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 60,
				'fields'         => 'ids',
				'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (int) $store_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $posts as $pid ) {
			$kind = (string) get_post_meta( $pid, '_dcn_auto', true );
			if ( 'promo' === $kind || 'promo2' === $kind ) {
				continue;
			}
			$k = strtolower( preg_replace( '/[^a-z0-9]/i', '', html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( strlen( $k ) >= 8 ) {
				$have[] = $k;
			}
		}
	}
	foreach ( dcn_banner_texts( $html ) as $s ) {
		if ( isset( $offers['promo'], $offers['promo2'] ) ) {
			break;
		}
		$promo = preg_match( '/\bbuy\s+(?:one|1|two|2|three|3|any)\b.{0,40}?\bget\b.{0,40}?(?:free|\d{1,2}\s?%\s*off|half\s+off|50%)/i', $s )
			|| preg_match( '/\bbogo\b/i', $s )
			|| preg_match( '/(?<![\d.])\d{1,2}\s?%\s*off\b/i', $s )
			|| preg_match( '/[$£€]\s?\d{1,4}\s*off\b/i', $s );
		if ( ! $promo ) {
			continue;
		}
		// 2.15.2: first-order / new-customer / newsletter offers are one "sign-up" offer, not banner sales.
		if ( preg_match( '/\bfirst\s+(?:order|purchase)\b|\bnew\s+(?:users?|customers?|members?)\b|sign(?:ing)?\s?up|subscri|newsletter|\bjoin\b/i', $s ) ) {
			if ( ! isset( $offers['signup'] ) && preg_match( '/(?<![\d.])(\d{1,2})\s?%\s*off/i', $s, $sm ) ) {
				$first             = preg_match( '/\bfirst\s+(?:order|purchase)\b/i', $s );
				$offers['signup'] = array(
					'title'    => $sm[1] . '% Off ' . ( $first ? 'Your First Order' : 'for New Customers' ) . ( preg_match( '/sign(?:ing)?\s?up|subscri|newsletter|\bjoin\b/i', $s ) ? ' When You Sign Up' : '' ),
					'type'     => 'signup',
					'code'     => '',
					'region'   => '',
					'sentence' => $s,
					'check'    => false,
				);
			}
			continue;
		}
		if ( preg_match_all( '/(?<![\d.])(\d{1,3})\s?%/', $s, $p ) && max( array_map( 'intval', $p[1] ) ) > 60 ) {
			continue; // over 60% is often an inflated price: leave it to Claude
		}
		$code = '';
		if ( preg_match( '/\b(?i:code|coupon|promo\s*code)\s*[:\-]?\s*["“\']?([A-Z0-9][A-Z0-9_-]{2,19})\b/', $s, $m ) && ! in_array( $m[1], array( 'CODE', 'OFF', 'SALE' ), true ) && ( preg_match( '/\d/', $m[1] ) || strtoupper( $s ) !== $s ) ) { // in an all-capitals banner only a code with a digit is surely a code
			$code = $m[1];
		}
		$title = dcn_banner_title( $s );
		if ( $code ) {
			$title = preg_replace( '/\b' . preg_quote( $code, '/' ) . '\b/i', $code, $title );
		}
		$key   = strtolower( preg_replace( '/[^a-z0-9]/i', '', $title ) );
		$dupe  = false;
		foreach ( $have as $h ) {
			if ( str_contains( $key, $h ) || str_contains( $h, $key ) ) {
				$dupe = true;
				break;
			}
		}
		if ( $dupe ) {
			continue;
		}
		$kind            = isset( $offers['promo'] ) ? 'promo2' : 'promo';
		$offers[ $kind ] = array(
			'title'    => $title,
			'type'     => $code ? 'code' : 'deal',
			'code'     => $code,
			'region'   => '',
			'sentence' => $s,
			'check'    => false,
		);
		$have[] = $key;
	}
	return $offers;
}

/** A tidy title from a banner sentence: "CYBER MONDAY SALE BUY ONE, GET SECOND 20% OFF" -> "Cyber Monday Sale Buy One, Get Second 20% Off". */
function dcn_banner_title( $s ) {
	$s = preg_replace( '/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', (string) $s ); // no emoji in titles
	$s = preg_replace( '/[\x{2190}-\x{21FF}\x{2794}-\x{27BF}»›>]+/u', ' ', (string) $s ); // arrows ("Up to 50% Off →")
	$s = trim( preg_replace( '/\s+/u', ' ', $s ), " .!-–—:" );
	$s = preg_replace( '/^(?:for|enjoy|get|save|shop)\s+(?=(?:up\s+to\s+)?\$?\d)/i', '', $s ); // "for 35% off ..." -> "35% off ..."
	$s = preg_replace( '/,(?=\S)/', ', ', $s );
	if ( strtoupper( $s ) === $s ) {
		$s = ucwords( strtolower( $s ) );
		$s = preg_replace_callback( '/\b(bogo|usa|us|uk|eu)\b/i', fn( $m ) => strtoupper( $m[1] ), $s );
	}
	$s = preg_replace( '/\bOFF\b/', 'Off', $s );
	$s = preg_replace_callback( '/\b([A-Z]{3,})\b/', fn( $m ) => in_array( $m[1], array( 'BOGO', 'USA', 'DCENOVA' ), true ) ? $m[1] : ucfirst( strtolower( $m[1] ) ), $s ); // "2 ITEMS" -> "2 Items"
	$s = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $s, 0, 1 ) ) . mb_substr( $s, 1 ) : ucfirst( $s );
	if ( strlen( $s ) > 90 ) {
		$s = rtrim( substr( $s, 0, strrpos( substr( $s, 0, 90 ), ' ' ) ), ' ,;:' ) . '…';
	}
	return $s;
}

/** 2.15.4: offer types (free_shipping, signup, ...) a store already shows from Claude or the Sheet: [ type => true ]. */
function dcn_store_offer_types_covered( $store_id ) {
	$out = array();
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (int) $store_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_auto', true ) || ( ! get_post_meta( $id, '_dcn_claude', true ) && ! get_post_meta( $id, '_dcn_sheet', true ) ) ) {
			continue;
		}
		$exp = (string) get_post_meta( $id, '_dcn_expiry', true );
		if ( '' !== $exp && $exp < dcn_today() ) {
			continue; // expired offers do not count
		}
		$out[ (string) get_post_meta( $id, '_dcn_type', true ) ] = true;
	}
	return $out;
}


/** 2.15.8: the biggest figure in an offer title ("Up To 32% Off" -> "32%", "Save $120" -> "$120"), '' if none. */
function dcn_offer_top_figure( $title ) {
	$t = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );
	if ( preg_match_all( '/(\d+(?:\.\d+)?)\s*%/', $t, $m ) ) {
		return max( array_map( 'floatval', $m[1] ) ) . '%';
	}
	if ( preg_match_all( '/(?:a\$|c\$|\$|£|€)\s*([\d,]+(?:\.\d+)?)\s*off/iu', $t, $m ) ) {
		return '$' . max( array_map( function ( $x ) { return (float) str_replace( ',', '', $x ); }, $m[1] ) ); // phpcs:ignore
	}
	return '';
}

/** 2.15.8: figures of the live deals Claude (MÃ CLAUDE TÌM) or the Sheet put on a store: [ "32%" => true ]. */
function dcn_store_deal_figures( $store_id ) {
	$out = array();
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (int) $store_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_auto', true ) || ( ! get_post_meta( $id, '_dcn_claude', true ) && ! get_post_meta( $id, '_dcn_sheet', true ) ) ) {
			continue;
		}
		if ( 'deal' !== (string) get_post_meta( $id, '_dcn_type', true ) ) {
			continue;
		}
		$exp = (string) get_post_meta( $id, '_dcn_expiry', true );
		if ( '' !== $exp && $exp < dcn_today() ) {
			continue;
		}
		$fig = dcn_offer_top_figure( get_the_title( $id ) );
		if ( '' !== $fig ) {
			$out[ $fig ] = true;
		}
	}
	return $out;
}

/** 2.15.8: take offline old imported free-shipping / sign-up offers that Claude's own rows now cover. */
function dcn_hide_old_import_dupes( $store_id, $covered ) {
	$types = array_values( array_intersect( array( 'free_shipping', 'signup' ), array_keys( (array) $covered ) ) );
	if ( ! $types ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (int) $store_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$n = 0;
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_auto', true ) || get_post_meta( $id, '_dcn_claude', true ) || get_post_meta( $id, '_dcn_sheet', true ) ) {
			continue;
		}
		if ( 'import' !== (string) get_post_meta( $id, '_dcn_verify_src', true ) || '' !== trim( (string) get_post_meta( $id, '_dcn_code', true ) ) ) {
			continue; // only old imported offers without a code; never a code or something added by hand in WordPress
		}
		if ( ! in_array( (string) get_post_meta( $id, '_dcn_type', true ), $types, true ) ) {
			continue;
		}
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		update_post_meta( $id, '_dcn_note', 'Taken offline on ' . dcn_today() . ': the same kind of offer is on the store page from MÃ CLAUDE TÌM, kept up to date there.' );
		++$n;
	}
	if ( $n ) {
		dcn_bump_cache_version();
	}
	return $n;
}
