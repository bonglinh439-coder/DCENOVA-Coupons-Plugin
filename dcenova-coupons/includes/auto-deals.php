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
	$n = 0;
	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, '_dcn_deals_checked', true ) === dcn_today() || ! dcn_clean_url( get_post_meta( $id, '_dcn_website', true ) ) ) {
			continue;
		}
		dcn_find_store_deals( $id );
		if ( ++$n >= (int) apply_filters( 'dcn_deal_checks_per_hour', 4 ) ) {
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

	foreach ( array( 'sale', 'shipping', 'gift', 'signup' ) as $kind ) {
		$existing = dcn_auto_deal( $store_id, $kind );
		if ( isset( $found[ $kind ] ) ) {
			dcn_save_auto_deal( $store_id, $kind, $found[ $kind ], $existing );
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
