<?php
/**
 * Front end: coupon cards, store pages, category pages and shortcodes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_head', 'dcn_js_flag', 1 );
/* Lets the styles know scripts run (used by the gentle "appear on scroll" effect). */
function dcn_js_flag() {
	echo "<script>document.documentElement.classList.add('dcn-js');</script>\n";
}

add_action( 'wp_enqueue_scripts', 'dcn_enqueue_assets' );
function dcn_enqueue_assets() {
	// Compressed copy for visitors; the readable file is used when SCRIPT_DEBUG is on.
	$css = ( ! defined( 'SCRIPT_DEBUG' ) || ! SCRIPT_DEBUG ) && file_exists( DCN_DIR . 'assets/dcenova.min.css' ) ? 'assets/dcenova.min.css' : 'assets/dcenova.css';
	wp_enqueue_style( 'dcenova-coupons', DCN_URL . $css, array(), DCN_VERSION );
	wp_enqueue_script( 'dcenova-coupons', DCN_URL . 'assets/dcenova.js', array(), DCN_VERSION, true );
	wp_add_inline_script(
		'dcenova-coupons',
		'window.dcnVote=' . wp_json_encode( array( 'url' => esc_url_raw( rest_url( 'dcenova/v1/vote' ) ) ) ) . ';'
		. 'window.dcnSubscribe=' . wp_json_encode( esc_url_raw( rest_url( 'dcenova/v1/subscribe' ) ) ) . ';'
		. 'window.dcnForms=' . wp_json_encode(
			array(
				'review' => esc_url_raw( rest_url( 'dcenova/v1/review' ) ),
				'submit' => esc_url_raw( rest_url( 'dcenova/v1/submit' ) ),
			)
		) . ';',
		'before'
	);
}

/* ---------- Building blocks ---------- */

function dcn_store_logo_html( $store_id, $size = 'medium', $light = true ) {
	if ( $store_id && has_post_thumbnail( $store_id ) ) {
		$GLOBALS['dcn_own_thumbnail'] = true;
		// Never blow a small logo up more than ~1.4x its real size (it would look blurry).
		$meta  = wp_get_attachment_metadata( get_post_thumbnail_id( $store_id ) );
		$attrs = array( 'alt' => get_the_title( $store_id ) . ' logo' );
		// 2.13: the first logos (top of the page) load at once, every logo further down only when it is scrolled to.
		static $logos = 0;
		if ( ++$logos > 3 ) {
			$attrs['loading'] = 'lazy';
		}
		if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$attrs['style'] = '--dcn-logo-w:' . (int) round( $meta['width'] * 1.4 ) . 'px;--dcn-logo-h:' . (int) round( $meta['height'] * 1.4 ) . 'px';
		}
		$img                          = get_the_post_thumbnail( $store_id, $size, $attrs );
		$GLOBALS['dcn_own_thumbnail'] = false;
		// 2.25.0: a light copy, except for a cropped size or the large logo on a store page.
		return $light && 'medium' === $size ? dcn_light_img( $img, get_post_thumbnail_id( $store_id ) ) : $img;
	}
	// 2.11.1: no logo - show a photo from the store's own website instead of a letter.
	$photo = $store_id ? dcn_store_photo_id( $store_id ) : 0;
	if ( $photo ) {
		return dcn_light_img( wp_get_attachment_image( $photo, 'medium', false, array( 'alt' => get_the_title( $store_id ), 'loading' => 'lazy' ) ), $photo, true );
	}
	$post    = $store_id ? get_post( $store_id ) : null;
	$name    = $post ? trim( preg_replace( '/^[^\p{L}\p{N}]+/u', '', $post->post_title ) ) : '';
	$name    = '' !== $name ? $name : '?';
	$initial = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
	return '<span class="dcn-logo-fallback" aria-hidden="true">' . esc_html( $initial ) . '</span>';
}

/**
 * Class + style for a box that holds a store logo, tinted with the store's brand colour.
 * Logos on their own white box get a white box with a coloured frame; transparent logos
 * get a soft tint; logos that fill their own colour (app icons) fill the box.
 */
function dcn_logo_box_attrs( $store_id, $class ) {
	$brand = $store_id ? sanitize_hex_color( (string) get_post_meta( $store_id, '_dcn_brand_color', true ) ) : '';
	$bg    = $store_id ? (string) get_post_meta( $store_id, '_dcn_logo_bg', true ) : '';
	// 2.13: a choice made by hand in the store screen wins over the automatic one.
	$hand  = $store_id ? (string) get_post_meta( $store_id, '_dcn_logo_bg_manual', true ) : '';
	if ( 'dark' === $hand ) {
		$bg = 'light'; // a light logo -> dark box
	} elseif ( 'plain' === $hand ) {
		$bg = 'white';
	}
	if ( $store_id && ! has_post_thumbnail( $store_id ) && dcn_store_photo_id( $store_id ) ) {
		return ' class="' . esc_attr( $class . ' dcn-lb dcn-lb--filled dcn-lb--photo' ) . '"';
	}
	if ( ! $store_id || ! has_post_thumbnail( $store_id ) ) {
		// Letter instead of a logo: a colour from the brand, or a steady colour from the name.
		if ( ! $brand ) {
			$palette = array( '#16a34a', '#2563eb', '#db2777', '#ea580c', '#7c3aed', '#0891b2', '#ca8a04', '#dc2626' );
			$brand   = $palette[ abs( crc32( (string) get_the_title( $store_id ) ) ) % count( $palette ) ];
		}
		return ' class="' . esc_attr( $class . ' dcn-lb dcn-lb--letter' ) . '" style="--dcn-brand:' . esc_attr( $brand ) . '"';
	}
	$classes = $class . ' dcn-lb' . ( $brand ? ' dcn-lb--brand' : '' ) . ( $bg ? ' dcn-lb--' . sanitize_html_class( $bg ) : '' );
	// Square or round logos (badges, app icons) fill the whole box.
	$meta = wp_get_attachment_metadata( get_post_thumbnail_id( $store_id ) );
	if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
		$ratio = $meta['width'] / $meta['height'];
		if ( $ratio > 0.8 && $ratio < 1.25 ) {
			$classes .= ' dcn-lb--square';
		}
	}
	return ' class="' . esc_attr( $classes ) . '"' . ( $brand ? ' style="--dcn-brand:' . esc_attr( $brand ) . '"' : '' );
}

/** Affiliate disclosure line: once per page under the first offer list (the footer has its own). */
function dcn_disclosure_html( $always = false ) {
	static $shown = false;
	if ( $shown && ! $always ) {
		return '';
	}
	if ( ! $always ) {
		$shown = true;
	}
	$text = apply_filters( 'dcn_disclosure_text', 'DCENOVA may earn a commission when you shop through links on this page, at no extra cost to you.' );
	return $text ? '<p class="dcn-disclosure">' . esc_html( $text ) . '</p>' : '';
}

/**
 * Big value label for an offer, read from its title: "25% OFF", "$10 OFF", "FREE SHIPPING"...
 *
 * @return array{0:string,1:string} [big, small]
 */
function dcn_offer_value( $coupon ) {
	return dcn_value_from_title( html_entity_decode( get_the_title( $coupon ), ENT_QUOTES, 'UTF-8' ), dcn_coupon_type( $coupon->ID ) );
}

/** Same as dcn_offer_value(), from a title and an offer type (no database reads). */
function dcn_value_from_title( $title, $type ) {
	// 2.13: "Up to 35% off" is a sale, not a 35% code: the badge says "UP TO 35%" (and it is never ranked as a 35% saving).
	if ( preg_match( '/up to\s+(\d{1,3})\s?%/i', $title, $m ) ) {
		return array( 'UP TO ' . $m[1] . '%', 'OFF' );
	}
	if ( preg_match( '/(\d{1,3})\s?%\s*(off|discount)?/i', $title, $m ) ) {
		return array( $m[1] . '%', 'OFF' );
	}
	// 2.25.1: "C$15", "CA$15" and "A$15" keep their country letter, so Canadian or Australian dollars are not read as US dollars.
	if ( preg_match( '/(?:(?<![a-z])(ca|c|au|a|us)(?=\$))?([$£€])\s?(\d{1,4})(?:\.\d{2})?\s*off/iu', $title, $m ) ) {
		$letter = 'US' === strtoupper( $m[1] ) ? '' : strtoupper( substr( $m[1], 0, 1 ) );
		return array( $letter . $m[2] . $m[3], 'OFF' );
	}
	if ( 'free_shipping' === $type || preg_match( '/free (shipping|delivery)/i', $title ) ) {
		return array( 'FREE', 'SHIPPING' );
	}
	if ( 'free_trial' === $type ) {
		return array( 'FREE', 'TRIAL' );
	}
	if ( 'code' === $type ) {
		return array( 'CODE', '' );
	}
	if ( 'signup' === $type ) {
		return array( 'SIGN UP', 'OFFER' );
	}
	return array( 'DEAL', '' );
}

/**
 * 2.23.2: is the saving only for a second item ("BOGO 80% Off", "Buy One, Get Second 20% Off")?
 * A visitor who buys one item does not get it, so it never gives the store's best saving. The offer itself still shows.
 */
function dcn_second_item_offer( $title ) {
	return (bool) preg_match( '/\bbogo\b|\bbuy\s+(?:one|1)\b.*\bget\s+(?:the\s+)?(?:one|1|second|2nd|another|next)\b|\b(?:second|2nd)\b(?!\W+(?:day|hand|gen|generation|chance)\b)/iu', (string) $title );
}

/** Percent or money value of an offer, for the "best discount" figure. */
function dcn_offer_number( $coupon ) {
	list( $big, $small ) = dcn_offer_value( $coupon );
	if ( 'OFF' === $small && preg_match( '/^(\d+)%$/', $big, $m ) ) {
		return array( 'pct', (int) $m[1] );
	}
	if ( 'OFF' === $small && preg_match( '/^([CA]?\$|£|€)(\d+)$/u', $big, $m ) ) {
		return array( $m[1], (int) $m[2] );
	}
	return array( '', 0 );
}

/**
 * 2.14.1: order of the offers on a store page.
 * 1 offers the owner marked Featured, 2 the owner's own partner codes (DCENOVA Code), 3 the biggest saving first
 * (percent off by size, then money off by size, then "up to" sales, free shipping / trial, other offers), 4 newest.
 * "Up to 35%" is never ranked as a 35% saving.
 */
function dcn_sort_store_offers( $coupons ) {
	$keys = array();
	foreach ( $coupons as $c ) {
		list( $big, $small ) = dcn_offer_value( $c );
		list( $unit, $num )  = dcn_offer_number( $c );
		if ( 'pct' === $unit ) {
			$tier = 5;
		} elseif ( '' !== $unit ) {
			$tier = 4;
		} elseif ( 0 === strpos( $big, 'UP TO' ) ) {
			$tier = 3;
			$num  = (int) preg_replace( '/\D/', '', $big );
		} elseif ( 'FREE' === $big ) {
			$tier = 2;
		} else {
			$tier = 1;
		}
		$seen            = (string) get_post_meta( $c->ID, '_dcn_verified', true );
		$keys[ $c->ID ]  = array(
			get_post_meta( $c->ID, '_dcn_featured', true ) ? 1 : 0,
			dcn_is_partner_code( $c->ID ) ? 1 : 0,
			$tier,
			(int) $num,
			max( $seen, substr( $c->post_date, 0, 10 ) ),
		);
	}
	usort(
		$coupons,
		function ( $a, $b ) use ( $keys ) {
			$x = $keys[ $a->ID ];
			$y = $keys[ $b->ID ];
			for ( $i = 0; $i < 5; $i++ ) {
				if ( $x[ $i ] !== $y[ $i ] ) {
					return $x[ $i ] < $y[ $i ] ? 1 : -1;
				}
			}
			return $b->ID - $a->ID;
		}
	);
	return $coupons;
}

/** Verified in the last 30 days? */
function dcn_recently_verified( $coupon_id ) {
	$verified = get_post_meta( $coupon_id, '_dcn_verified', true );
	return $verified && $verified >= gmdate( 'Y-m-d', strtotime( dcn_today() . ' -30 days' ) );
}

