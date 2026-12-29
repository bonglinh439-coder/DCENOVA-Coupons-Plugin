<?php
/**
 * 2.11: pictures that make the site feel alive, taken automatically from each store's own website:
 * a banner (the picture the store uses when its homepage is shared) and up to 4 products with photo,
 * name and price (from the public Shopify product list most affiliate brands have).
 * Product links keep your referral code when the affiliate link carries it as ?ref=... .
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shopify currency on the store homepage, e.g. "USD" ('' when unknown). */
function dcn_store_currency( $html ) {
	if ( preg_match( '/property=["\']og:price:currency["\'][^>]*content=["\']([A-Z]{3})/i', $html, $m ) || preg_match( '/"currency"\s*:\s*\{\s*"active"\s*:\s*"([A-Z]{3})"/', $html, $m ) || preg_match( '/Shopify\.currency\s*=\s*\{"active":"([A-Z]{3})"/', $html, $m ) ) {
		return strtoupper( $m[1] );
	}
	return '';
}

function dcn_money( $amount, $currency ) {
	$sym = array(
		'USD' => '$',
		'EUR' => '€',
		'GBP' => '£',
		'AUD' => 'A$',
		'CAD' => 'C$',
		'INR' => '₹',
		'NZD' => 'NZ$',
		'SGD' => 'S$',
		'JPY' => '¥',
	);
	$amount = (float) $amount;
	$num    = floor( $amount ) == $amount ? number_format( $amount, 0 ) : number_format( $amount, 2 ); // phpcs:ignore
	if ( isset( $sym[ $currency ] ) ) {
		return $sym[ $currency ] . $num;
	}
	return trim( $num . ' ' . $currency );
}

