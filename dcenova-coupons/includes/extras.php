<?php
/**
 * 2.2: 404 page, search suggestions, store ratings, shopper coupon submissions, SubID tracking.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Search with no result: suggestions ---------- */

/** Stores whose names look like the search ("venalsa" -> Venalisa). */
function dcn_similar_store_names( $query, $limit = 6 ) {
	$query = strtolower( remove_accents( trim( (string) $query ) ) );
	if ( '' === $query ) {
		return array();
	}
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'no_found_rows'  => true,
		)
	);
	$scored = array();
	foreach ( $stores as $store ) {
		$name = strtolower( remove_accents( $store->post_title ) );
		$flat = preg_replace( '/[^a-z0-9]/', '', $name );
		$q    = preg_replace( '/[^a-z0-9]/', '', $query );
		if ( '' === $q ) {
			continue;
		}
		similar_text( $q, $flat, $pct );
		$dist  = levenshtein( substr( $q, 0, 255 ), substr( $flat, 0, 255 ) );
		$score = $pct - $dist * 2 + ( str_contains( $flat, substr( $q, 0, 3 ) ) ? 15 : 0 );
		if ( $pct >= 45 || str_contains( $flat, $q ) ) {
			$scored[] = array( $score, $store );
		}
	}
	usort(
		$scored,
		function ( $a, $b ) {
			return $b[0] <=> $a[0];
		}
	);
	return array_map(
		function ( $row ) {
			return $row[1];
		},
		array_slice( $scored, 0, $limit )
	);
}

function dcn_search_no_results_html( $query ) {
	$similar = dcn_similar_store_names( $query );
	$mail    = 'mailto:' . dcn_contact_email() . '?subject=' . rawurlencode( 'Please add a store: ' . $query );
	$html    = '<div class="dcn dcn-noresult"><p class="dcn-noresult__msg">' . ( $similar ? 'No store is called <strong>' . esc_html( $query ) . '</strong>.' : 'We do not have <strong>' . esc_html( $query ) . '</strong> yet.' ) . '</p>';
	if ( $similar ) {
		$html .= '<h2 class="dcn-section-title">Did you mean?</h2><div class="dcn-chip-grid">';
		foreach ( $similar as $store ) {
			$html .= dcn_store_chip_html( $store );
		}
		$html .= '</div>';
	}
	$html .= '<p class="dcn-noresult__ask">Want us to add it? <a href="' . esc_url( $mail ) . '">Ask for this store &rarr;</a></p>';
	$html .= '<h2 class="dcn-section-title">Popular stores</h2></div>' . dcn_sc_featured_stores( array( 'limit' => 12 ) );
	$cats  = dcn_sc_categories();
	if ( $cats ) {
		$html .= '<div class="dcn"><h2 class="dcn-section-title">Browse by category</h2></div>' . $cats;
	}
	return $html;
}

/* ---------- 404 page ---------- */

add_filter( '404_template_hierarchy', 'dcn_404_hierarchy' );
function dcn_404_hierarchy( $templates ) {
	array_unshift( $templates, 'dcn-404' );
	return $templates;
}

add_action( 'init', 'dcn_register_404_template', 20 );
function dcn_register_404_template() {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'dcenova-coupons//dcn-404',
		array(
			'title'       => 'Page Not Found (DCENOVA)',
			'description' => 'Shown when a page does not exist.',
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"' . dcn_wide_width() . '"}} -->'
				. '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)">'
				. '<!-- wp:shortcode -->[dcenova_404]<!-- /wp:shortcode --></main><!-- /wp:group -->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
}