/** Extra data for the "Show Code" window: offer title, store name/logo/link, offer ID for votes. */
function dcn_reveal_data_attrs( $coupon_id, $store_id ) {
	$logo  = $store_id ? get_the_post_thumbnail_url( $store_id, 'medium' ) : '';
	$terms = trim( (string) get_post_meta( $coupon_id, '_dcn_terms', true ) );
	return ' data-id="' . (int) $coupon_id . '"'
		. ' data-title="' . esc_attr( html_entity_decode( get_the_title( $coupon_id ), ENT_QUOTES, 'UTF-8' ) ) . '"'
		. ' data-store="' . esc_attr( $store_id ? html_entity_decode( get_the_title( $store_id ), ENT_QUOTES, 'UTF-8' ) : '' ) . '"'
		. ( $logo ? ' data-logo="' . esc_url( $logo ) . '"' : '' )
		. ( $store_id ? ' data-store-url="' . esc_url( dcn_go_url( 'c', $coupon_id ) ) . '"' : '' )
		. ( $terms ? ' data-terms="' . esc_attr( wp_trim_words( $terms, 30 ) ) . '"' : '' )
		. dcn_track_attr( $coupon_id, $store_id, dcn_go_url( 'c', $coupon_id ) ); // 2.14.0: facts for the dataLayer (no code)
}

/**
 * 2.12.5: never print the code in a description; it shows only after "Show Code"
 * (that click is what earns the commission). "Use code ABC at checkout" -> "Use the code at checkout".
 */
function dcn_hide_code_in_text( $text, $code ) {
	$code = trim( $code );
	if ( '' === $code || strlen( $code ) < 3 || '' === trim( $text ) ) {
		return $text;
	}
	$q    = preg_quote( $code, '/' );
	$text = preg_replace( '/\b(use\s+|enter\s+|apply\s+)?(the\s+)?(promo\s+|coupon\s+|discount\s+)?code\s*:?\s*["“\']?' . $q . '["”\']?(?![\p{L}\p{N}])/iu', '$1the code', $text );
	// Whole word, same letters as the code (a code "SAVE" must not change the word "Save").
	$text = preg_replace( '/(?<![\p{L}\p{N}])' . $q . '(?![\p{L}\p{N}])/u', 'the code', $text );
	$text = preg_replace( '/\bthe the code\b/i', 'the code', $text );
	$text = preg_replace( '/([.!?]\s+)the code/', '$1The code', $text );
	return ucfirst( $text );
}

/**
 * One offer card.
 *
 * @param WP_Post $coupon
 * @param bool    $show_store Mixed lists show the store logo; store pages show the value label instead.
 * @param bool    $expired    Show as an expired offer.
 */