/** Download an image into the media library (attached to the store), optionally trimmed like logos. */
function dcn_sideload_image( $url, $store_id, $title ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = dcn_download_url( $url, 15 );
	if ( is_wp_error( $tmp ) ) {
		return 0;
	}
	$mime  = wp_get_image_mime( $tmp );
	$types = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
		'image/gif'  => 'gif',
	);
	if ( ! isset( $types[ $mime ] ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	$id = media_handle_sideload(
		array(
			'name'     => sanitize_title( $title ) . '.' . $types[ $mime ],
			'tmp_name' => $tmp,
		),
		$store_id,
		$title
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	return (int) $id;
}

/** Product page URL that still carries the referral (only when the affiliate link uses ?ref= style parameters). */
function dcn_product_link( $store_id, $product_url ) {
	$aff   = (string) get_post_meta( $store_id, '_dcn_affiliate_url', true );
	$query = (string) wp_parse_url( $aff, PHP_URL_QUERY );
	parse_str( $query, $params );
	$keep     = array();
	$referral = false;
	foreach ( (array) $params as $k => $v ) {
		if ( ! is_scalar( $v ) ) {
			continue; // 2.14.0: "ref[]=..." would stop the page with a PHP error.
		}
		$key = strtolower( (string) $k );
		if ( in_array( $key, dcn_affiliate_query_keys(), true ) && '' !== (string) $v ) {
			$keep[ $k ] = (string) $v;
			$referral   = true;
		} elseif ( in_array( $key, array( 'utm_source', 'utm_medium', 'utm_campaign' ), true ) ) {
			$keep[ $k ] = (string) $v; // carried along, but UTM tags alone are not a referral.
		}
	}
	$aff_host = preg_replace( '#^www\.#', '', (string) wp_parse_url( $aff, PHP_URL_HOST ) );
	$pr_host  = preg_replace( '#^www\.#', '', (string) wp_parse_url( $product_url, PHP_URL_HOST ) );
	if ( $referral && $aff_host === $pr_host ) {
		return add_query_arg( array_map( 'rawurlencode', $keep ), $product_url );
	}
	// Path-style links (Social Snowball, Shopify Collabs...) set the referral on the store's own page.
	return '';
}

/**
 * Fetch banner + products for one store. Returns a short text for the admin notice.
 */
function dcn_fetch_store_media( $store_id ) {
	update_post_meta( $store_id, '_dcn_media_checked', dcn_today() );
	if ( dcn_is_adult_store( $store_id ) ) {
		return 'adult store - logo only'; // 2.13.5: no banners or product pictures for adult stores
	}
	$website = dcn_clean_url( get_post_meta( $store_id, '_dcn_website', true ) );
	if ( ! $website ) {
		return 'no website';
	}
	$html = dcn_fetch_home_html( $website );
	$name = get_the_title( $store_id );
	$got  = array();

	// Banner: the picture the store shares (og:image), when it is a wide picture.
	if ( $html && ! get_post_meta( $store_id, '_dcn_banner_id', true ) && preg_match( '/<meta[^>]+property=["\']og:image(?::secure_url)?["\'][^>]*content=["\']([^"\']+)/i', $html, $m ) ) {
		$url = dcn_absolute_url( html_entity_decode( $m[1] ), $website );
		$id  = $url ? dcn_sideload_image( $url, $store_id, $name . ' banner' ) : 0;
		if ( $id ) {
			$meta = wp_get_attachment_metadata( $id );
			if ( ! empty( $meta['width'] ) && $meta['width'] >= 600 && $meta['width'] / max( 1, $meta['height'] ) >= 1.3 ) {
				update_post_meta( $store_id, '_dcn_banner_id', $id );
				$got[] = 'banner';
			} else {
				wp_delete_attachment( $id, true ); // square or tiny: not a banner
			}
		}
	}

	// Products: Shopify's public product list.
	if ( ! get_post_meta( $store_id, '_dcn_products', true ) ) {
		$base = untrailingslashit( preg_replace( '#^(https?://[^/]+).*$#', '$1', $website ) );
		$res  = wp_safe_remote_get(
			$base . '/products.json?limit=24',
			array(
				'timeout'    => 10,
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
			)
		);
		$data = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! empty( $data['products'] ) && is_array( $data['products'] ) ) {
			$currency = dcn_store_currency( (string) $html );
			$items    = array();
			foreach ( $data['products'] as $p ) {
				if ( count( $items ) >= 4 ) {
					break;
				}
				$img   = $p['images'][0]['src'] ?? '';
				$price = $p['variants'][0]['price'] ?? '';
				$avail = false;
				foreach ( (array) ( $p['variants'] ?? array() ) as $v ) {
					if ( ! isset( $v['available'] ) || $v['available'] ) {
						$avail = true;
						break;
					}
				}
				$title = trim( wp_strip_all_tags( (string) ( $p['title'] ?? '' ) ) );
				if ( ! $img || '' === $title || ! $avail || ! empty( $p['tags'] ) && preg_match( '/gift ?card|shipping ?protection|insurance/i', is_array( $p['tags'] ) ? implode( ',', $p['tags'] ) : (string) $p['tags'] ) || preg_match( '/gift ?card|shipping protection|route|insurance/i', $title ) ) {
					continue;
				}
				$img = add_query_arg( 'width', 600, preg_replace( '/\?.*$/', '', $img ) );
				$id  = dcn_sideload_image( $img, $store_id, $name . ' - ' . $title );
				if ( ! $id ) {
					continue;
				}
				$compare = (float) ( $p['variants'][0]['compare_at_price'] ?? 0 );
				$items[] = array(
					'title'   => $title,
					'url'     => $base . '/products/' . rawurlencode( (string) ( $p['handle'] ?? '' ) ),
					'price'   => '' !== $price ? dcn_money( $price, $currency ) : '',
					'was'     => $compare > (float) $price ? dcn_money( $compare, $currency ) : '',
					'image'   => $id,
				);
			}
			if ( $items ) {
				update_post_meta( $store_id, '_dcn_products', $items );
				update_post_meta( $store_id, '_dcn_products_checked', dcn_today() );
				if ( $currency ) {
					update_post_meta( $store_id, '_dcn_currency', $currency );
				}
				$got[] = count( $items ) . ' products';
			}
		}
	}
	if ( $got ) {
		dcn_bump_cache_version();
	}
	return $got ? implode( ' + ', $got ) : 'nothing found';
}

/* Fill in pictures by themselves, two stores per admin page load, until every store has been looked at once. */
add_action( 'admin_init', 'dcn_auto_store_media' );
function dcn_auto_store_media() {
	if ( wp_doing_ajax() || ! current_user_can( 'upload_files' ) || get_transient( 'dcn_media_lock' ) || get_transient( 'dcn_queue_' . get_current_user_id() ) || get_option( 'dcn_media_done' ) === dcn_today() ) {
		return;
	}
	set_transient( 'dcn_media_lock', 1, 30 );
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 2,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_media_checked', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	if ( ! $ids ) {
		update_option( 'dcn_media_done', dcn_today(), false );
		return;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 90 );
	}
	foreach ( $ids as $id ) {
		dcn_fetch_store_media( $id );
	}
}