/** [dcenova_404] */
add_shortcode( 'dcenova_404', 'dcn_sc_404' );
function dcn_sc_404() {
	return '<div class="dcn dcn-404"><span class="dcn-404__code">404</span>'
		. '<h1 class="dcn-404__title">This page has expired - like an old coupon.</h1>'
		. '<p class="dcn-404__text">The link may be old or mistyped. Search for your store, or pick one below.</p>'
		. '<form class="dcn-hero__search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '"><label class="screen-reader-text" for="dcn-404-s">Search stores</label>'
		. '<input id="dcn-404-s" type="search" name="s" placeholder="Search stores"><input type="hidden" name="post_type" value="dcn_store"><button type="submit" class="dcn-btn">Search</button></form>'
		. '<p class="dcn-404__links"><a href="' . esc_url( home_url( '/' ) ) . '">Homepage</a>'
		. ( get_page_by_path( 'stores' ) ? '<a href="' . esc_url( home_url( '/stores/' ) ) . '">All stores</a>' : '' )
		. ( get_page_by_path( 'coupons' ) ? '<a href="' . esc_url( home_url( '/coupons/' ) ) . '">Coupon codes</a>' : '' )
		. '</p><h2 class="dcn-section-title">Popular stores</h2></div>'
		. dcn_sc_featured_stores( array( 'limit' => 12 ) );
}

/* ---------- Store ratings (moderated, real shoppers only) ---------- */

function dcn_reviews_min() {
	return (int) apply_filters( 'dcn_min_reviews', 3 );
}

/** Approved ratings of a store: [ average, count ]. */
function dcn_store_rating( $store_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT AVG(CAST(m.meta_value AS DECIMAL(3,2))) AS avg_r, COUNT(*) AS n FROM {$wpdb->comments} c
			INNER JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'dcn_rating'
			WHERE c.comment_post_ID = %d AND c.comment_type = 'dcn_review' AND c.comment_approved = '1'",
			$store_id
		)
	);
	return array( $row ? round( (float) $row->avg_r, 1 ) : 0.0, $row ? (int) $row->n : 0 );
}

function dcn_stars_html( $value, $size = 18 ) {
	$html = '<span class="dcn-stars" style="--dcn-star:' . (int) $size . 'px" aria-label="' . esc_attr( sprintf( '%s out of 5 stars', $value ) ) . '">';
	for ( $i = 1; $i <= 5; $i++ ) {
		$fill  = max( 0, min( 1, $value - ( $i - 1 ) ) );
		$html .= '<span class="dcn-star" style="--dcn-fill:' . (int) round( $fill * 100 ) . '%"></span>';
	}
	return $html . '</span>';
}

add_filter( 'dcn_store_before_faq', 'dcn_store_reviews_section', 10, 3 );
function dcn_store_reviews_section( $html, $store_id, $name ) {
	list( $avg, $count ) = dcn_store_rating( $store_id );
	$out = '<section class="dcn-reviews" id="reviews"><h2 class="dcn-section-title">' . esc_html( $name ) . ' reviews from shoppers</h2>';
	if ( $count >= dcn_reviews_min() ) {
		$out .= '<div class="dcn-reviews__summary">' . dcn_stars_html( $avg, 22 ) . '<strong>' . esc_html( number_format_i18n( $avg, 1 ) ) . '</strong><span>' . esc_html( sprintf( _n( '%d rating', '%d ratings', $count, 'dcenova-coupons' ), $count ) ) . '</span></div>';
	}
	$reviews = get_comments(
		array(
			'post_id' => $store_id,
			'type'    => 'dcn_review',
			'status'  => 'approve',
			'number'  => 10,
		)
	);
	if ( $reviews && $count >= dcn_reviews_min() ) {
		$out .= '<ul class="dcn-reviews__list">';
		foreach ( $reviews as $review ) {
			$rating = (int) get_comment_meta( $review->comment_ID, 'dcn_rating', true );
			$out   .= '<li class="dcn-review"><div class="dcn-review__head">' . dcn_stars_html( $rating, 15 ) . '<strong>' . esc_html( $review->comment_author ? $review->comment_author : 'Shopper' ) . '</strong><span>' . esc_html( get_comment_date( 'M j, Y', $review ) ) . '</span></div>'
				. ( trim( $review->comment_content ) ? '<p>' . esc_html( $review->comment_content ) . '</p>' : '' ) . '</li>';
		}
		$out .= '</ul>';
	} elseif ( ! $count ) {
		$out .= '<p class="dcn-muted">No ratings yet. Shopped at ' . esc_html( $name ) . '? Be the first to rate it.</p>';
	} else {
		$out .= '<p class="dcn-muted">Ratings appear here once a few shoppers have rated ' . esc_html( $name ) . '.</p>';
	}
	$out .= '<details class="dcn-review-form"><summary class="dcn-btn dcn-btn--outline">Rate ' . esc_html( $name ) . '</summary>'
		. '<form data-dcn-review="' . (int) $store_id . '">'
		. '<fieldset class="dcn-rate"><legend>Your rating</legend>';
	for ( $i = 5; $i >= 1; $i-- ) {
		$out .= '<input type="radio" id="dcn-r' . $store_id . '-' . $i . '" name="rating" value="' . $i . '" required><label for="dcn-r' . $store_id . '-' . $i . '" title="' . $i . ' stars">&#9733;</label>';
	}
	$out .= '</fieldset>'
		. '<label class="dcn-field"><span>Your first name (optional)</span><input type="text" name="name" maxlength="40" autocomplete="given-name"></label>'
		. '<label class="dcn-field"><span>Your experience (optional)</span><textarea name="text" rows="3" maxlength="600" placeholder="Delivery time, product quality, customer service..."></textarea></label>'
		. '<label class="dcn-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
		. '<p class="dcn-muted dcn-small">Please rate only a store you have bought from. Reviews are checked before they appear; we publish good and bad reviews alike.</p>'
		. '<button type="submit" class="dcn-btn">Send rating</button><p class="dcn-form-msg" role="status"></p></form></details>';
	return $html . $out . '</section>';
}