function dcn_coupon_card_html( $coupon, $show_store = true, $expired = false ) {
	$id       = $coupon->ID;
	$store_id = (int) get_post_meta( $id, '_dcn_store_id', true );
	$type     = dcn_coupon_type( $id );
	$types    = dcn_offer_types();
	$code     = get_post_meta( $id, '_dcn_code', true );
	$region   = get_post_meta( $id, '_dcn_region', true );
	$expiry   = get_post_meta( $id, '_dcn_expiry', true );
	$verified = get_post_meta( $id, '_dcn_verified', true );
	$featured = get_post_meta( $id, '_dcn_featured', true ) && ! $expired;
	$terms    = trim( (string) get_post_meta( $id, '_dcn_terms', true ) );
	$go       = dcn_go_url( 'c', $id );
	$desc     = wp_strip_all_tags( $coupon->post_content );
	$desc     = dcn_hide_code_in_text( $desc, (string) $code );
	$value    = dcn_offer_value( $coupon );

	$meta = array(); // 2.12.1: the store name now sits in bold above the title.
	// 2.13: no "No expiry date" line - it reads like "never ends". The checked date says how fresh the offer is.
	if ( $expiry ) {
		$meta[] = ( $expired ? 'Expired ' : 'Expires ' ) . esc_html( dcn_format_date( $expiry ) );
	}
	// 2.14.0/2.14.1: where the offer comes from and when it was last seen (partner codes: the day they were added).
	$checked_label = ( $verified || 'partner' === dcn_offer_origin( $id ) ) ? dcn_checked_label( $id ) : '';
	if ( '' !== $checked_label ) {
		$meta[] = esc_html( $checked_label );
	}
	// 2.16.1: a code the shopper cannot type says how to get the discount.
	$show_code = function_exists( 'dcn_show_as_code' ) ? dcn_show_as_code( $id, $type, $code ) : ( 'code' === $type );
	$claim     = ( 'code' === $type && ! $show_code && function_exists( 'dcn_claim_note' ) ) ? dcn_claim_note( $id ) : '';
	if ( '' !== $claim && ! $expired ) {
		array_unshift( $meta, esc_html( $claim ) );
	}
	if ( '' !== $claim && preg_match( '/\b(use|enter|apply)\b[^.]*\bcode\b/i', $desc ) ) {
		$desc = ''; // "Use the code at checkout" is wrong when there is nothing to type
	}
	// 2.16.0: one real cart from the last test ("Tried on a $68 dress: -$10.20"), only while the test is fresh.
	$cart_example = ( ! $expired && function_exists( 'dcn_test_example' ) ) ? dcn_test_example( $id ) : '';
	if ( '' !== $cart_example ) {
		$meta[] = esc_html( dcn_hide_code_in_text( $cart_example, (string) $code ) );
	}
	// 2.14.0: the old "Copied X times" counted /go/ visits, not copies - it is no longer shown to visitors
	// (the number stays in the admin lists).

	$classes = array( 'dcn-card', 'dcn-type-' . $type );
	if ( $featured ) {
		$classes[] = 'dcn-featured';
	}
	if ( $expired ) {
		$classes[] = 'dcn-expired';
	}
	if ( ! $show_store ) {
		$classes[] = 'dcn-card--value';
	}

	ob_start();
	?>
	<article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-kind="<?php echo $show_code ? 'code' : 'deal'; ?>" data-region="<?php echo esc_attr( implode( ' ', dcn_region_codes( $region ) ) ); ?>"<?php echo function_exists( 'dcn_ship_data_attrs' ) ? dcn_ship_data_attrs( $store_id ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>>
		<?php if ( $show_store ) : ?>
			<div class="dcn-card__stub">
				<a<?php echo dcn_logo_box_attrs( $store_id, 'dcn-card__logo' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?> href="<?php echo esc_url( $store_id ? get_permalink( $store_id ) : '#' ); ?>" tabindex="-1">
					<?php echo dcn_store_logo_html( $store_id, 'medium' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</a>
				<?php echo $expired ? '' : dcn_value_pill( $coupon ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			</div>
		<?php else : ?>
			<div class="dcn-card__value" aria-hidden="true">
				<span class="dcn-card__value-big"><?php echo esc_html( $value[0] ); ?></span>
				<?php if ( $value[1] ) : ?>
					<span class="dcn-card__value-small"><?php echo esc_html( $value[1] ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="dcn-card__body">
			<div class="dcn-card__tags">
				<span class="dcn-badge dcn-badge--<?php echo esc_attr( $type ); ?>"><?php echo esc_html( ( 'code' === $type && ! $show_code && function_exists( 'dcn_claim_badge' ) && '' !== dcn_claim_badge( $id ) ) ? dcn_claim_badge( $id ) : ( $types[ $type ] ?? 'Deal' ) ); ?></span>
				<?php if ( ! $expired && dcn_is_partner_code( $id ) ) : ?>
					<span class="dcn-badge dcn-badge--partner" title="Our own code from the brand's partner program">DCENOVA Code</span>
				<?php endif; ?>
				<?php if ( ! $expired && dcn_verified_badge( $id ) ) : ?>
					<span class="dcn-badge dcn-badge--verified" title="This code went through in a real cart in the last 7 days">&#10003; Cart-tested</span>
				<?php endif; ?>
				<?php if ( $featured ) : ?>
					<span class="dcn-badge dcn-badge--hot">Top offer</span>
				<?php endif; ?>
				<?php if ( $region ) : ?>
					<?php echo dcn_region_html( $region ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
				<?php endif; ?>
			</div>
			<?php if ( $show_store && $store_id ) : ?>
				<a class="dcn-card__store" href="<?php echo esc_url( get_permalink( $store_id ) ); ?>"><?php echo esc_html( get_the_title( $store_id ) ); ?></a>
			<?php endif; ?>
			<h3 class="dcn-card__title"><?php echo esc_html( get_the_title( $coupon ) ); ?></h3>
			<?php if ( $desc ) : ?>
				<p class="dcn-card__desc"><?php echo esc_html( wp_trim_words( $desc, 40 ) ); ?></p>
			<?php endif; ?>
			<p class="dcn-card__meta"><?php echo implode( ' <span aria-hidden="true">&middot;</span> ', $meta ); // phpcs:ignore WordPress.Security.EscapeOutput -- parts escaped above. ?></p>
			<?php if ( $show_code && ! $expired && ! $show_store ) : ?>
				<?php $summary = dcn_vote_summary( $id ); ?>
				<div class="dcn-vote" data-id="<?php echo (int) $id; ?>">
					<span class="dcn-vote__q">Did it work?</span>
					<button type="button" class="dcn-vote__btn" data-vote="up" aria-label="Yes, this code worked">&#128077;</button>
					<button type="button" class="dcn-vote__btn" data-vote="down" aria-label="No, this code did not work">&#128078;</button>
					<?php if ( $summary ) : ?>
						<span class="dcn-vote__stat"><?php echo esc_html( $summary ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $terms ) : ?>
				<details class="dcn-terms"><summary>Terms &amp; conditions</summary><p><?php echo nl2br( esc_html( $terms ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p></details>
			<?php endif; ?>
		</div>
		<div class="dcn-card__action">
			<?php if ( $show_code ) : ?>
				<button type="button" class="dcn-btn dcn-reveal<?php echo $expired ? ' dcn-btn--muted' : ''; ?>" data-go="<?php echo esc_url( $go ); ?>" data-code="<?php echo esc_attr( $code ); ?>"<?php echo dcn_reveal_data_attrs( $id, $store_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>>
					<span class="dcn-reveal__label"><?php echo esc_html( $expired ? 'Try Code' : dcn_button_label( 'code' ) ); ?></span>
					<span class="dcn-reveal__peek" aria-hidden="true"><?php echo esc_html( mb_substr( $code, -3 ) ); ?></span>
				</button>
			<?php else : ?>
				<a class="dcn-btn<?php echo $expired ? ' dcn-btn--muted' : ''; ?>" href="<?php echo esc_url( $go ); ?>" target="_blank" rel="nofollow sponsored noopener"<?php echo dcn_action_attr( 'deal' ) . dcn_track_attr( $id, $store_id, $go ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>><?php echo esc_html( function_exists( 'dcn_offer_button_label' ) ? dcn_offer_button_label( $id, $type ) : dcn_button_label( $type ) ); ?></a>
			<?php endif; ?>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * Compact offer card (2-column grid): logo, store name, offer, Verified, big button that shows the code.
 */
/** Small coloured label with the saving: "25% OFF", "$10 OFF", "FREE SHIPPING" (nothing when unknown). */
function dcn_value_pill( $coupon ) {
	$v = dcn_offer_value( $coupon );
	if ( 'OFF' === $v[1] ) {
		return '<span class="dcn-pillv dcn-pillv--off">' . esc_html( $v[0] . ' OFF' ) . '</span>';
	}
	if ( 'SHIPPING' === $v[1] ) {
		return '<span class="dcn-pillv dcn-pillv--ship">FREE SHIPPING</span>';
	}
	return '';
}

function dcn_coupon_compact_html( $coupon ) {
	$id       = $coupon->ID;
	$store_id = (int) get_post_meta( $id, '_dcn_store_id', true );
	$type     = dcn_coupon_type( $id );
	$code     = (string) get_post_meta( $id, '_dcn_code', true );
	$expiry   = get_post_meta( $id, '_dcn_expiry', true );
	$go       = dcn_go_url( 'c', $id );
	$copy_svg = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>';
	$meta     = dcn_verified_badge( $id ) ? '<span class="dcn-mini__ok">&#10003; Cart-tested</span>' : '';
	$region   = (string) get_post_meta( $id, '_dcn_region', true );
	if ( $region && 'worldwide' !== strtolower( $region ) ) {
		$meta .= dcn_region_html( $region, 'dcn-region--mini' ); // country-only offers say so on the homepage too
	}
	if ( $expiry && $expiry <= gmdate( 'Y-m-d', strtotime( dcn_today() . ' +7 days' ) ) ) {
		$meta .= '<span class="dcn-mini__soon">Ends ' . esc_html( dcn_format_date( $expiry ) ) . '</span>';
	}
	$show_code = function_exists( 'dcn_show_as_code' ) ? dcn_show_as_code( $id, $type, $code ) : ( 'code' === $type && '' !== $code );
	if ( $show_code ) {
		$button = '<button type="button" class="dcn-mini__btn dcn-reveal" data-go="' . esc_url( $go ) . '" data-code="' . esc_attr( $code ) . '"' . dcn_reveal_data_attrs( $id, $store_id ) . '>' . $copy_svg . '<span class="dcn-mini__code">' . esc_html__( 'Get Code', 'dcenova-coupons' ) . '</span><span class="dcn-mini__peek" aria-hidden="true">' . esc_html( mb_substr( (string) $code, -3 ) ) . '</span></button>'; // 2.12.5: code only after the click.
	} else {
		$button = '<a class="dcn-mini__btn dcn-mini__btn--deal" href="' . esc_url( $go ) . '" target="_blank" rel="nofollow sponsored noopener"' . dcn_action_attr( 'deal' ) . dcn_track_attr( $id, $store_id, $go ) . '>' . esc_html( function_exists( 'dcn_offer_button_label' ) ? dcn_offer_button_label( $id, $type ) : dcn_button_label( $type ) ) . ' <span aria-hidden="true">&rsaquo;</span></a>';
	}
	return '<article class="dcn-mini" data-kind="' . ( $show_code ? 'code' : 'deal' ) . '" data-region="' . esc_attr( implode( ' ', dcn_region_codes( $region ) ) ) . '"' . ( function_exists( 'dcn_ship_data_attrs' ) ? dcn_ship_data_attrs( $store_id ) : '' ) . '>'
		. '<a' . dcn_logo_box_attrs( $store_id, 'dcn-mini__logo' ) . ' href="' . esc_url( $store_id ? get_permalink( $store_id ) : '#' ) . '" tabindex="-1">' . dcn_store_logo_html( $store_id, 'medium' ) . '</a>'
		. '<div class="dcn-mini__body"><div class="dcn-mini__top">'
		. ( $store_id ? '<a class="dcn-mini__store" href="' . esc_url( get_permalink( $store_id ) ) . '">' . esc_html( get_the_title( $store_id ) ) . '</a>' : '' )
		. dcn_value_pill( $coupon ) . '</div>'
		. '<h3 class="dcn-mini__title">' . esc_html( get_the_title( $coupon ) ) . '</h3>'
		. ( $meta ? '<p class="dcn-mini__meta">' . $meta . '</p>' : '' )
		. '</div>'
		. '<div class="dcn-mini__action">' . $button . '</div>'
		. '</article>';
}

function dcn_coupon_list_html( $coupons, $show_store = true, $empty = 'No active offers right now. Please check back soon.', $expired = false ) {
	if ( ! $coupons ) {
		return '<div class="dcn"><p class="dcn-empty">' . esc_html( $empty ) . '</p></div>';
	}
	if ( $show_store ) {
		// Load all store logos in one go instead of one by one.
		$store_ids = array();
		foreach ( $coupons as $coupon ) {
			$store_ids[] = (int) get_post_meta( $coupon->ID, '_dcn_store_id', true );
		}
		$store_ids = array_values( array_filter( array_unique( $store_ids ) ) );
		if ( $store_ids ) {
			_prime_post_caches( $store_ids, false, true );
			$thumb_ids = array_values( array_filter( array_map( 'get_post_thumbnail_id', $store_ids ) ) );
			if ( $thumb_ids ) {
				_prime_post_caches( $thumb_ids, false, true );
			}
		}
	}
	$html = '<div class="dcn-list" data-dcn-geo-sort>';
	foreach ( $coupons as $coupon ) {
		$html .= dcn_coupon_card_html( $coupon, $show_store, $expired );
	}
	$html .= '</div>' . ( $expired ? '' : dcn_disclosure_html() );
	return '<div class="dcn">' . $html . '</div>';
}

/* ---------- Shortcodes ---------- */

/**
 * [dcenova_coupons type="code|deal|free_shipping|..." store="ID or name" category="slug" region="US" limit="20"]
 */
add_shortcode( 'dcenova_coupons', 'dcn_sc_coupons' );
function dcn_sc_coupons( $atts ) {
	$atts = shortcode_atts(
		array(
			'type'     => '',
			'store'    => '',
			'category' => '',
			'region'   => '',
			'limit'    => 300,
			'per'      => 24, // shown at first; "Load more" shows the next ones
			'layout'   => 'list', // list | compact (2-column cards with the code on the button)
			'title'    => '', // compact only: heading, words in {braces} turn green. With a title the whole section hides when empty.
			'more'     => '', // compact only: "See all" link under the cards, e.g. "/coupons/|See all coupon codes"
		),
		$atts,
		'dcenova_coupons'
	);

	$store_id = 0;
	if ( '' !== $atts['store'] ) {
		if ( is_numeric( $atts['store'] ) ) {
			$store_id = absint( $atts['store'] );
		} else {
			$found    = get_posts(
				array(
					'post_type'      => 'dcn_store',
					'title'          => sanitize_text_field( $atts['store'] ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$store_id = $found ? (int) $found[0] : -1;
		}
	}
	if ( -1 === $store_id ) {
		return dcn_coupon_list_html( array() );
	}

	$coupons = dcn_get_coupons(
		array(
			'type'     => $atts['type'],
			'store'    => $store_id,
			'category' => $atts['category'],
			'region'   => $atts['region'],
			'limit'    => 'compact' === $atts['layout'] && ! $store_id ? 300 : $atts['limit'],
		)
	);
	if ( 'compact' === $atts['layout'] ) {
		// 2.13.5: "Today's Top..." really is the top: strongest offers first (same rule as Deal of the Day), one per store.
		if ( ! $store_id && function_exists( 'dcn_offer_strength' ) ) {
			$scored = array();
			foreach ( $coupons as $c ) {
				$scored[] = array( dcn_offer_strength( $c ), $c );
			}
			usort(
				$scored,
				function ( $a, $b ) {
					return $b[0] <=> $a[0] ?: $b[1]->ID <=> $a[1]->ID;
				}
			);
			$coupons = array();
			$later   = array();
			$seen    = array();
			foreach ( $scored as $x ) {
				$sid = (int) get_post_meta( $x[1]->ID, '_dcn_store_id', true );
				if ( isset( $seen[ $sid ] ) ) {
					$later[] = $x[1]; // a store's second offer only fills free places at the end
					continue;
				}
				$seen[ $sid ] = true;
				$coupons[]    = $x[1];
			}
			$coupons = array_slice( array_merge( $coupons, $later ), 0, (int) $atts['limit'] );
		}
		if ( ! $coupons ) {
			return '' !== $atts['title'] ? '' : dcn_coupon_list_html( array() );
		}
		dcn_prime_store_logos(
			array_map(
				function ( $c ) {
					return (int) get_post_meta( $c->ID, '_dcn_store_id', true );
				},
				$coupons
			)
		);
		$cards = '';
		foreach ( $coupons as $coupon ) {
			$cards .= dcn_coupon_compact_html( $coupon );
		}
		// 2.13: on the homepage, offers that work in the visitor's country go first (worked out in the browser, so cached pages stay the same for everyone).
		static $geo_bar = false;
		$bar = '';
		if ( ! $geo_bar && is_front_page() ) {
			$geo_bar = true;
			$bar     = dcn_geo_bar_html();
		}
		$head = '';
		if ( '' !== $atts['title'] ) {
			$head = '<h2 class="wp-block-heading dcn-home-h">' . preg_replace( '/\{([^}]*)\}/', '<span class="dcn-hl">$1</span>', esc_html( $atts['title'] ) ) . '</h2>';
		}
		$more = '';
		if ( '' !== $atts['more'] ) {
			$bits = explode( '|', $atts['more'], 2 );
			$more = '<p class="dcn-home-more"><a href="' . esc_url( home_url( $bits[0] ) ) . '">' . esc_html( isset( $bits[1] ) ? $bits[1] : 'See all' ) . ' &rarr;</a></p>';
		}
		return $head . '<div class="dcn dcn-anim">' . $bar . '<div class="dcn-mini-grid" data-dcn-geo-sort>' . $cards . '</div>' . dcn_disclosure_html() . '</div>' . $more;
	}
	$html    = dcn_coupon_list_html( $coupons );
	$per     = max( 1, (int) $atts['per'] );
	$tools   = $coupons && function_exists( 'dcn_list_wants_tools' ) && dcn_list_wants_tools( $atts );
	if ( $tools ) {
		$i    = 0;
		$html = preg_replace_callback(
			'/<article class="dcn-card/',
			function ( $m ) use ( $coupons, &$i ) {
				$attrs = isset( $coupons[ $i ] ) ? dcn_card_filter_attrs( $coupons[ $i ] ) : '';
				++$i;
				return '<article' . $attrs . ' class="dcn-card';
			},
			$html
		);
		$html = preg_replace( '/<div class="dcn-list"(?: data-dcn-geo-sort)?>/', dcn_list_tools_html( $coupons ) . '<div class="dcn-list" data-dcn-tools data-per="' . $per . '">', $html, 1 );
	}
	if ( count( $coupons ) > $per ) {
		// Every offer is in the page (good for search engines); the extra ones open with "Load more".
		if ( ! $tools ) {
			$html = preg_replace( '/<div class="dcn-list">/', '<div class="dcn-list" data-dcn-more="' . $per . '">', $html, 1 );
		}
	}
	// 2.15.3: lists with the sort/filter bar (Coupons, Deals) get their "Load more" button from the script; a second
	// button from here showed up twice on those pages.
	if ( count( $coupons ) > $per && ! $tools ) {
		$html = substr( $html, 0, -strlen( '</div>' ) ) . '<p class="dcn-more-wrap"><button type="button" class="dcn-btn dcn-btn--outline dcn-more">Load more offers (<span>' . ( count( $coupons ) - $per ) . '</span> more)</button></p></div>';
	}
	return $html;
}

/** [dcenova_stores] - A to Z directory. */
add_shortcode( 'dcenova_stores', 'dcn_sc_stores_cached' );
function dcn_sc_stores_cached( $atts = array() ) {
	return dcn_cached( 'dcenova_stores', $atts, 'dcn_sc_stores' );
}
function dcn_sc_stores() {
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	if ( ! $stores ) {
		return '<div class="dcn"><p class="dcn-empty">Stores are coming soon.</p></div>';
	}
	dcn_prime_store_logos( wp_list_pluck( $stores, 'ID' ) );

	$groups = array();
	foreach ( $stores as $store ) {
		$first   = strtoupper( substr( remove_accents( $store->post_title ), 0, 1 ) );
		$letter  = ctype_alpha( $first ) ? $first : '#';
		$groups[ $letter ][] = $store;
	}
	ksort( $groups );

	$html = '<div class="dcn dcn-stores" data-dcn-stores>';

	// Trending: most clicked stores (real clicks), shown once there is click data.
	$clicks = array();
	foreach ( $stores as $store ) {
		$c = (int) get_post_meta( $store->ID, '_dcn_clicks', true );
		if ( $c > 0 ) {
			$clicks[ $store->ID ] = $c;
		}
	}
	arsort( $clicks );
	$trend = array_slice( array_keys( $clicks ), 0, 4 );
	if ( count( $trend ) >= 2 ) {
		$html .= '<h2 class="dcn-section-title">Trending now</h2><div class="dcn-chip-grid dcn-chip-grid--trend">';
		foreach ( $trend as $sid ) {
			$html .= dcn_store_chip_html( get_post( $sid ) );
		}
		$html .= '</div>';
	}

	// Quick filter + category chips.
	$terms  = get_terms(
		array(
			'taxonomy'   => 'dcn_category',
			'hide_empty' => false,
		)
	);
	$counts = dcn_category_store_counts();
	$html  .= '<div class="dcn-stores__bar"><div class="dcn-stores__tools"><label class="screen-reader-text" for="dcn-sf">Filter stores by name</label><span class="dcn-stores__search"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg><input id="dcn-sf" class="dcn-stores__filter" type="search" placeholder="Type a store name..." autocomplete="off"></span>';
	if ( $terms && ! is_wp_error( $terms ) ) {
		$html .= '<div class="dcn-stores__cats" role="group" aria-label="Filter by category"><button type="button" class="dcn-pill is-active" data-cat="">All stores</button>';
		foreach ( $terms as $term ) {
			if ( ! empty( $counts[ $term->term_id ] ) ) {
				$html .= '<button type="button" class="dcn-pill" data-cat="' . esc_attr( $term->slug ) . '">' . esc_html( $term->name ) . '</button>';
			}
		}
		$html .= '</div>';
	}
	$html .= '</div>';
	$html .= '<nav class="dcn-az" aria-label="Jump to letter">';
	$all   = array_merge( isset( $groups['#'] ) ? array( '#' ) : array(), range( 'A', 'Z' ) );
	foreach ( $all as $letter ) {
		$html .= isset( $groups[ $letter ] )
			? '<a href="#dcn-letter-' . esc_attr( '#' === $letter ? 'num' : $letter ) . '">' . esc_html( $letter ) . '</a>'
			: '<span class="is-off" aria-hidden="true">' . esc_html( $letter ) . '</span>';
	}
	$html .= '</nav></div><p class="dcn-stores__none" hidden>No store matches. Try another name.</p>';

	// 2.12.4: directory layout - letter blocks flow down 3-4 columns; one compact row per store.
	$html .= '<div class="dcn-az-cols">';
	foreach ( $groups as $letter => $items ) {
		$html .= '<section class="dcn-az-group" id="dcn-letter-' . esc_attr( '#' === $letter ? 'num' : $letter ) . '"><h2 class="dcn-az-letter"><span>' . esc_html( $letter ) . '</span><small>' . esc_html( sprintf( _n( '%d store', '%d stores', count( $items ), 'dcenova-coupons' ), count( $items ) ) ) . '</small></h2><div class="dcn-store-rows">';
		foreach ( $items as $store ) {
			$slugs = wp_get_post_terms( $store->ID, 'dcn_category', array( 'fields' => 'slugs' ) );
			$deal  = dcn_store_best_label( $store->ID );
			$deal  = ( '' === $deal || preg_match( '/^\d+ offers?$/', $deal ) ) ? '' : preg_replace( '/^Up to /i', '', $deal );
			$count = dcn_store_offer_count( $store->ID );
			$html .= '<a class="dcn-store-row" href="' . esc_url( get_permalink( $store ) ) . '" data-name="' . esc_attr( strtolower( remove_accents( $store->post_title ) ) ) . '" data-cats="' . esc_attr( is_wp_error( $slugs ) ? '' : implode( ' ', $slugs ) ) . '">'
				. '<span' . dcn_logo_box_attrs( $store->ID, 'dcn-store-row__logo' ) . '>' . dcn_store_logo_html( $store->ID, 'medium' ) . '</span>'
				. '<span class="dcn-store-row__text"><span class="dcn-store-row__name">' . esc_html( $store->post_title ) . '</span>'
				. ( $count ? '<span class="dcn-store-row__count">' . esc_html( sprintf( _n( '%d offer', '%d offers', $count, 'dcenova-coupons' ), $count ) ) . '</span>' : '' ) . '</span>'
				. ( $deal ? '<span class="dcn-store-row__deal">' . esc_html( $deal ) . '</span>' : '' )
				. '</a>';
		}
		$html .= '</div></section>';
	}
	return $html . '</div></div>';
}

function dcn_store_tile_html( $store ) {
	$count = dcn_store_offer_count( $store->ID );
	return '<a class="dcn-store-tile" href="' . esc_url( get_permalink( $store ) ) . '"' . ( function_exists( 'dcn_ship_data_attrs' ) ? dcn_ship_data_attrs( $store->ID ) : '' ) . '>'
		. '<span' . dcn_logo_box_attrs( $store->ID, 'dcn-store-tile__logo' ) . '>' . dcn_store_logo_html( $store->ID, 'medium' ) . '</span>'
		. '<span class="dcn-store-tile__name">' . esc_html( $store->post_title ) . '</span>'
		. ( $count ? '<span class="dcn-store-tile__count">' . esc_html( sprintf( _n( '%d offer', '%d offers', $count, 'dcenova-coupons' ), $count ) ) . '</span>' : '' )
		. dcn_store_tile_deal( $store->ID )
		. '</a>';
}

/** Green "Up to 25% off" line on a store tile (only when there is a real % / amount / free shipping). */
function dcn_store_tile_deal( $store_id ) {
	$label = dcn_store_best_label( $store_id );
	if ( '' === $label || preg_match( '/^\d+ offers?$/', $label ) ) {
		return '';
	}
	return '<span class="dcn-store-tile__deal">' . esc_html( $label ) . '</span>';
}

/**
 * Best saving per store, for every store at once (one database query per page).
 *
 * @return array<int, array{pct:int, money:array, ship:bool, count:int}>
 */
function dcn_all_store_savings() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.post_title AS title, s.meta_value AS store_id, t.meta_value AS type, c.meta_value AS code, r.meta_value AS test, d.meta_value AS test_date
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_dcn_store_id'
			INNER JOIN {$wpdb->posts} st ON st.ID = s.meta_value AND st.post_type = 'dcn_store' AND st.post_status = 'publish'
			LEFT JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_dcn_expiry'
			LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_dcn_type'
			LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_dcn_code'
			LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = '_dcn_test_result'
			LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_dcn_test_date'
			WHERE p.post_type = 'dcn_coupon' AND p.post_status = 'publish'
			AND ( e.meta_value IS NULL OR e.meta_value = '' OR e.meta_value >= %s )",
			dcn_today()
		)
	);
	$map = array();
	foreach ( (array) $rows as $row ) {
		$id = (int) $row->store_id;
		if ( ! isset( $map[ $id ] ) ) {
			$map[ $id ] = array(
				'pct'   => 0,
				'money' => array( '', 0 ),
				'ship'  => false,
				'count' => 0,
			);
		}
		++$map[ $id ]['count'];
		// 2.16.0: a code that did not go through in its last cart test never gives the store's "Up to X% off".
		if ( function_exists( 'dcn_test_failed' ) && dcn_test_failed( (string) $row->test ) ) {
			continue;
		}
		$title = html_entity_decode( $row->title, ENT_QUOTES, 'UTF-8' );
		$value = dcn_value_from_title( $title, dcn_normalise_type( (string) $row->type, (string) $row->code ) );
		if ( 'OFF' === $value[1] && dcn_second_item_offer( $title ) ) {
			continue; // 2.23.2: a second-item discount is not what one item saves.
		}
		if ( 'OFF' === $value[1] && preg_match( '/^(\d+)%$/', $value[0], $m ) ) {
			$map[ $id ]['pct'] = max( $map[ $id ]['pct'], (int) $m[1] );
		} elseif ( 'OFF' === $value[1] && preg_match( '/^UP TO (\d+)%$/', $value[0], $m ) && dcn_upto_counts( (string) $row->test, (string) $row->test_date ) ) {
			// 2.16.4: an "Up to X%" sale counts for the store's best saving only after a clean cart test (✅) in the last 7 days.
			$map[ $id ]['pct'] = max( $map[ $id ]['pct'], (int) $m[1] );
		} elseif ( 'OFF' === $value[1] && preg_match( '/^([CA]?\$|£|€)(\d+)$/u', $value[0], $m ) && (int) $m[2] > $map[ $id ]['money'][1] ) {
			$map[ $id ]['money'] = array( $m[1], (int) $m[2] );
		} elseif ( 'FREE' === $value[0] && 'SHIPPING' === $value[1] ) {
			$map[ $id ]['ship'] = true;
		}
	}
	return $map;
}

/**
 * 2.16.4: may an "Up to X%" sale give the store's best saving ("Up to X% off" in the title and tiles)?
 * Only when its last cart test is a plain ✅ (not ⚠ conditional or ➖ no better) and is at most 7 days old,
 * so an untested or narrow "up to" sale never becomes the headline figure.
 */
function dcn_upto_counts( $test, $test_date ) {
	if ( ! function_exists( 'dcn_test_days' ) || ! function_exists( 'dcn_within_days' ) || 'ok' !== $test ) {
		return false;
	}
	return dcn_within_days( $test_date, dcn_test_days() );
}

/** Load logos (and their sizes) of many stores in one go. */
function dcn_prime_store_logos( $store_ids ) {
	$store_ids = array_values( array_filter( array_map( 'intval', (array) $store_ids ) ) );
	if ( ! $store_ids ) {
		return;
	}
	_prime_post_caches( $store_ids, false, true );
	$thumbs = array_values( array_filter( array_map( 'get_post_thumbnail_id', $store_ids ) ) );
	if ( $thumbs ) {
		_prime_post_caches( $thumbs, false, true );
	}
}

/** Best saving of a store as a short label: "Up to 40% off", "Up to $15 off", "Free shipping", "3 offers". */
function dcn_store_best_label( $store_id ) {
	$all = dcn_all_store_savings();
	if ( empty( $all[ (int) $store_id ] ) ) {
		return '';
	}
	$row   = $all[ (int) $store_id ];
	$pct   = $row['pct'];
	$money = $row['money'];
	$ship  = $row['ship'];
	$offers = array_fill( 0, $row['count'], 0 );
	if ( $pct ) {
		return sprintf( 'Up to %d%% off', $pct );
	}
	if ( $money[1] ) {
		return sprintf( 'Up to %s%d off', $money[0], $money[1] );
	}
	if ( $ship ) {
		return 'Free shipping';
	}
	$n = count( $offers );
	return $n ? sprintf( _n( '%d offer', '%d offers', $n, 'dcenova-coupons' ), $n ) : '';
}

/**
 * 2.23.1: the offer behind the figure in the store page's title, so the description and the FAQ name the same saving.
 * Same rules as dcn_all_store_savings(): a code that failed its last cart test never counts, an "Up to X%" sale only
 * after a clean cart test, percent before money. No figure at all: the first offer of the page that did not fail.
 *
 * @param WP_Post[] $offers Active offers, in the order of the page (dcn_sort_store_offers()); the first wins a tie.
 * @return WP_Post|null
 */
function dcn_store_headline_offer( $offers ) {
	$first = null;
	$pct   = array( 0, null );
	$money = array( 0, null );
	foreach ( $offers as $offer ) {
		$test = (string) get_post_meta( $offer->ID, '_dcn_test_result', true );
		if ( function_exists( 'dcn_test_failed' ) && dcn_test_failed( $test ) ) {
			continue;
		}
		$first              = $first ? $first : $offer;
		list( $big, $small ) = dcn_offer_value( $offer );
		if ( 'OFF' !== $small || dcn_second_item_offer( html_entity_decode( get_the_title( $offer ), ENT_QUOTES, 'UTF-8' ) ) ) {
			continue;
		}
		if ( preg_match( '/^(UP TO )?(\d+)%$/', $big, $m ) ) {
			if ( '' !== $m[1] && ! dcn_upto_counts( $test, (string) get_post_meta( $offer->ID, '_dcn_test_date', true ) ) ) {
				continue;
			}
			if ( (int) $m[2] > $pct[0] ) {
				$pct = array( (int) $m[2], $offer );
			}
		} elseif ( preg_match( '/^(?:[CA]?\$|£|€)(\d+)$/u', $big, $m ) && (int) $m[1] > $money[0] ) {
			$money = array( (int) $m[1], $offer );
		}
	}
	return $pct[1] ?? $money[1] ?? $first;
}

/** 2.23.1: an offer's title for a sentence: no code in it ("Use code SAVE30 for 30% Off" -> "Use the code for 30% Off"). */
function dcn_offer_title_text( $offer ) {
	$title = trim( html_entity_decode( get_the_title( $offer ), ENT_QUOTES, 'UTF-8' ) );
	$code  = trim( (string) get_post_meta( $offer->ID, '_dcn_code', true ) );
	if ( '' !== $code ) {
		$q     = '["“”\'‘’]?' . preg_quote( $code, '/' ) . '(?![\p{L}\p{N}])["“”\'‘’]?';
		$title = preg_replace( '/\b(?:the\s+)?code\s*[–—:\-]*\s*' . $q . '/iu', 'the code', $title );
		$title = preg_replace( '/\b(use|enter|apply|with)\s+' . $q . '/iu', '$1 the code', $title );
	}
	return rtrim( $title, '. ' );
}

/** 2.23.1: the FAQ answer to "What is the best offer right now?"; '' when no offer can be named. */
function dcn_store_best_answer( $offers ) {
	$best = dcn_store_headline_offer( $offers );
	if ( ! $best ) {
		return '';
	}
	$answer = dcn_offer_title_text( $best ) . '.';
	$upto   = null;
	$own    = null;
	foreach ( $offers as $offer ) {
		if ( $offer->ID === $best->ID || ( function_exists( 'dcn_test_failed' ) && dcn_test_failed( (string) get_post_meta( $offer->ID, '_dcn_test_result', true ) ) ) ) {
			continue;
		}
		if ( ! $own && dcn_is_partner_code( $offer->ID ) ) {
			$own = $offer;
		}
		if ( ! $upto && 0 === strpos( dcn_offer_value( $offer )[0], 'UP TO ' ) ) {
			$upto = $offer;
		}
	}
	if ( $own && ! dcn_is_partner_code( $best->ID ) ) {
		$answer .= sprintf( ' With our own DCENOVA code: %s.', dcn_offer_title_text( $own ) );
	}
	if ( $upto ) {
		$answer .= sprintf( ' Also listed: %s (the saving depends on the item).', dcn_offer_title_text( $upto ) );
	}
	return $answer;
}

/** Is the store logo much wider than tall (e.g. a text logo)? */
function dcn_store_logo_is_wide( $store_id ) {
	$thumb = get_post_thumbnail_id( $store_id );
	$meta  = $thumb ? wp_get_attachment_metadata( $thumb ) : array();
	return ! empty( $meta['width'] ) && ! empty( $meta['height'] ) && $meta['width'] / $meta['height'] > 2.2;
}

/** Horizontal store card for the moving "Popular Stores" row: logo + name + best saving. */
function dcn_store_chip_html( $store ) {
	$label = dcn_store_best_label( $store->ID );
	$wide  = dcn_store_logo_is_wide( $store->ID );
	$brand = sanitize_hex_color( (string) get_post_meta( $store->ID, '_dcn_brand_color', true ) );
	return '<a class="dcn-chip' . ( $wide ? ' dcn-chip--wide' : '' ) . ( $brand ? ' dcn-chip--brand' : '' ) . '" href="' . esc_url( get_permalink( $store ) ) . '"' . ( $brand ? ' style="--dcn-brand:' . esc_attr( $brand ) . '"' : '' ) . '>'
		. '<span' . dcn_logo_box_attrs( $store->ID, 'dcn-chip__logo' ) . '>' . dcn_store_logo_html( $store->ID, 'medium' ) . '</span>'
		. '<span class="dcn-chip__text"><span class="dcn-chip__name">' . esc_html( $store->post_title ) . '</span>'
		. ( $label ? '<span class="dcn-chip__deal"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="7.5" r="1.4"/></svg>' . esc_html( $label ) . '</span>' : '' )
		. '</span></a>';
}

/** [dcenova_category_stores category="slug"] - store grid for a category (defaults to the current category page). */
add_shortcode( 'dcenova_category_stores', 'dcn_sc_category_stores' );
function dcn_sc_category_stores( $atts ) {
	$atts = shortcode_atts( array( 'category' => '' ), $atts, 'dcenova_category_stores' );
	$slug = $atts['category'] ? sanitize_title( $atts['category'] ) : ( is_tax( 'dcn_category' ) ? get_queried_object()->slug : '' );
	if ( ! $slug ) {
		return '';
	}
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'dcn_category',
					'field'    => 'slug',
					'terms'    => $slug,
				),
			),
		)
	);
	if ( ! $stores ) {
		return '<div class="dcn"><p class="dcn-empty">No stores in this category yet.</p></div>';
	}
	$html = '<div class="dcn"><div class="dcn-store-grid">';
	foreach ( $stores as $store ) {
		$html .= dcn_store_tile_html( $store );
	}
	return $html . '</div></div>';
}

/** [dcenova_featured_stores limit="8"] - logo grid of stores with the most offers. */
add_shortcode( 'dcenova_featured_stores', 'dcn_sc_featured_stores_cached' );
function dcn_sc_featured_stores_cached( $atts = array() ) {
	return dcn_cached( 'dcenova_featured_stores', $atts, function () use ( $atts ) {
		return dcn_sc_featured_stores( $atts );
	} );
}
function dcn_sc_featured_stores( $atts ) {
	$atts   = shortcode_atts(
		array(
			'limit'  => 12,
			'layout' => 'marquee', // marquee = row that scrolls by itself; grid = still grid
		),
		$atts,
		'dcenova_featured_stores'
	);
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		)
	);
	$adult  = dcn_adult_store_ids();
	$stores = array_values( array_filter( $stores, function ( $s ) use ( $adult ) { return ! in_array( (int) $s->ID, $adult, true ); } ) );
	usort(
		$stores,
		function ( $a, $b ) {
			return dcn_store_offer_count( $b->ID ) <=> dcn_store_offer_count( $a->ID );
		}
	);
	$stores = array_slice( $stores, 0, max( 1, (int) $atts['limit'] ) );
	if ( ! $stores ) {
		return '';
	}
	dcn_prime_store_logos( wp_list_pluck( $stores, 'ID' ) );
	$tiles = '';
	foreach ( $stores as $store ) {
		$tiles .= 'grid' === $atts['layout'] ? dcn_store_tile_html( $store ) : dcn_store_chip_html( $store );
	}
	if ( 'grid' === $atts['layout'] ) {
		return '<div class="dcn"><div class="dcn-store-grid dcn-store-grid--featured">' . $tiles . '</div></div>';
	}
	// The script copies the row so it can loop forever; without the script it is a row you can swipe.
	return '<div class="dcn"><div class="dcn-marquee" data-dcn-marquee aria-label="Popular stores"><div class="dcn-marquee__track"><div class="dcn-marquee__group">' . $tiles . '</div></div></div></div>';
}

/** [dcenova_categories] - category grid. */
add_shortcode( 'dcenova_categories', 'dcn_sc_categories' );
function dcn_sc_categories() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'dcn_category',
			'hide_empty' => false,
		)
	);
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$counts = dcn_category_store_counts();
	if ( array_filter( $counts ) ) {
		// Hide categories with no stores yet; they appear by themselves once a store is added.
		$terms = array_values(
			array_filter(
				$terms,
				function ( $term ) use ( $counts ) {
					return ! empty( $counts[ $term->term_id ] );
				}
			)
		);
	}
	$overview = function_exists( 'dcn_category_overview' ) ? dcn_category_overview() : array();
	$top      = array();
	foreach ( $overview as $data ) {
		$top = array_merge( $top, $data['top'] );
	}
	dcn_prime_store_logos( array_unique( $top ) );
	// 2.12.3: biggest categories first (most stores, then most offers), then A-Z.
	usort(
		$terms,
		function ( $a, $b ) use ( $overview, $counts ) {
			$sa = (int) ( $overview[ $a->term_id ]['stores'] ?? ( $counts[ $a->term_id ] ?? 0 ) );
			$sb = (int) ( $overview[ $b->term_id ]['stores'] ?? ( $counts[ $b->term_id ] ?? 0 ) );
			$oa = (int) ( $overview[ $a->term_id ]['offers'] ?? 0 );
			$ob = (int) ( $overview[ $b->term_id ]['offers'] ?? 0 );
			return array( $sb, $ob ) <=> array( $sa, $oa ) ?: strcasecmp( $a->name, $b->name );
		}
	);
	$html = '<div class="dcn"><div class="dcn-ccard-grid">';
	foreach ( $terms as $term ) {
		$html .= dcn_category_card_html( $term, $overview[ $term->term_id ] ?? array( 'stores' => $counts[ $term->term_id ] ?? 0 ) );
	}
	return $html . '</div></div>';
}

/** Published stores per category: [ term_id => count ], one query. */
function dcn_category_store_counts() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows   = $wpdb->get_results(
		"SELECT tt.term_id, COUNT(DISTINCT p.ID) AS total
		FROM {$wpdb->term_taxonomy} tt
		INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
		INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'dcn_store' AND p.post_status = 'publish'
		WHERE tt.taxonomy = 'dcn_category'
		GROUP BY tt.term_id"
	);
	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (int) $row->term_id ] = (int) $row->total;
	}
	return $counts;
}