/* Bulk action on Stores: get (again) banner + products now. */
add_filter( 'bulk_actions-edit-dcn_store', 'dcn_media_bulk_action' );
function dcn_media_bulk_action( $actions ) {
	$actions['dcn_fetch_media'] = 'Get banner & products from website';
	return $actions;
}
add_filter( 'handle_bulk_actions-edit-dcn_store', 'dcn_handle_media_bulk', 10, 3 );
function dcn_handle_media_bulk( $redirect, $action, $ids ) {
	if ( 'dcn_fetch_media' !== $action ) {
		return $redirect;
	}
	foreach ( (array) $ids as $id ) {
		if ( current_user_can( 'edit_post', $id ) ) {
			delete_post_meta( $id, '_dcn_products' );
			delete_post_meta( $id, '_dcn_banner_id' );
		}
	}
	if ( dcn_queue_start( 'media', $ids ) ) {
		return admin_url( 'edit.php?post_type=dcn_store&dcn_queue=1' );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 180 );
	}
	$done = array();
	foreach ( array_slice( (array) $ids, 0, 6 ) as $id ) {
		if ( current_user_can( 'edit_post', $id ) ) {
			delete_post_meta( $id, '_dcn_products' );
			delete_post_meta( $id, '_dcn_banner_id' );
			$done[] = get_the_title( $id ) . ': ' . dcn_fetch_store_media( $id );
		}
	}
	return add_query_arg( 'dcn_media_done', rawurlencode( implode( '; ', $done ) ), $redirect );
}
add_action( 'admin_notices', 'dcn_media_notice' );
function dcn_media_notice() {
	if ( isset( $_GET['dcn_media_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( 'Pictures: ' . sanitize_text_field( rawurldecode( wp_unslash( $_GET['dcn_media_done'] ) ) ) ) . ' (up to 6 stores at a time).</p></div>'; // phpcs:ignore
	}
}

/* ---------- Showing them ---------- */

/** Product cards HTML for one store. */
function dcn_store_products_html( $store_id, $limit = 4, $with_store = false ) {
	// 2.13: only products whose price was checked in the last day or two (see daily.php).
	$items = array_slice( dcn_fresh_products( $store_id ), 0, $limit );
	$out   = '';
	foreach ( $items as $it ) {
		$img = wp_get_attachment_image( (int) $it['image'], 'medium', false, array( 'loading' => 'lazy', 'alt' => $it['title'] ) );
		$img = dcn_light_img( $img, (int) $it['image'], true ); // 2.25.0
		if ( ! $img ) {
			continue;
		}
		$deep = dcn_product_link( $store_id, $it['url'] );
		$href = $deep ? $deep : ( dcn_store_target_url( $store_id ) ? dcn_go_url( 's', $store_id ) : $it['url'] );
		// 2.14.0: the button says where it really goes - the product, or the store when we can only link the store.
		$cta  = $deep || $href === $it['url'] ? 'Shop now &rarr;' : 'Shop at ' . esc_html( get_the_title( $store_id ) ) . ' &rarr;';
		$kind = dcn_classify_product_link( $store_id, $href );
		$out .= '<a class="dcn-prod" href="' . esc_url( $href ) . '" target="_blank" rel="nofollow sponsored noopener"' . dcn_action_attr( 'product' ) . dcn_track_attr( 0, $store_id, $href, array( 'link_kind' => $kind[0], 'target_source' => $kind[1], 'destination_domain' => dcn_destination_domain( $store_id, $href ), 'label' => $deep || $href === $it['url'] ? 'Shop now' : 'Shop at store' ) ) . '>'
			. '<span class="dcn-prod__img">' . $img . ( $it['was'] ? '<span class="dcn-prod__sale">Sale</span>' : '' ) . '</span>'
			. '<span class="dcn-prod__body">' . ( $with_store ? '<span class="dcn-prod__store">' . esc_html( get_the_title( $store_id ) ) . '</span>' : '' )
			. '<span class="dcn-prod__title">' . esc_html( $it['title'] ) . '</span>'
			. '<span class="dcn-prod__price">' . ( $it['price'] ? '<b>' . esc_html( $it['price'] ) . '</b>' : '' ) . ( $it['was'] ? '<s>' . esc_html( $it['was'] ) . '</s>' : '' ) . '</span>'
			. '<span class="dcn-prod__cta">' . $cta . '</span></span></a>';
	}
	return $out;
}

/* Store page: banner at the top, products after the offers. */
add_filter( 'dcn_store_top', 'dcn_store_banner_html', 10, 3 );
function dcn_store_banner_html( $html, $store_id, $name ) {
	$id = (int) get_post_meta( $store_id, '_dcn_banner_id', true );
	if ( ! $id ) {
		return $html;
	}
	$img = wp_get_attachment_image( $id, 'large', false, array( 'alt' => $name, 'fetchpriority' => 'high' ) );
	return $img ? $html . '<div class="dcn-store-banner">' . $img . '</div>' : $html;
}
add_filter( 'dcn_store_after_offers', 'dcn_store_products_section', 5, 3 );
function dcn_store_products_section( $html, $store_id, $name ) {
	$cards = dcn_store_products_html( $store_id, 4 );
	if ( '' === $cards ) {
		return $html;
	}
	return $html . '<section class="dcn-prods"><h2 class="dcn-section-title">Popular at ' . esc_html( $name ) . '</h2><div class="dcn-prod-grid">' . $cards . '</div>'
		. '<p class="dcn-prods__note">' . dcn_prices_checked_note( array( $store_id ) ) . ' Prices are set by the store and may change. Use the code above at checkout.</p></section>';
}

/** [dcenova_products limit="8" title="Trending Products"] - homepage strip: one product from each of the busiest stores. */
add_shortcode( 'dcenova_products', 'dcn_sc_products' );
function dcn_sc_products( $atts ) {
	$atts = shortcode_atts(
		array(
			'limit' => 8,
			'title' => 'Trending Products',
		),
		$atts,
		'dcenova_products'
	);
	return dcn_cached(
		'dcenova_products',
		$atts,
		function () use ( $atts ) {
			$ids = get_posts(
				array(
					'post_type'      => 'dcn_store',
					'post_status'    => 'publish',
					'posts_per_page' => 60,
					'fields'         => 'ids',
					'meta_query'     => array( array( 'key' => '_dcn_products', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			$ids = array_values( array_diff( array_map( 'intval', $ids ), dcn_adult_store_ids() ) );
			if ( ! $ids ) {
				return '';
			}
			// Busiest stores first (real clicks), then a daily shuffle so the row changes.
			usort(
				$ids,
				function ( $a, $b ) {
					$ca = (int) get_post_meta( $a, '_dcn_clicks', true );
					$cb = (int) get_post_meta( $b, '_dcn_clicks', true );
					return $cb <=> $ca ?: ( crc32( dcn_today() . $a ) <=> crc32( dcn_today() . $b ) );
				}
			);
			$cards = '';
			$n     = 0;
			$used  = array();
			foreach ( $ids as $sid ) {
				$card = dcn_store_products_html( $sid, 1, true );
				if ( $card ) {
					$cards .= $card;
					$used[] = $sid;
					if ( ++$n >= (int) $atts['limit'] ) {
						break;
					}
				}
			}
			if ( $n < 3 ) {
				return '';
			}
			return '<div class="dcn dcn-prods dcn-prods--home dcn-anim"><h2 class="wp-block-heading dcn-home-h">' . dcn_band_title( $atts['title'] ) . '</h2><div class="dcn-prod-row">' . $cards . '</div>'
				. '<p class="dcn-prods__note">' . dcn_prices_checked_note( $used ) . ' Prices are set by each store and may change.</p></div>';
		}
	);
}


/** "Prices checked Nov 20." - the oldest check date of the stores shown (all are today or yesterday). */
function dcn_prices_checked_note( $store_ids ) {
	$dates = array_filter(
		array_map(
			function ( $id ) {
				return (string) get_post_meta( $id, '_dcn_products_checked', true );
			},
			(array) $store_ids
		)
	);
	return $dates ? 'Prices checked ' . esc_html( dcn_format_date( min( $dates ) ) ) . '.' : '';
}