/* ---------- Shopper coupon submissions (saved as pending offers) ---------- */

add_filter( 'dcn_store_after_offers', 'dcn_store_submit_form', 10, 3 );
function dcn_store_submit_form( $html, $store_id, $name ) {
	return $html . '<details class="dcn dcn-submit"><summary>Know a ' . esc_html( $name ) . ' code we are missing? <u>Share it</u></summary>'
		. '<form data-dcn-submit="' . (int) $store_id . '">'
		. '<div class="dcn-submit__row"><label class="dcn-field"><span>Coupon code</span><input type="text" name="code" maxlength="40" required></label>'
		. '<label class="dcn-field"><span>What does it give?</span><input type="text" name="title" maxlength="90" placeholder="e.g. 15% off first order" required></label>'
		. '<label class="dcn-field"><span>Expiry date (optional)</span><input type="date" name="expiry"></label></div>'
		. '<label class="dcn-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
		. '<button type="submit" class="dcn-btn">Send code</button><p class="dcn-form-msg" role="status"></p>'
		. '<p class="dcn-muted dcn-small">We check codes regularly, but some may expire or not apply to every item.</p></form></details>';
}

/* ---------- REST endpoints for both forms ---------- */

add_action( 'rest_api_init', 'dcn_register_form_routes' );
function dcn_register_form_routes() {
	register_rest_route(
		'dcenova/v1',
		'/review',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => 'dcn_handle_review',
		)
	);
	register_rest_route(
		'dcenova/v1',
		'/submit',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => 'dcn_handle_submission',
		)
	);
}

/** Simple limit per visitor: $max actions per $key per day. */
function dcn_rate_limited( $key, $max ) {
	$ip    = dcn_client_ip();
	$tkey  = 'dcn_rl_' . md5( $key . '|' . $ip );
	$count = (int) get_transient( $tkey );
	if ( $count >= $max ) {
		return true;
	}
	set_transient( $tkey, $count + 1, DAY_IN_SECONDS );
	return false;
}

function dcn_form_store( $request ) {
	$store_id = (int) $request['store'];
	return 'dcn_store' === get_post_type( $store_id ) && 'publish' === get_post_status( $store_id ) ? $store_id : 0;
}