/** [dcenova_trust_strip] - three short promises under the homepage search. */
add_shortcode( 'dcenova_trust_strip', 'dcn_sc_trust_strip' );
function dcn_sc_trust_strip() {
	$items = apply_filters( 'dcn_trust_items', array( 'Offers from official sources', 'Updated every day', 'Stores that ship worldwide' ) );
	$html  = '<div class="dcn"><ul class="dcn-trust-strip">';
	foreach ( $items as $item ) {
		$html .= '<li><span aria-hidden="true">&#10003;</span> ' . esc_html( $item ) . '</li>';
	}
	return $html . '</ul></div>';
}

/** [dcenova_how_it_works] - three steps. */
add_shortcode( 'dcenova_how_it_works', 'dcn_sc_how_it_works' );
function dcn_sc_how_it_works() {
	$steps = array(
		array( 'Find your store', 'Search or browse stores and categories to find the brand you want.' ),
		array( 'Grab the offer', 'Click "Get Code" to reveal and copy a code, or "Get Deal" to go straight to the sale.' ),
		array( 'Save at checkout', 'Paste the code at checkout on the store\'s website and enjoy the saving.' ),
	);
	$html = '<div class="dcn"><ol class="dcn-steps">';
	foreach ( $steps as $i => $step ) {
		$html .= '<li class="dcn-step"><span class="dcn-step__num">' . ( $i + 1 ) . '</span><h3 class="dcn-step__title">' . esc_html( $step[0] ) . '</h3><p>' . esc_html( $step[1] ) . '</p></li>';
	}
	return $html . '</ol></div>';
}