function dcn_handle_review( WP_REST_Request $request ) {
	$store_id = dcn_form_store( $request );
	$rating   = (int) $request['rating'];
	if ( ! $store_id || $rating < 1 || $rating > 5 ) {
		return new WP_Error( 'dcn_bad', 'Please choose a rating from 1 to 5 stars.', array( 'status' => 400 ) );
	}
	if ( '' !== trim( (string) $request['website'] ) || dcn_is_bot() ) {
		return array( 'ok' => true, 'message' => 'Thank you! Your rating will appear after a quick check.' ); // Spam trap: pretend it worked.
	}
	if ( dcn_rate_limited( 'review|' . $store_id, 1 ) ) {
		return new WP_Error( 'dcn_limit', 'You already rated this store today. Thank you!', array( 'status' => 429 ) );
	}
	$text = sanitize_textarea_field( mb_substr( (string) $request['text'], 0, 600 ) );
	$name = sanitize_text_field( mb_substr( (string) $request['name'], 0, 40 ) );
	$id   = wp_insert_comment(
		array(
			'comment_post_ID'   => $store_id,
			'comment_type'      => 'dcn_review',
			'comment_author'    => $name,
			'comment_content'   => $text,
			'comment_approved'  => 0,
			'comment_author_IP' => '',
			'comment_agent'     => '',
		)
	);
	if ( ! $id ) {
		return new WP_Error( 'dcn_fail', 'Sorry, something went wrong. Please try again.', array( 'status' => 500 ) );
	}
	add_comment_meta( $id, 'dcn_rating', $rating, true );
	if ( function_exists( 'wp_notify_moderator' ) ) {
		wp_notify_moderator( $id );
	}
	return array(
		'ok'      => true,
		'message' => 'Thank you! Your rating will appear after a quick check.',
	);
}

function dcn_handle_submission( WP_REST_Request $request ) {
	$store_id = dcn_form_store( $request );
	$code     = strtoupper( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $request['code'] ) );
	$title    = sanitize_text_field( mb_substr( (string) $request['title'], 0, 90 ) );
	if ( ! $store_id || '' === $code || '' === $title ) {
		return new WP_Error( 'dcn_bad', 'Please add the code and what it gives.', array( 'status' => 400 ) );
	}
	if ( '' !== trim( (string) $request['website'] ) || dcn_is_bot() ) {
		return array( 'ok' => true, 'message' => 'Thank you! We will test this code.' );
	}
	if ( dcn_rate_limited( 'submit', 5 ) ) {
		return new WP_Error( 'dcn_limit', 'Thank you - that is enough codes for today!', array( 'status' => 429 ) );
	}
	$expiry = dcn_parse_date_strict( (string) $request['expiry'] );
	$id     = wp_insert_post(
		array(
			'post_type'   => 'dcn_coupon',
			'post_status' => 'pending',
			'post_title'  => $title,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return new WP_Error( 'dcn_fail', 'Sorry, something went wrong. Please try again.', array( 'status' => 500 ) );
	}
	update_post_meta( $id, '_dcn_store_id', $store_id );
	update_post_meta( $id, '_dcn_type', 'code' );
	update_post_meta( $id, '_dcn_code', $code );
	if ( $expiry ) {
		update_post_meta( $id, '_dcn_expiry', $expiry );
	}
	update_post_meta( $id, '_dcn_source', 'Shopper submission' );
	update_post_meta( $id, '_dcn_note', 'Sent by a shopper - test the code, then Publish.' );
	return array(
		'ok'      => true,
		'message' => 'Thank you! We will test this code and add it if it works.',
	);
}

/* ---------- Admin: show what is waiting ---------- */