/** [dcenova_search] - store search box. */
add_shortcode( 'dcenova_search', 'dcn_sc_search' );
function dcn_sc_search( $atts ) {
	$atts  = shortcode_atts(
		array(
			'placeholder' => 'Search stores, e.g. Nike',
			'align'       => '',
		),
		$atts,
		'dcenova_search'
	);
	$class = 'center' === $atts['align'] ? 'dcn-search dcn-search--center' : 'dcn-search';
	return '<div class="dcn"><form class="' . esc_attr( $class ) . '" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '">'
		. '<label class="screen-reader-text" for="dcn-s">Search stores</label>'
		. '<input id="dcn-s" type="search" name="s" placeholder="' . esc_attr( $atts['placeholder'] ) . '" value="' . esc_attr( get_search_query() ) . '">'
		. '<input type="hidden" name="post_type" value="dcn_store">'
		. '<button type="submit" class="dcn-btn">Search</button></form></div>';
}

/* ---------- Store pages ---------- */

add_filter( 'the_content', 'dcn_store_page_content', 20 );
/* Classic themes, or a theme with its own store template: build the page inside the content. */
function dcn_store_page_content( $content ) {
	if ( ! empty( $GLOBALS['dcn_rendering_store'] ) || ! is_singular( 'dcn_store' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	return dcn_render_store_page( get_the_ID(), $content, false );
}

/** [dcenova_store_page] - used by the plugin's own store template (prints the H1 too). */
add_shortcode( 'dcenova_store_page', 'dcn_sc_store_page' );
function dcn_sc_store_page() {
	if ( ! is_singular( 'dcn_store' ) ) {
		return '';
	}
	$store_id                      = get_queried_object_id();
	$GLOBALS['dcn_rendering_store'] = true;
	$about                         = apply_filters( 'the_content', get_post_field( 'post_content', $store_id ) );
	$GLOBALS['dcn_rendering_store'] = false;
	return dcn_render_store_page( $store_id, $about, true );
}

/**
 * The store page: sidebar (logo, visit button, facts, numbers, similar stores) + offers.
 * Offers come first on phones, the sidebar moves below them.
 */
function dcn_render_store_page( $store_id, $about_html, $with_h1 ) {
	$name    = get_post_field( 'post_title', $store_id );
	$ships   = get_post_meta( $store_id, '_dcn_ships_to', true );
	$website = get_post_meta( $store_id, '_dcn_website', true );
	$host    = $website ? preg_replace( '#^www\.#', '', (string) wp_parse_url( $website, PHP_URL_HOST ) ) : '';
	$intro   = has_excerpt( $store_id ) ? get_the_excerpt( $store_id ) : '';
	$visit   = dcn_store_target_url( $store_id ) ? dcn_go_url( 's', $store_id ) : '';
	$active  = dcn_get_coupons(
		array(
			'store' => $store_id,
			'limit' => 200,
		)
	);
	$expired = dcn_get_coupons(
		array(
			'store'   => $store_id,
			'expired' => true,
			'limit'   => 10,
		)
	);
	$stats   = dcn_store_stats( $active );
	$terms   = get_the_terms( $store_id, 'dcn_category' );
	$terms   = $terms && ! is_wp_error( $terms ) ? $terms : array();

	$crumbs = array( array( 'Home', home_url( '/' ) ) );
	if ( $terms ) {
		$crumbs[] = array( $terms[0]->name, get_term_link( $terms[0] ) );
	} elseif ( get_page_by_path( 'stores' ) ) {
		$crumbs[] = array( 'Stores', home_url( '/stores/' ) );
	}
	$crumbs[] = array( $name, get_permalink( $store_id ) );

	$visit_attr = $visit ? dcn_action_attr( 'visit_store' ) . dcn_track_attr( 0, $store_id, $visit, array( 'label' => 'Visit ' . $name ) ) : '';
	$visit_btn  = $visit ? '<a class="dcn-btn dcn-btn--block" href="' . esc_url( $visit ) . '" target="_blank" rel="nofollow sponsored noopener"' . $visit_attr . '>Visit ' . esc_html( $name ) . ' &rarr;</a>' : '';

	/* ---- Main column ---- */
	$main  = '<div class="dcn-store-main" data-dcn-tabs-scope>';
	$main .= dcn_breadcrumbs_html( $crumbs );

	$main .= apply_filters( 'dcn_store_top', '', $store_id, $name );
	// Compact head: on phones it carries the logo and the visit button (the sidebar is lower down).
	$main .= '<div class="dcn-store-title">';
	$main .= '<div' . dcn_logo_box_attrs( $store_id, 'dcn-store-title__logo' ) . '>' . dcn_store_logo_html( $store_id, 'medium' ) . '</div>';
	$main .= '<div class="dcn-store-title__text">';
	if ( $with_h1 ) {
		$main .= '<h1 class="dcn-store-title__h1">' . esc_html( dcn_store_heading( $name ) ) . '</h1>';
	}
	$line = array( sprintf( _n( '%d active offer', '%d active offers', $stats['total'], 'dcenova-coupons' ), $stats['total'] ) );
	if ( $stats['codes'] ) {
		$line[] = sprintf( _n( '%d code', '%d codes', $stats['codes'], 'dcenova-coupons' ), $stats['codes'] );
	}
	if ( $stats['checked'] ) {
		$line[] = 'Updated ' . dcn_format_date( $stats['checked'] );
	}
	// 2.13: a store with no offer today gets no "0 active offers" label.
	if ( $stats['total'] ) {
		$main .= '<p class="dcn-store-title__line">' . esc_html( implode( ' · ', $line ) ) . '</p>';
	}
	$main .= '</div>';
	if ( $visit ) {
		// In a <div>, so WordPress does not wrap the link in a paragraph (which broke the phone layout).
		$main .= '<div class="dcn-store-title__cta"><a class="dcn-btn dcn-btn--outline dcn-store-title__visit" href="' . esc_url( $visit ) . '" target="_blank" rel="nofollow sponsored noopener"' . $visit_attr . '>Visit ' . esc_html( $name ) . ' &rarr;</a></div>';
	}
	$main .= '</div>';
	// 2.21.0: a short text in another language right under the store name (tab ĐOẠN NGÔN NGỮ KHÁC).
	$main .= apply_filters( 'dcn_store_after_title', '', $store_id, $name );

	if ( $stats['codes'] && $stats['codes'] < $stats['total'] ) {
		$main .= '<div class="dcn-tabs" role="group" aria-label="Filter offers">'
			. '<button type="button" class="dcn-tab is-active" data-filter="all" aria-pressed="true">All (' . (int) $stats['total'] . ')</button>'
			. '<button type="button" class="dcn-tab" data-filter="code" aria-pressed="false">Codes (' . (int) $stats['codes'] . ')</button>'
			. '<button type="button" class="dcn-tab" data-filter="deal" aria-pressed="false">Deals (' . (int) ( $stats['total'] - $stats['codes'] ) . ')</button>'
			. '</div>';
	}
	if ( $active ) {
		// 2.14.1: best offers first; the top 10 show, the rest open with "Show N more offers" (all stay in the page).
		$active = dcn_sort_store_offers( $active );
		$per    = (int) apply_filters( 'dcn_store_offers_shown', 10 );
		$list   = dcn_coupon_list_html( $active, false );
		if ( count( $active ) > $per ) {
			$left = count( $active ) - $per;
			$list = preg_replace( '/<div class="dcn-list"( data-dcn-geo-sort)?>/', '<div class="dcn-list"$1 id="dcn-store-offers" data-dcn-more="' . $per . '" data-dcn-more-all="1">', $list, 1 );
			$list = substr( $list, 0, -strlen( '</div>' ) ) . '<p class="dcn-more-wrap"><button type="button" class="dcn-btn dcn-btn--outline dcn-more" aria-controls="dcn-store-offers" aria-expanded="false"><span class="dcn-more__t">Show <b class="dcn-more__n">' . $left . '</b> more ' . _n( 'offer', 'offers', $left, 'dcenova-coupons' ) . '</span></button></p></div>';
		}
		$main .= $list;
	} else {
		// 2.13: no offer right now - no "no code" label, but useful next steps.
		$main .= '<div class="dcn-store-empty"><p class="dcn-store-empty__text">We check ' . esc_html( $name ) . ' every day and add new codes and deals here as soon as we find them.</p>'
			. ( $visit ? '<a class="dcn-btn" href="' . esc_url( $visit ) . '" target="_blank" rel="nofollow sponsored noopener"' . $visit_attr . '>Shop at ' . esc_html( $name ) . ' &rarr;</a>' : '' ) . '</div>';
		$alts = dcn_similar_stores( $store_id, 4 );
		if ( $alts ) {
			$main .= '<h2 class="dcn-section-title">Similar stores with active offers</h2><div class="dcn-store-grid dcn-store-grid--alts">';
			foreach ( $alts as $alt ) {
				$main .= dcn_store_tile_html( $alt );
			}
			$main .= '</div>';
		}
		if ( function_exists( 'dcn_sc_newsletter' ) ) {
			$main .= dcn_sc_newsletter(
				array(
					'title'   => 'Get new codes by email',
					'compact' => '1',
					'source'  => 'store-' . $store_id,
				)
			);
		}
	}

	if ( $expired ) {
		$main .= '<details class="dcn-expired-wrap"' . ( $active ? '' : ' open' ) . '><summary>' . esc_html( sprintf( _n( 'Show %d recently expired offer', 'Show %d recently expired offers', count( $expired ), 'dcenova-coupons' ), count( $expired ) ) ) . '</summary>'
			. '<p class="dcn-muted">These offers have ended, but some codes may still work.</p>'
			. dcn_coupon_list_html( $expired, false, '', true ) . '</details>';
	}
	$main .= apply_filters( 'dcn_store_after_offers', '', $store_id, $name );

	if ( $stats['codes'] ) {
		$main .= '<section class="dcn-howto"><h2 class="dcn-section-title">How to use a ' . esc_html( $name ) . ' promo code</h2><ol>'
			. '<li>Click <strong>Get Code</strong> on the offer you like to see the code, then click <strong>Copy</strong>.</li>'
			. '<li>Click <strong>Go to ' . esc_html( $name ) . '</strong>, add the items you want to your cart and go to checkout.</li>'
			. '<li>Paste the code into the "promo code" or "discount code" box and click Apply.</li>'
			. '</ol></section>';
	}

	if ( $intro || trim( wp_strip_all_tags( (string) $about_html ) ) ) {
		$main .= '<section class="dcn-store-about"><h2 class="dcn-section-title">About ' . esc_html( $name ) . '</h2>'
			. ( $intro ? '<p>' . esc_html( $intro ) . '</p>' : '' )
			. ( trim( wp_strip_all_tags( (string) $about_html ) ) ? $about_html : '' ) . '</section>';
	}

	$main .= apply_filters( 'dcn_store_before_faq', '', $store_id, $name );

	$faq = dcn_store_faq( $store_id, $name, $active, $stats, $ships );
	if ( $faq ) {
		$main .= '<section class="dcn-faq"><h2 class="dcn-section-title">' . esc_html( $name ) . ' FAQ</h2>';
		foreach ( $faq as $item ) {
			$main .= '<details class="dcn-faq__item"><summary>' . esc_html( $item[0] ) . '</summary><p>' . esc_html( $item[1] ) . '</p></details>';
		}
		$main .= '</section>';
	}

	$about_page = get_page_by_path( 'about' );
	$main      .= '<p class="dcn-trust">Offers on this page come from ' . esc_html( $name ) . "'s official website and partner networks. Last updated " . esc_html( $stats['checked'] ? dcn_format_date( $stats['checked'] ) : get_the_modified_date( 'M j, Y', $store_id ) ) . '.'
		. ( $about_page ? ' <a href="' . esc_url( get_permalink( $about_page ) ) . '">How we work</a>' : '' ) . '</p>';
	$main      .= '</div>';

	/* ---- Sidebar ---- */
	$side  = '<aside class="dcn-store-side">';
	$side .= '<div class="dcn-side-card dcn-side-card--store">';
	$side .= '<div' . dcn_logo_box_attrs( $store_id, 'dcn-side-logo' ) . '>' . dcn_store_logo_html( $store_id, 'medium', false ) . '</div>';
	$side .= $visit_btn;
	$facts = array();
	if ( $ships ) {
		$facts[] = array( 'Ships to', esc_html( $ships ) );
	}
	if ( $host ) {
		$facts[] = array( 'Website', esc_html( $host ) );
	}
	if ( $terms ) {
		$facts[] = array(
			'Category',
			implode(
				', ',
				array_map(
					function ( $t ) {
						return '<a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
					},
					$terms
				)
			),
		);
	}
	if ( $facts ) {
		$side .= '<dl class="dcn-side-facts">';
		foreach ( $facts as $fact ) {
			$side .= '<div><dt>' . esc_html( $fact[0] ) . '</dt><dd>' . $fact[1] . '</dd></div>';
		}
		$side .= '</dl>';
	}
	// 2.13: shipping countries read from the store's own website every week; the visitor's country line is filled in by the browser.
	if ( ! $ships && function_exists( 'dcn_ship_summary_html' ) && dcn_ship_summary_html( $store_id ) ) {
		$side .= '<div class="dcn-side-ship"><span class="dcn-side-ship__label">Ships to</span>' . dcn_ship_summary_html( $store_id )
			. '<span class="dcn-ship__you" data-dcn-shipnote' . dcn_ship_data_attrs( $store_id ) . ' hidden></span></div>';
	}
	$side .= '</div>';

	// 2.23.2: the summary box counts only offers that can be used: a code that failed its last cart test is left out.
	$glance = dcn_store_stats( dcn_usable_offers( $active ) );
	if ( $glance['total'] ) {
		$rows = array(
			array( 'Total offers', (string) $glance['total'] ),
			array( 'Coupon codes', (string) $glance['codes'] ),
			array( 'Deals', (string) ( $glance['total'] - $glance['codes'] ) ),
		);
		if ( $glance['best'] ) {
			$rows[] = array( 'Best discount', $glance['best'] );
		}
		$rows[] = array( 'Free shipping', $glance['free_shipping'] ? 'Yes' : 'No offer now' );
		$side  .= '<div class="dcn-side-card"><h2 class="dcn-side-title">' . esc_html( $name ) . ' at a glance</h2><dl class="dcn-side-stats">';
		foreach ( $rows as $row ) {
			$side .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( $row[1] ) . '</dd></div>';
		}
		$side .= '</dl></div>';
	}

	$similar = dcn_similar_stores( $store_id, 6 );
	if ( $similar ) {
		$side .= '<div class="dcn-side-card"><h2 class="dcn-side-title">Similar stores</h2><ul class="dcn-side-similar">';
		foreach ( $similar as $store ) {
			$count = dcn_store_offer_count( $store->ID );
			$side .= '<li><a href="' . esc_url( get_permalink( $store ) ) . '"><span class="dcn-side-similar__logo">' . dcn_store_logo_html( $store->ID, 'medium' ) . '</span><span class="dcn-side-similar__name">' . esc_html( $store->post_title ) . '</span><span class="dcn-side-similar__count">' . esc_html( sprintf( _n( '%d offer', '%d offers', $count, 'dcenova-coupons' ), $count ) ) . '</span></a></li>';
		}
		$side .= '</ul></div>';
	}
	$side .= '</aside>';

	$html  = '<div class="dcn dcn-store-layout">' . $main . $side . '</div>';
	$html .= dcn_json_ld( dcn_breadcrumb_schema( $crumbs ) );
	if ( $faq ) {
		$html .= dcn_json_ld(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => array_map(
					function ( $item ) {
						return array(
							'@type'          => 'Question',
							'name'           => $item[0],
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $item[1],
							),
						);
					},
					$faq
				),
			)
		);
	}
	return $html;
}

/** 2.23.2: the offers whose code did not fail its last cart test. */
function dcn_usable_offers( $offers ) {
	return array_values(
		array_filter(
			$offers,
			function ( $offer ) {
				return ! function_exists( 'dcn_test_failed' ) || ! dcn_test_failed( (string) get_post_meta( $offer->ID, '_dcn_test_result', true ) );
			}
		)
	);
}

/** Numbers for a store's active offers. */
function dcn_store_stats( $active ) {
	$stats = array(
		'total'         => count( $active ),
		'codes'         => 0,
		'free_shipping' => false,
		'signup'        => null,
		'trial'         => null,
		'best'          => '',
		'checked'       => '',
	);
	$best_pct   = 0;
	$best_money = array( '', 0 );
	foreach ( $active as $coupon ) {
		$type = dcn_coupon_type( $coupon->ID );
		if ( 'code' === $type ) {
			++$stats['codes'];
		}
		if ( 'free_shipping' === $type || preg_match( '/free (shipping|delivery)/i', $coupon->post_title ) ) {
			$stats['free_shipping'] = $stats['free_shipping'] ? $stats['free_shipping'] : $coupon;
		}
		if ( 'signup' === $type && ! $stats['signup'] ) {
			$stats['signup'] = $coupon;
		}
		if ( 'free_trial' === $type && ! $stats['trial'] ) {
			$stats['trial'] = $coupon;
		}
		list( $unit, $num ) = dcn_second_item_offer( html_entity_decode( get_the_title( $coupon ), ENT_QUOTES, 'UTF-8' ) ) ? array( '', 0 ) : dcn_offer_number( $coupon );
		if ( 'pct' === $unit && $num > $best_pct ) {
			$best_pct = $num;
		} elseif ( $unit && 'pct' !== $unit && $num > $best_money[1] ) {
			$best_money = array( $unit, $num );
		}
		$checked = get_post_meta( $coupon->ID, '_dcn_verified', true );
		if ( $checked && $checked > $stats['checked'] ) {
			$stats['checked'] = $checked;
		}
	}
	if ( $best_pct ) {
		$stats['best'] = $best_pct . '% off';
	} elseif ( $best_money[1] ) {
		$stats['best'] = $best_money[0] . $best_money[1] . ' off';
	}
	return $stats;
}