add_action( 'admin_menu', 'dcn_pending_bubbles', 99 );
function dcn_pending_bubbles() {
	global $menu;
	$pending_offers  = (int) wp_count_posts( 'dcn_coupon' )->pending;
	$pending_reviews = (int) get_comments(
		array(
			'type'   => 'dcn_review',
			'status' => 'hold',
			'count'  => true,
		)
	);
	foreach ( (array) $menu as $i => $item ) {
		if ( 'edit.php?post_type=dcn_coupon' === ( $item[2] ?? '' ) && $pending_offers ) {
			$menu[ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . $pending_offers . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Store reviews', 'Reviews' . ( $pending_reviews ? ' <span class="awaiting-mod"><span class="pending-count">' . $pending_reviews . '</span></span>' : '' ), 'moderate_comments', 'edit-comments.php?comment_type=dcn_review' );
}

/* Show the stars next to each review in Comments. */
add_filter( 'comment_text', 'dcn_admin_review_stars', 10, 2 );
function dcn_admin_review_stars( $text, $comment = null ) {
	if ( is_admin() && $comment && 'dcn_review' === $comment->comment_type ) {
		$r    = (int) get_comment_meta( $comment->comment_ID, 'dcn_rating', true );
		$text = '<strong style="color:#b45309">' . str_repeat( '&#9733;', $r ) . str_repeat( '&#9734;', 5 - $r ) . ' (' . $r . '/5)</strong> ' . ( $text ? $text : '<em>(no text)</em>' );
	}
	return $text;
}

/* Keep store pages free of the theme's normal comment form. */
add_filter( 'comments_open', 'dcn_no_comments_on_stores', 10, 2 );
function dcn_no_comments_on_stores( $open, $post_id ) {
	return 'dcn_store' === get_post_type( $post_id ) ? false : $open;
}

/* Reviews are not blog comments: keep them out of "recent comments" lists on the site. */
add_action( 'pre_get_comments', 'dcn_hide_reviews_from_lists' );
function dcn_hide_reviews_from_lists( $query ) {
	if ( is_admin() || ! empty( $query->query_vars['type'] ) ) {
		return;
	}
	$query->query_vars['type__not_in'] = array_merge( (array) $query->query_vars['type__not_in'], array( 'dcn_review' ) );
}

/* ---------- SubID: tell the affiliate network which page the click came from ---------- */

/** Click label like "dcn-c123-store-venalisa" (letters, digits, dashes; max 60). */
function dcn_click_label( $kind, $id ) {
	$ref  = wp_get_referer() ? wp_get_referer() : sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) );
	$page = 'direct';
	// 2.14.0: same site = same scheme + host + port (a prefix test also matched "dcenova.com.example.net").
	$same = function ( $a, $b ) {
		$pa = wp_parse_url( $a );
		$pb = wp_parse_url( $b );
		return is_array( $pa ) && is_array( $pb ) && ! empty( $pa['host'] )
			&& strtolower( $pa['host'] ) === strtolower( (string) ( $pb['host'] ?? '' ) )
			&& ( $pa['port'] ?? '' ) === ( $pb['port'] ?? '' );
	};
	if ( $ref && $same( $ref, home_url() ) ) {
		$path = trim( (string) wp_parse_url( $ref, PHP_URL_PATH ), '/' );
		$page = '' === $path ? 'home' : $path;
	}
	$label = 'dcn-' . $kind . $id . '-' . $page;
	return substr( trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $label ) ), '-' ), 0, 60 );
}

/** Add the SubID parameter the network understands. Links that already have one are left alone. */
function dcn_add_subid( $url, $label ) {
	$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$rules = apply_filters(
		'dcn_subid_params',
		array(
			'awin1.com'        => 'clickref',
			'shareasale.com'   => 'afftrack',
			'linksynergy.com'  => 'u1',
			'anrdoezrs.net'    => 'sid',
			'dpbolvw.net'      => 'sid',
			'jdoqocy.com'      => 'sid',
			'tkqlhce.com'      => 'sid',
			'kqzyfj.com'       => 'sid',
			'emjcd.com'        => 'sid',
			'sjv.io'           => 'subId1',
			'pxf.io'           => 'subId1',
			'ojrq.net'         => 'subId1',
			'evyy.net'         => 'subId1',
			'7eer.net'         => 'subId1',
			'ad.admitad.com'   => 'subid',
			'tidd.ly'          => 'subid',
			'go.skimresources.com' => 'xcust',
		)
	);
	foreach ( $rules as $domain => $param ) {
		if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			parse_str( $query, $args );
			if ( ! isset( $args[ $param ] ) ) {
				$url = add_query_arg( $param, rawurlencode( $label ), $url );
			}
			return $url;
		}
	}
	// Partnerize: prf.hn/click/camref:xxx -> add /pubref:label
	if ( 'prf.hn' === $host && ! str_contains( $url, 'pubref:' ) && str_contains( $url, '/camref:' ) ) {
		$url = preg_replace( '#(/camref:[^/?]+)#', '$1/pubref:' . $label, $url, 1 );
	}
	return $url;
}

add_filter( 'dcn_redirect_target', 'dcn_redirect_with_subid', 10, 3 );
function dcn_redirect_with_subid( $url, $kind, $id ) {
	return apply_filters( 'dcn_use_subid', true ) ? dcn_add_subid( $url, dcn_click_label( $kind, $id ) ) : $url;
}