/**
 * FAQ built only from facts on the page, plus the store's own Q&A lines ("Question | Answer").
 *
 * @return array[] [question, answer]
 */
function dcn_store_faq( $store_id, $name, $active, $stats, $ships ) {
	$faq   = array();
	$month = gmdate( 'F Y', strtotime( dcn_today() ) );
	if ( $stats['total'] ) {
		$parts = array();
		if ( $stats['codes'] ) {
			$parts[] = sprintf( _n( '%d coupon code', '%d coupon codes', $stats['codes'], 'dcenova-coupons' ), $stats['codes'] );
		}
		if ( $stats['total'] - $stats['codes'] ) {
			$parts[] = sprintf( _n( '%d deal', '%d deals', $stats['total'] - $stats['codes'], 'dcenova-coupons' ), $stats['total'] - $stats['codes'] );
		}
		$faq[] = array(
			sprintf( 'How many %s coupons are available in %s?', $name, $month ),
			sprintf( 'There are %1$d active %2$s offers right now (%3$s).', $stats['total'], $name, implode( ' and ', $parts ) ) . ( $stats['checked'] ? ' They were last updated on ' . dcn_format_date( $stats['checked'] ) . '.' : '' ),
		);
		$best = dcn_store_best_answer( $active ); // 2.23.1: the same saving as the page's title
		if ( '' !== $best ) {
			$faq[] = array( sprintf( 'What is the best %s offer right now?', $name ), $best );
		}
	}
	if ( $stats['free_shipping'] ) {
		$faq[] = array(
			sprintf( 'Does %s offer free shipping?', $name ),
			'Yes. ' . html_entity_decode( get_the_title( $stats['free_shipping'] ), ENT_QUOTES, 'UTF-8' ) . '.',
		);
	}
	if ( $stats['signup'] ) {
		$faq[] = array(
			sprintf( 'Does %s have a sign-up or first-order discount?', $name ),
			'Yes. ' . html_entity_decode( get_the_title( $stats['signup'] ), ENT_QUOTES, 'UTF-8' ) . '.',
		);
	}
	if ( $stats['trial'] ) {
		$faq[] = array(
			sprintf( 'Does %s offer a free trial?', $name ),
			'Yes. ' . html_entity_decode( get_the_title( $stats['trial'] ), ENT_QUOTES, 'UTF-8' ) . '.',
		);
	}
	if ( $ships ) {
		$faq[] = array(
			sprintf( 'Where does %s ship to?', $name ),
			sprintf( '%1$s ships to: %2$s. Check the store\'s website for delivery times and costs to your country.', $name, $ships ),
		);
	}
	foreach ( preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $store_id, '_dcn_faq', true ) ) as $line ) {
		$pair = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 === count( $pair ) && '' !== $pair[0] && '' !== $pair[1] ) {
			$faq[] = $pair;
		}
	}
	return apply_filters( 'dcn_store_faq', $faq, $store_id );
}

/** Up to $limit other stores from the same categories, those with most offers first. */
function dcn_similar_stores( $store_id, $limit = 6 ) {
	$term_ids = wp_get_object_terms( $store_id, 'dcn_category', array( 'fields' => 'ids' ) );
	if ( ! $term_ids || is_wp_error( $term_ids ) ) {
		return array();
	}
	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 40,
			'post__not_in'   => array( $store_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'dcn_category',
					'field'    => 'term_id',
					'terms'    => $term_ids,
				),
			),
			'no_found_rows'  => true,
		)
	);
	// 2.13: only stores with something to use right now.
	$stores = array_values(
		array_filter(
			$stores,
			function ( $s ) {
				return dcn_store_offer_count( $s->ID ) > 0;
			}
		)
	);
	usort(
		$stores,
		function ( $a, $b ) {
			return dcn_store_offer_count( $b->ID ) <=> dcn_store_offer_count( $a->ID );
		}
	);
	return array_slice( $stores, 0, $limit );
}

function dcn_breadcrumbs_html( $crumbs ) {
	$links = array();
	$last  = count( $crumbs ) - 1;
	foreach ( $crumbs as $i => $crumb ) {
		$links[] = $i === $last ? '<span aria-current="page">' . esc_html( $crumb[0] ) . '</span>' : '<a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a>';
	}
	return '<nav class="dcn-breadcrumbs" aria-label="Breadcrumb">' . implode( ' <span aria-hidden="true">&rsaquo;</span> ', $links ) . '</nav>';
}

function dcn_breadcrumb_schema( $crumbs ) {
	$items = array();
	foreach ( array_values( $crumbs ) as $i => $crumb ) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $i + 1,
			'name'     => html_entity_decode( $crumb[0], ENT_QUOTES, 'UTF-8' ),
			'item'     => $crumb[1],
		);
	}
	return array(
		'@context'        => 'https://schema.org',
		'@type'           => 'BreadcrumbList',
		'itemListElement' => $items,
	);
}

function dcn_json_ld( $data ) {
	return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
}

/* Page heading: "Venalisa Coupons & Promo Codes" instead of just "Venalisa". */
add_filter( 'render_block_core/post-title', 'dcn_store_heading_block', 10, 2 );
function dcn_store_heading_block( $html, $block ) {
	if ( ! is_singular( 'dcn_store' ) ) {
		return $html;
	}
	$plain = esc_html( get_post_field( 'post_title', get_queried_object_id() ) );
	$title = get_the_title( get_queried_object_id() );
	$new   = dcn_store_heading( get_post_field( 'post_title', get_queried_object_id() ) );
	foreach ( array( $title, $plain ) as $needle ) {
		$pos = $needle ? strpos( $html, '>' . $needle . '<' ) : false;
		if ( false !== $pos ) {
			return substr_replace( $html, '>' . esc_html( $new ) . '<', $pos, strlen( $needle ) + 2 );
		}
	}
	return $html;
}

/* Classic themes. */
add_filter( 'the_title', 'dcn_store_heading_classic', 10, 2 );
function dcn_store_heading_classic( $title, $post_id = 0 ) {
	if ( ! wp_is_block_theme() && ! is_admin() && is_singular( 'dcn_store' ) && in_the_loop() && is_main_query() && (int) $post_id === get_queried_object_id() && ! doing_filter( 'wp_title' ) && ! doing_filter( 'document_title_parts' ) ) {
		return esc_html( dcn_store_heading( wp_specialchars_decode( $title ) ) );
	}
	return $title;
}

function dcn_store_heading( $name ) {
	return apply_filters( 'dcn_store_heading', sprintf( '%s Coupons & Promo Codes', $name ), $name );
}

/* The store logo is shown in our header; stop block/classic themes from printing it again as a big featured image. */
add_filter( 'post_thumbnail_html', 'dcn_hide_theme_store_thumbnail', 10, 2 );
function dcn_hide_theme_store_thumbnail( $html, $post_id ) {
	if ( empty( $GLOBALS['dcn_own_thumbnail'] ) && ! is_admin() && is_singular( 'dcn_store' ) && (int) $post_id === get_queried_object_id() ) {
		return '';
	}
	return $html;
}

/* ---------- Category pages: add the category's offers under the title ---------- */

/** Offers block for the current category page, printed once. */
function dcn_category_offers_html() {
	static $done = false;
	if ( $done || is_admin() || ! is_tax( 'dcn_category' ) ) {
		return '';
	}
	$done = true;
	$term = get_queried_object();
	$desc = term_description( $term->term_id, 'dcn_category' );
	return '<div class="dcn">'
		. ( $desc ? '<div class="dcn-cat-intro">' . wp_kses_post( $desc ) . '</div>' : '' )
		. '<h2 class="dcn-section-title">Latest ' . esc_html( $term->name ) . ' offers</h2></div>'
		. dcn_coupon_list_html( dcn_get_coupons( array( 'category' => $term->slug ) ) )
		. '<div class="dcn"><h2 class="dcn-section-title">' . esc_html( $term->name ) . ' stores</h2></div>';
}

/* Title "Sportswear" instead of "Store Category: Sportswear". */
add_filter( 'get_the_archive_title_prefix', 'dcn_category_title_prefix' );
function dcn_category_title_prefix( $prefix ) {
	return is_tax( 'dcn_category' ) ? '' : $prefix;
}

/* Block themes: right after the archive title. */
add_filter( 'render_block_core/query-title', 'dcn_category_offers_after_title', 10, 2 );
function dcn_category_offers_after_title( $html, $block ) {
	if ( is_tax( 'dcn_category' ) && 'archive' === ( $block['attrs']['type'] ?? '' ) ) {
		return $html . dcn_category_offers_html();
	}
	return $html;
}

/* The category description is already shown above the offers; don't repeat it. */
add_filter( 'render_block_core/term-description', 'dcn_hide_duplicate_term_description' );
function dcn_hide_duplicate_term_description( $html ) {
	return is_tax( 'dcn_category' ) ? '' : $html;
}

/* Classic themes: just before the list of stores. */
add_action( 'loop_start', 'dcn_category_offers_classic' );
function dcn_category_offers_classic( $query ) {
	if ( ! wp_is_block_theme() && $query->is_main_query() && is_tax( 'dcn_category' ) ) {
		echo dcn_category_offers_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
	}
}

/* Category pages list stores (A to Z), not coupons. */
add_action( 'pre_get_posts', 'dcn_category_query' );
function dcn_category_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( $query->is_tax( 'dcn_category' ) ) {
		$query->set( 'post_type', 'dcn_store' );
		$query->set( 'orderby', 'title' );
		$query->set( 'order', 'ASC' );
		$query->set( 'posts_per_page', 48 );
	}
}

/*
 * Block themes: clean templates for store and category pages (no author line,
 * dates or "keep reading" lists). A theme template with the same name wins.
 */
add_action( 'init', 'dcn_register_block_templates' );
function dcn_register_block_templates() {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	$width  = dcn_wide_width();
	$header = '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->';
	$footer = '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	$open   = '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"' . $width . '"}} --><main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)">';
	$close  = '</main><!-- /wp:group -->';
	$body   = '<!-- wp:post-content {"layout":{"type":"constrained","contentSize":"' . $width . '"}} /-->';

	register_block_template(
		'dcenova-coupons//single-dcn_store',
		array(
			'title'       => 'Single Store (DCENOVA)',
			'description' => 'Store page with its coupons and deals.',
			'post_types'  => array( 'dcn_store' ),
			'content'     => $header . $open . '<!-- wp:shortcode -->[dcenova_store_page]<!-- /wp:shortcode -->' . $close . $footer,
		)
	);
	register_block_template(
		'dcenova-coupons//search-dcn_store',
		array(
			'title'       => 'Store Search Results (DCENOVA)',
			'description' => 'Results of the store search box.',
			'content'     => $header . $open . '<!-- wp:shortcode -->[dcenova_search_hero]<!-- /wp:shortcode --><!-- wp:shortcode -->[dcenova_search_results]<!-- /wp:shortcode -->' . $close . $footer,
		)
	);
	register_block_template(
		'dcenova-coupons//taxonomy-dcn_category',
		array(
			'title'       => 'Store Category (DCENOVA)',
			'description' => 'Category page with its offers and stores.',
			'content'     => $header . $open . '<!-- wp:shortcode -->[dcenova_category_page]<!-- /wp:shortcode -->' . $close . $footer,
		)
	);
	register_block_template(
		'dcenova-coupons//dcenova-wide',
		array(
			'title'       => 'DCENOVA Wide',
			'description' => 'Wide page for store lists, coupons and deals.',
			'post_types'  => array( 'page' ),
			'content'     => $header . $open . '<!-- wp:post-title {"level":1} /-->' . $body . $close . $footer,
		)
	);
	register_block_template(
		'dcenova-coupons//dcenova-wide-no-title',
		array(
			'title'       => 'DCENOVA Wide (no title)',
			'description' => 'Wide page without the page title, for the homepage.',
			'post_types'  => array( 'page' ),
			'content'     => $header . '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"' . $width . '"}} --><main class="wp-block-group" style="padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)">' . $body . $close . $footer,
		)
	);
}

/** Content width of DCENOVA pages. */
function dcn_wide_width() {
	return apply_filters( 'dcn_wide_width', '1200px' );
}

/* ---------- Store search ---------- */

function dcn_is_store_search() {
	return is_search() && 'dcn_store' === get_query_var( 'post_type' );
}

/* Block themes: use the store-search template above. */
add_filter( 'search_template_hierarchy', 'dcn_search_template_hierarchy' );
function dcn_search_template_hierarchy( $templates ) {
	if ( dcn_is_store_search() ) {
		array_unshift( $templates, 'search-dcn_store' );
	}
	return $templates;
}

add_action( 'pre_get_posts', 'dcn_store_search_query' );
function dcn_store_search_query( $query ) {
	// 2.13: every site search (also a plain "/?s=" link) uses the store search page, which also lists categories and guides.
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() && '' === (string) $query->get( 'post_type' ) ) {
		$query->set( 'post_type', 'dcn_store' );
	}
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() && 'dcn_store' === $query->get( 'post_type' ) ) {
		$query->set( 'posts_per_page', 48 );
		$query->set( 'orderby', 'title' );
		$query->set( 'order', 'ASC' );
	}
}

/** [dcenova_search_results] - store tiles for the current store search. */
add_shortcode( 'dcenova_search_results', 'dcn_sc_search_results' );
function dcn_sc_search_results() {
	global $wp_query;
	if ( ! is_search() ) {
		return '';
	}
	$stores = array_filter(
		(array) $wp_query->posts,
		function ( $post ) {
			return 'dcn_store' === $post->post_type;
		}
	);
	$q      = get_search_query();
	$over   = function_exists( 'dcn_category_overview' ) ? dcn_category_overview() : array();
	$cats   = array_values(
		array_filter(
			dcn_search_categories( $q ),
			function ( $t ) use ( $over ) {
				return ! empty( $over[ $t->term_id ]['stores'] );
			}
		)
	);
	$guides = dcn_search_guides( $q );
	if ( ! $stores && ! $cats && ! $guides ) {
		return dcn_search_no_results_html( $q );
	}
	$html = '';
	if ( $stores ) {
		$html .= '<div class="dcn"><h2 class="dcn-section-title">Stores</h2><div class="dcn-store-grid" data-dcn-geo-sort>';
		foreach ( $stores as $store ) {
			$html .= dcn_store_tile_html( $store );
		}
		$html .= '</div></div>';
	}
	if ( $cats ) {
		$overview = dcn_category_overview();
		$html    .= '<div class="dcn"><h2 class="dcn-section-title">Categories</h2><div class="dcn-ccard-grid">';
		foreach ( $cats as $term ) {
			$html .= dcn_category_card_html( $term, $overview[ $term->term_id ] ?? array() );
		}
		$html .= '</div></div>';
		if ( ! $stores ) {
			// Stores of the first matching category, best savings first.
			$in = get_posts(
				array(
					'post_type'      => 'dcn_store',
					'post_status'    => 'publish',
					'posts_per_page' => 40,
					'tax_query'      => array( array( 'taxonomy' => 'dcn_category', 'field' => 'term_id', 'terms' => $cats[0]->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			$in = array_values( array_filter( $in, function ( $s ) { return dcn_store_offer_count( $s->ID ) > 0; } ) ); // phpcs:ignore
			if ( $in ) {
				$html .= '<div class="dcn"><h2 class="dcn-section-title">' . esc_html( $cats[0]->name ) . ' stores with offers</h2><div class="dcn-store-grid" data-dcn-geo-sort>';
				foreach ( array_slice( $in, 0, 12 ) as $store ) {
					$html .= dcn_store_tile_html( $store );
				}
				$html .= '</div></div>';
			}
		}
	}
	if ( $guides ) {
		$html .= '<div class="dcn dcn-guides"><h2 class="dcn-section-title">Shopping guides</h2><div class="dcn-guide-grid">';
		foreach ( $guides as $post ) {
			$thumb = function_exists( 'dcn_guide_thumb' ) ? dcn_guide_thumb( $post ) : '';
			$html .= '<a class="dcn-guide" href="' . esc_url( get_permalink( $post ) ) . '"><span class="dcn-guide__img">' . ( $thumb ? $thumb : '<span class="dcn-guide__ph" aria-hidden="true">' . dcn_category_icon( 'guides' ) . '</span>' ) . '</span><span class="dcn-guide__body"><span class="dcn-guide__title">' . esc_html( get_the_title( $post ) ) . '</span><span class="dcn-guide__date">' . esc_html( get_the_date( 'M j, Y', $post ) ) . '</span></span></a>';
		}
		$html .= '</div></div>';
	}
	return $html;
}

/* ---------- SEO titles and descriptions (skipped when an SEO plugin is active) ---------- */

function dcn_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

add_filter( 'document_title_parts', 'dcn_document_title' );
function dcn_document_title( $parts ) {
	if ( dcn_seo_plugin_active() ) {
		return $parts;
	}
	$month = gmdate( 'F Y' );
	if ( is_singular( 'dcn_store' ) ) {
		$parts['title'] = dcn_store_seo_title( single_post_title( '', false ), dcn_store_best_label( get_queried_object_id() ), $month, function_exists( 'dcn_store_title_mode' ) ? dcn_store_title_mode( get_queried_object_id() ) : 'codes' );
		unset( $parts['site'], $parts['tagline'] ); // 2.24.0: " – DCENOVA" made 73 titles too long; Google shows the site name by itself
	} elseif ( is_tax( 'dcn_category' ) ) {
		$parts['title'] = sprintf( '%s Coupons & Deals - %s', single_term_title( '', false ), $month );
	}
	return $parts;
}

/**
 * 2.16.0: the store page's title says "Promo Codes" (what shoppers type: "lacemade promo code").
 * "Lacemade Coupons & Promo Codes: Up to 50% off - December 2026"; when that is longer than 60 characters the month
 * goes first, then "& Promo Codes" (Google cuts long titles).
 * 2.24.0: the same 60 characters for a store without a "Up to" figure (the month goes first).
 * 2.23.0: a store with no code to type ($mode 'deals') says "Coupons & Deals" instead (owner, 15/12).
 */
function dcn_store_seo_title( $name, $best, $month, $mode = 'codes' ) {
	$name = trim( (string) $name );
	$what = 'deals' === $mode ? 'Deals' : 'Promo Codes';
	if ( ! preg_match( '/^Up to /', (string) $best ) ) {
		$tries = array(
			sprintf( '%1$s Coupons & %2$s - %3$s', $name, $what, $month ),
			sprintf( '%1$s Coupons & %2$s', $name, $what ),
			sprintf( '%1$s %2$s', $name, $what ),
		);
	} else {
		$tries = array(
			sprintf( '%1$s Coupons & %4$s: %2$s - %3$s', $name, $best, $month, $what ),
			sprintf( '%1$s Coupons & %4$s: %2$s', $name, $best, $month, $what ),
			sprintf( '%1$s %4$s: %2$s - %3$s', $name, $best, $month, $what ),
			sprintf( '%1$s %4$s: %2$s', $name, $best, $month, $what ),
		);
	}
	foreach ( $tries as $t ) {
		if ( strlen( html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ) <= 60 ) {
			return $t;
		}
	}
	return end( $tries );
}

/** 2.24.0: "3 coupons & deals"; a single offer is "1 coupon" or "1 deal" (119 pages said "1 coupons & deals"). */
function dcn_store_count_text( $count, $has_code ) {
	if ( 1 === (int) $count ) {
		return $has_code ? '1 coupon' : '1 deal';
	}
	return sprintf( '%d coupons & deals', $count );
}

add_action( 'wp_head', 'dcn_meta_description', 1 );
function dcn_meta_description() {
	if ( dcn_seo_plugin_active() ) {
		return;
	}
	$month = gmdate( 'F Y' );
	$desc  = '';
	if ( is_singular( 'dcn_store' ) ) {
		$store_id = get_queried_object_id();
		$name     = get_the_title( $store_id );
		// 2.23.1: the offer behind the title's figure (before: the newest offer, often another saving).
		$offers   = dcn_get_coupons(
			array(
				'store' => $store_id,
				'limit' => 200,
			)
		);
		$top      = dcn_store_headline_offer( dcn_sort_store_offers( $offers ) );
		$count    = dcn_store_offer_count( $store_id );
		$has_code = $offers && '' !== trim( (string) get_post_meta( $offers[0]->ID, '_dcn_code', true ) );
		$desc     = $count
			? sprintf( 'Save at %1$s with %2$s for %3$s.', $name, dcn_store_count_text( $count, $has_code ), $month )
			: sprintf( 'Coupons and deals for %1$s, updated for %2$s.', $name, $month );
		if ( $top ) {
			$desc .= ' Top offer: ' . dcn_offer_title_text( $top ) . '.';
		}
	} elseif ( is_tax( 'dcn_category' ) ) {
		$desc = sprintf( 'The latest %1$s coupon codes, deals and free shipping offers from top global stores, updated for %2$s.', single_term_title( '', false ), $month );
	} elseif ( is_front_page() ) {
		$desc = 'Shopping guides, coupon codes and deals from top global stores - buying tips, free shipping and sign-up offers, updated every day.'; // 2.15.5
	}
	if ( $desc ) {
		echo '<meta name="description" content="' . esc_attr( wp_strip_all_tags( html_entity_decode( $desc ) ) ) . '">' . "\n";
	}
}

/* Keep crawlers away from the redirect links. */
add_filter( 'robots_txt', 'dcn_robots_txt', 10, 2 );
function dcn_robots_txt( $output, $public ) {
	if ( $public ) {
		$output .= "Disallow: /go/\n";
	}
	return $output;
}

/**
 * 2.13: "Showing deals for [flag] United States first - change". Hidden until the browser knows the country
 * (Cloudflare's /cdn-cgi/trace, or the visitor's own choice saved in their browser). Nothing is hidden by it:
 * offers only change order. Only countries our offers are limited to are listed.
 */
function dcn_geo_bar_html() {
	$names = function_exists( 'dcn_region_code_names' ) ? dcn_region_code_names() : array();
	$opts  = '<option value="">All countries</option>';
	foreach ( $names as $code => $name ) {
		$opts .= '<option value="' . esc_attr( $code ) . '">' . esc_html( $name ) . '</option>';
	}
	return '<p class="dcn-geo" data-dcn-geo hidden><span class="dcn-geo__label">Showing deals for <span data-geo-flag></span> <b data-geo-name></b> first</span>'
		. ' <label class="dcn-geo__pick"><span class="screen-reader-text">Choose your country</span><span aria-hidden="true">&middot; change</span><select data-geo-select>' . $opts . '</select></label></p>';
}



/** Store categories whose name matches the search ("scooter" -> "E-bikes & Scooters", "ebike" too). */
function dcn_search_categories( $q ) {
	$norm = function ( $t ) {
		return preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( html_entity_decode( (string) $t ) ) ) );
	};
	$words = array_filter(
		array_map( $norm, preg_split( '/\s+/', (string) $q ) ),
		function ( $w ) {
			return strlen( $w ) >= 3;
		}
	);
	if ( ! $words ) {
		return array();
	}
	$terms = get_terms( array( 'taxonomy' => 'dcn_category', 'hide_empty' => true ) );
	$out   = array();
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$name = $norm( $term->name . ' ' . $term->slug );
		foreach ( $words as $w ) {
			$stem = preg_replace( '/(es|s)$/', '', $w );
			if ( false !== strpos( $name, $w ) || ( strlen( $stem ) >= 3 && false !== strpos( $name, $stem ) ) ) {
				$out[] = $term;
				break;
			}
		}
	}
	return array_slice( $out, 0, 4 );
}

/** Published guides matching the search (up to 3). */
function dcn_search_guides( $q ) {
	if ( strlen( trim( (string) $q ) ) < 3 || ! function_exists( 'dcn_guides_term_id' ) || ! dcn_guides_term_id() ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			's'              => $q,
			'posts_per_page' => 3,
			'cat'            => dcn_guides_term_id(),
		)
	);
}


/** 2.13: search results get the same dark header as the other pages (breadcrumb, title, search box). */
add_shortcode( 'dcenova_search_hero', 'dcn_sc_search_hero' );
function dcn_sc_search_hero() {
	$q = get_search_query();
	return '<div class="dcn dcn-band dcn-band--dark dcn-phero dcn-phero--search"><div class="dcn-band__inner">'
		. '<nav class="dcn-phero__crumbs" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a><span aria-hidden="true">/</span><span aria-current="page">Search</span></nav>'
		. '<h1 class="dcn-phero__title">Results for <span class="dcn-hl">&ldquo;' . esc_html( $q ) . '&rdquo;</span></h1>'
		. '<form class="dcn-phero__search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>'
		. '<input type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="Search stores or products" aria-label="Search stores or products"><input type="hidden" name="post_type" value="dcn_store"><button type="submit" class="dcn-btn">Search</button></form>'
		. '</div></div>';
}
