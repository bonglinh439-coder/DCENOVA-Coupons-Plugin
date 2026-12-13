<?php
/**
 * Store logos: find a store's logo on its official website and save it as the store logo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The store homepage HTML (one request per page load). */
function dcn_fetch_home_html( $website ) {
	static $cache = array();
	$website = dcn_clean_url( $website );
	if ( ! $website ) {
		return '';
	}
	if ( isset( $cache[ $website ] ) ) {
		return $cache[ $website ];
	}
	$response = wp_safe_remote_get(
		$website,
		array(
			'timeout'             => 8,
			'redirection'         => 5,
			'limit_response_size' => 3 * MB_IN_BYTES,
			'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
		)
	);
	$html = ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) ? '' : (string) wp_remote_retrieve_body( $response );
	$cache[ $website ] = $html;
	return $html;
}

/** Best logo image URL on the store's homepage, or ''. */
function dcn_find_logo_url( $website ) {
	$all = dcn_find_logo_candidates( $website );
	return $all ? $all[0] : '';
}

/**
 * Look at the store's homepage and list possible logo image URLs, best first.
 * Order: structured-data logo, an <img> marked as logo, apple-touch-icon, the largest icon.
 */
function dcn_find_logo_candidates( $website ) {
	$website = dcn_clean_url( $website );
	if ( ! $website ) {
		return array();
	}
	$html = dcn_fetch_home_html( $website );
	if ( '' === $html ) {
		return array();
	}

	$candidates = array();

	// 1. Structured data: "logo": "https://..." (Organization / Store).
	if ( preg_match_all( '#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $m ) ) {
		foreach ( $m[1] as $json ) {
			$data = json_decode( html_entity_decode( trim( $json ) ), true );
			$logo = is_array( $data ) ? dcn_find_json_logo( $data ) : '';
			if ( $logo ) {
				$candidates[] = $logo;
				break;
			}
		}
	}

	// 2. An <img> whose class / id / alt / src mentions "logo".
	// 2.13.5: a logo that names the store comes first; one whose alt text names something else
	// (a partner badge such as "AT&T logo", a payment logo) comes last.
	if ( preg_match_all( '#<img\b[^>]*>#i', $html, $m ) ) {
		$host  = strtolower( preg_replace( '#^(www|shop|store|us|uk|eu)\.#', '', (string) wp_parse_url( $website, PHP_URL_HOST ) ) );
		$token = preg_replace( '/[^a-z0-9]/', '', (string) strtok( $host, '.' ) );
		$tags  = array();
		foreach ( $m[0] as $i => $tag ) {
			if ( ! preg_match( '/logo/i', $tag ) ) {
				continue;
			}
			$flat = preg_replace( '/[^a-z0-9]/', '', strtolower( $tag ) );
			$alt  = strtolower( trim( dcn_tag_attr( $tag, 'alt' ) ) );
			$alt0 = preg_replace( '/[^a-z0-9]/', '', $alt );
			if ( $token && strlen( $token ) >= 3 && str_contains( $flat, $token ) ) {
				$rank = 0;
			} elseif ( '' !== $alt0 && ! preg_match( '/^(logo|sitelogo|storelogo|brandlogo|headerlogo|home|homepage)$/', $alt0 ) ) {
				$rank = 2;
			} else {
				$rank = 1;
			}
			$tags[] = array( $rank, $i, $tag );
		}
		usort(
			$tags,
			function ( $a, $b ) {
				return $a[0] <=> $b[0] ?: $a[1] <=> $b[1];
			}
		);
		foreach ( wp_list_pluck( $tags, 2 ) as $tag ) {
			$src = dcn_tag_attr( $tag, 'src' );
			if ( ! $src || str_starts_with( $src, 'data:' ) ) {
				$src = dcn_tag_attr( $tag, 'data-src' );
			}
			$srcset = dcn_tag_attr( $tag, 'srcset' );
			if ( ! $srcset ) {
				$srcset = dcn_tag_attr( $tag, 'data-srcset' );
			}
			if ( $srcset ) {
				// Use the largest file in srcset - sharper when shown big.
				$best_w = 0;
				foreach ( explode( ',', $srcset ) as $part ) {
					$bits = preg_split( '/\s+/', trim( $part ) );
					$w    = isset( $bits[1] ) ? (int) $bits[1] : 0;
					if ( ! empty( $bits[0] ) && ! str_starts_with( $bits[0], 'data:' ) && $w >= $best_w ) {
						$best_w = $w;
						$src    = $bits[0];
					}
				}
			}
			if ( $src && ! preg_match( '#\.svg(\?|$)#i', $src ) && ! str_starts_with( $src, 'data:' ) ) {
				$candidates[] = $src;
				break;
			}
		}
	}

	// 3 & 4. Icons in <link> tags: apple-touch-icon first, then the largest icon.
	if ( preg_match_all( '#<link\b[^>]*>#i', $html, $m ) ) {
		$apple = '';
		$best  = '';
		$size  = 0;
		foreach ( $m[0] as $tag ) {
			$rel  = strtolower( dcn_tag_attr( $tag, 'rel' ) );
			$href = dcn_tag_attr( $tag, 'href' );
			if ( ! $href || ! str_contains( $rel, 'icon' ) || preg_match( '#\.(svg|ico)(\?|$)#i', $href ) ) {
				continue;
			}
			if ( str_contains( $rel, 'apple-touch-icon' ) ) {
				$apple = $apple ? $apple : $href;
				continue;
			}
			$s = preg_match( '/(\d+)x\d+/', dcn_tag_attr( $tag, 'sizes' ), $sm ) ? (int) $sm[1] : 16;
			if ( $s > $size ) {
				$size = $s;
				$best = $href;
			}
		}
		if ( $apple ) {
			$candidates[] = $apple;
		}
		if ( $best ) {
			$candidates[] = $best;
		}
	}

	$urls = array();
	foreach ( $candidates as $url ) {
		$url = dcn_absolute_url( html_entity_decode( $url ), $website );
		if ( $url ) {
			$urls[] = dcn_upsize_cdn_image( $url );
		}
	}
	return array_values( array_unique( $urls ) );
}

function dcn_find_json_logo( $data ) {
	foreach ( $data as $key => $value ) {
		if ( 'logo' === $key ) {
			if ( is_string( $value ) && $value ) {
				return $value;
			}
			if ( is_array( $value ) && ! empty( $value['url'] ) && is_string( $value['url'] ) ) {
				return $value['url'];
			}
		}
		if ( is_array( $value ) ) {
			$found = dcn_find_json_logo( $value );
			if ( $found ) {
				return $found;
			}
		}
	}
	return '';
}

function dcn_tag_attr( $tag, $name ) {
	if ( ! preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $tag, $m ) ) {
		return '';
	}
	foreach ( array( 1, 2, 3 ) as $i ) {
		if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
			return trim( $m[ $i ] );
		}
	}
	return '';
}

function dcn_absolute_url( $url, $base ) {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	if ( str_starts_with( $url, '//' ) ) {
		return 'https:' . $url;
	}
	if ( preg_match( '#^https?://#i', $url ) ) {
		return $url;
	}
	$parts = wp_parse_url( $base );
	if ( empty( $parts['host'] ) ) {
		return '';
	}
	$root = ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	if ( str_starts_with( $url, '/' ) ) {
		return $root . $url;
	}
	$path = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';
	return $root . $path . $url;
}

/** Shopify-style CDN images accept width/height: ask for a sharper version. */
function dcn_upsize_cdn_image( $url ) {
	if ( preg_match( '#(cdn\.shopify\.com|/cdn/shop/)#', $url ) ) {
		$url = remove_query_arg( array( 'height', 'crop' ), $url );
		$url = add_query_arg( 'width', 400, $url );
	}
	return $url;
}

/**
 * Give a store a logo (and its brand colour).
 * Downloads the candidates, prefers a colour logo over a black-and-white one, and saves
 * the brand colour from the website (theme colour, CSS accent colour) or from the logo itself.
 *
 * @param bool $force Replace a logo the store already has.
 * @return true|WP_Error
 */
function dcn_fetch_store_logo( $store_id, $logo_url = '', $force = false ) {
	$website = get_post_meta( $store_id, '_dcn_website', true );
	if ( has_post_thumbnail( $store_id ) && ! $force ) {
		if ( ! get_post_meta( $store_id, '_dcn_brand_color', true ) ) {
			dcn_detect_brand_color( $store_id );
		}
		return true;
	}
	$logo_url   = dcn_clean_url( $logo_url );
	$candidates = $logo_url ? array( $logo_url ) : dcn_find_logo_candidates( $website );
	if ( ! $candidates ) {
		if ( has_post_thumbnail( $store_id ) ) {
			dcn_detect_brand_color( $store_id );
			return true;
		}
		return dcn_logo_icon_fallback( $store_id, $website, new WP_Error( 'no_logo', 'No logo found on the website.' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';

	// Download up to 5 candidates and look at each one.
	$files = array();
	$last  = null;
	foreach ( array_slice( $candidates, 0, 5 ) as $i => $url ) {
		$tmp = dcn_download_url( $url, 12 );
		if ( is_wp_error( $tmp ) ) {
			$last = $tmp;
			continue;
		}
		$mime = wp_get_image_mime( $tmp );
		if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
			wp_delete_file( $tmp );
			$last = new WP_Error( 'bad_type', 'The logo is not a PNG, JPG, GIF or WebP image.' );
			continue;
		}
		if ( dcn_trim_logo_file( $tmp, $mime ) && 'image/gif' === $mime ) {
			$mime = 'image/png';
		}
		$dims    = @getimagesize( $tmp ); // phpcs:ignore
		$files[] = array(
			'tmp'   => $tmp,
			'mime'  => $mime,
			'order' => $i,
			'info'  => dcn_image_colour_info( $tmp ),
			'side'  => $dims ? min( (int) $dims[0], (int) $dims[1] ) : 0,
		);
	}
	if ( ! $files ) {
		return dcn_logo_icon_fallback( $store_id, $website, $last ? $last : new WP_Error( 'no_logo', 'No logo found on the website.' ) );
	}

	$chosen = dcn_pick_logo( $files );
	$result = dcn_sideload_logo_file( $store_id, $chosen['tmp'], $chosen['mime'] );
	if ( true === $result ) {
		update_post_meta( $store_id, '_dcn_logo_auto', 1 );
	}
	foreach ( $files as $file ) {
		if ( $file['tmp'] !== $chosen['tmp'] ) {
			wp_delete_file( $file['tmp'] );
		}
	}
	if ( true !== $result ) {
		return $result;
	}
	update_post_meta( $store_id, '_dcn_logo_bg', $chosen['info']['bg'] );

	// Brand colour: website first, then the colours found in the logos.
	if ( ! get_post_meta( $store_id, '_dcn_brand_color_manual', true ) ) {
		// Order: the theme colour the website declares, the logo's own colour, then the site's accent colour.
		$colour = dcn_site_brand_color( $website, 'meta' );
		if ( ! $colour ) {
			foreach ( array_merge( array( $chosen ), $files ) as $file ) {
				if ( $file['info']['colour'] ) {
					$colour = $file['info']['colour'];
					break;
				}
			}
		}
		if ( ! $colour ) {
			$colour = dcn_site_brand_color( $website, 'css' );
		}
		update_post_meta( $store_id, '_dcn_brand_color', $colour );
	}
	return true;
}

/**
 * 2.14.1: last automatic try when the website blocks robots (most big brands): the store's own site icon,
 * fetched in a large size from Google's public favicon service. Kept only when it is a real icon (at least 96 px,
 * Google answers a tiny grey globe for unknown sites) - otherwise the store keeps its letter and is listed as NO LOGO.
 *
 * @param WP_Error $err Error to return when this does not work either.
 */
function dcn_logo_icon_fallback( $store_id, $website, $err ) {
	$host = wp_parse_url( (string) $website, PHP_URL_HOST );
	if ( ! $host || ! apply_filters( 'dcn_logo_icon_fallback', true, $store_id ) ) {
		return $err;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = download_url( 'https://www.google.com/s2/favicons?sz=256&domain=' . rawurlencode( preg_replace( '/^www\./', '', $host ) ), 12 );
	if ( is_wp_error( $tmp ) ) {
		return $err;
	}
	$mime = wp_get_image_mime( $tmp );
	$dims = @getimagesize( $tmp ); // phpcs:ignore
	if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) || ! $dims || min( (int) $dims[0], (int) $dims[1] ) < 96 ) {
		wp_delete_file( $tmp );
		return $err;
	}
	$info   = dcn_image_colour_info( $tmp );
	$result = dcn_sideload_logo_file( $store_id, $tmp, $mime );
	if ( true !== $result ) {
		return $err;
	}
	update_post_meta( $store_id, '_dcn_logo_auto', 1 );
	update_post_meta( $store_id, '_dcn_logo_src', 'site-icon' );
	update_post_meta( $store_id, '_dcn_logo_bg', $info['bg'] );
	if ( ! get_post_meta( $store_id, '_dcn_brand_color_manual', true ) && ! get_post_meta( $store_id, '_dcn_brand_color', true ) && ! empty( $info['colour'] ) ) {
		update_post_meta( $store_id, '_dcn_brand_color', $info['colour'] );
	}
	return true;
}

/**
 * Choose the logo: the first (main) logo, unless it is black-and-white and another
 * candidate of a decent size is in colour.
 */
function dcn_pick_logo( $files ) {
	$usable = array_values(
		array_filter(
			$files,
			function ( $f ) {
				return $f['info']['min_side'] >= 64 || ! $f['info']['ok'];
			}
		)
	);
	if ( ! $usable ) {
		$usable = $files;
	}
	$main = $usable[0];
	// The main logo is small (would look blurry when shown big): take a clearly larger one in colour.
	if ( isset( $main['side'] ) && $main['side'] < 160 ) {
		foreach ( $usable as $f ) {
			if ( ! empty( $f['side'] ) && $f['side'] >= max( 160, $main['side'] * 1.6 ) && ( ! $main['info']['ok'] || ! $f['info']['ok'] || $f['info']['score'] >= $main['info']['score'] - 0.05 ) ) {
				return $f;
			}
		}
	}
	if ( $main['info']['ok'] && $main['info']['score'] < 0.08 ) {
		$best = null;
		foreach ( $usable as $f ) {
			if ( $f['info']['ok'] && $f['info']['score'] >= 0.15 && ( ! $best || $f['info']['score'] > $best['info']['score'] ) ) {
				$best = $f;
			}
		}
		if ( $best ) {
			return $best;
		}
	}
	return $main;
}

/**
 * Colour facts about an image file (needs the GD extension; without it, everything is "unknown").
 *
 * @return array{ok:bool,score:float,colour:string,bg:string,min_side:int}
 */
function dcn_image_colour_info( $path ) {
	$info = array(
		'ok'       => false,
		'score'    => 0.0,
		'colour'   => '',
		'bg'       => '',
		'min_side' => 0,
	);
	if ( ! function_exists( 'imagecreatefromstring' ) || ! is_readable( $path ) ) {
		return $info;
	}
	$img = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
	if ( ! $img ) {
		return $info;
	}
	$w                = imagesx( $img );
	$h                = imagesy( $img );
	$info['min_side'] = min( $w, $h );
	$n                = 48;
	$small            = imagecreatetruecolor( $n, $n );
	imagealphablending( $small, false );
	imagesavealpha( $small, true );
	imagefill( $small, 0, 0, imagecolorallocatealpha( $small, 0, 0, 0, 127 ) );
	imagecopyresampled( $small, $img, 0, 0, 0, 0, $n, $n, $w, $h );

	$opaque  = 0;
	$colour  = 0;
	$visible = 0;
	$bright  = 0;
	$pale    = 0;
	$black   = 0;
	$buckets = array();
	for ( $y = 0; $y < $n; $y++ ) {
		for ( $x = 0; $x < $n; $x++ ) {
			$c = imagecolorat( $small, $x, $y );
			$a = ( $c >> 24 ) & 0x7F;
			if ( $a > 100 ) {
				continue;
			}
			$r   = ( $c >> 16 ) & 0xFF;
			$g   = ( $c >> 8 ) & 0xFF;
			$b   = $c & 0xFF;
			$max = max( $r, $g, $b );
			$min = min( $r, $g, $b );
			++$visible;
			if ( $min > 185 ) {
				++$bright;
			}
			// 2.13.5: pale (hard to see on white) and near-black parts, to judge see-through logos better.
			if ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b > 175 ) {
				++$pale;
			}
			if ( $max < 80 ) {
				++$black;
			}
			if ( $max > 242 && $min > 230 ) {
				continue; // White background does not count.
			}
			++$opaque;
			$sat = $max ? ( $max - $min ) / $max : 0;
			if ( $sat > 0.35 && $max > 60 ) {
				++$colour;
				$hue = dcn_hue( $r, $g, $b );
				$key = (int) floor( $hue / 30 );
				if ( ! isset( $buckets[ $key ] ) ) {
					$buckets[ $key ] = array( 0, 0, 0, 0 );
				}
				$buckets[ $key ][0] += $r;
				$buckets[ $key ][1] += $g;
				$buckets[ $key ][2] += $b;
				++$buckets[ $key ][3];
			}
		}
	}
	// Corners tell whether the logo sits on a white box, on transparency, or on a colour.
	$corners = array( imagecolorat( $small, 0, 0 ), imagecolorat( $small, $n - 1, 0 ), imagecolorat( $small, 0, $n - 1 ), imagecolorat( $small, $n - 1, $n - 1 ) );
	$clear   = 0;
	$white   = 0;
	foreach ( $corners as $c ) {
		if ( ( ( $c >> 24 ) & 0x7F ) > 100 ) {
			++$clear;
		} elseif ( min( ( $c >> 16 ) & 0xFF, ( $c >> 8 ) & 0xFF, $c & 0xFF ) > 235 ) {
			++$white;
		}
	}
	$info['bg'] = $clear >= 3 ? 'transparent' : ( $white >= 3 ? 'white' : 'filled' );
	// 2.11.1: white (or very pale) logo on a see-through background - it needs a dark box to be seen.
	// 2.13: a little looser - anti-aliased edges and small coloured parts no longer hide a white logo.
	// 2.13.5: also a see-through logo with a large pale part (white word next to a coloured one) and almost no black.
	if ( 'transparent' === $info['bg'] && $visible && ( $bright / $visible >= 0.45 || ( $pale / $visible >= 0.30 && $black / $visible < 0.12 ) ) ) {
		$info['bg'] = 'light';
	}
	imagedestroy( $small );
	imagedestroy( $img );

	$info['ok']    = true;
	$info['score'] = $opaque ? $colour / $opaque : 0.0;
	if ( $buckets && $colour >= 8 ) {
		uasort(
			$buckets,
			function ( $p, $q ) {
				return $q[3] <=> $p[3];
			}
		);
		$top            = reset( $buckets );
		$info['colour'] = sprintf( '#%02x%02x%02x', (int) round( $top[0] / $top[3] ), (int) round( $top[1] / $top[3] ), (int) round( $top[2] / $top[3] ) );
	}
	return $info;
}

function dcn_hue( $r, $g, $b ) {
	$r  /= 255;
	$g  /= 255;
	$b  /= 255;
	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	$d   = $max - $min;
	if ( ! $d ) {
		return 0;
	}
	if ( $max === $r ) {
		$h = fmod( ( $g - $b ) / $d, 6 );
	} elseif ( $max === $g ) {
		$h = ( $b - $r ) / $d + 2;
	} else {
		$h = ( $r - $g ) / $d + 4;
	}
	$h *= 60;
	return $h < 0 ? $h + 360 : $h;
}

/** "#aabbcc" for a colour that is clearly a colour (not white, black or grey), else ''. */
function dcn_vivid_hex( $value ) {
	$value = trim( strtolower( (string) $value ) );
	if ( preg_match( '/^#?([0-9a-f]{3})$/', $value, $m ) ) {
		$value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	} elseif ( preg_match( '/^(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})$/', $value, $m ) ) {
		$value = sprintf( '#%02x%02x%02x', min( 255, $m[1] ), min( 255, $m[2] ), min( 255, $m[3] ) );
	} elseif ( preg_match( '/^#?([0-9a-f]{6})$/', $value, $m ) ) {
		$value = '#' . $m[1];
	} else {
		return '';
	}
	$r   = hexdec( substr( $value, 1, 2 ) );
	$g   = hexdec( substr( $value, 3, 2 ) );
	$b   = hexdec( substr( $value, 5, 2 ) );
	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	return ( $max > 60 && $max ? ( $max - $min ) / $max : 0 ) > 0.3 ? $value : '';
}

/** Brand colour declared by the store website: theme-color, then common CSS accent variables. */
function dcn_site_brand_color( $website, $source = 'meta' ) {
	$html = dcn_fetch_home_html( $website );
	if ( '' === $html ) {
		return '';
	}
	if ( 'meta' === $source && preg_match_all( '#<meta\b[^>]*>#i', $html, $m ) ) {
		foreach ( $m[0] as $tag ) {
			if ( 'theme-color' === strtolower( dcn_tag_attr( $tag, 'name' ) ) ) {
				$hex = dcn_vivid_hex( dcn_tag_attr( $tag, 'content' ) );
				if ( $hex ) {
					return $hex;
				}
			}
		}
	}
	if ( 'css' === $source && preg_match_all( '/--(?:color-(?:base-)?(?:accent|primary|button|brand)[\w-]*|(?:primary|brand|accent)-colou?r)\s*:\s*([^;}{]+)/i', $html, $m ) ) {
		foreach ( $m[1] as $value ) {
			$hex = dcn_vivid_hex( trim( $value ) );
			if ( $hex ) {
				return $hex;
			}
		}
	}
	return '';
}

/** Brand colour for a store that already has a logo (website first, then the logo file). */
function dcn_detect_brand_color( $store_id ) {
	if ( get_post_meta( $store_id, '_dcn_brand_color_manual', true ) ) {
		return;
	}
	$website = get_post_meta( $store_id, '_dcn_website', true );
	$colour  = dcn_site_brand_color( $website, 'meta' );
	$file    = get_attached_file( get_post_thumbnail_id( $store_id ) );
	if ( $file ) {
		$info = dcn_image_colour_info( $file );
		update_post_meta( $store_id, '_dcn_logo_bg', $info['bg'] );
		if ( ! $colour ) {
			$colour = $info['colour'];
		}
	}
	if ( ! $colour ) {
		$colour = dcn_site_brand_color( $website, 'css' );
	}
	update_post_meta( $store_id, '_dcn_brand_color', $colour );
}

/** Download one image and set it as the store logo (kept for the CSV logo column and old code). */
function dcn_sideload_logo( $store_id, $url ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = dcn_download_url( $url, 12 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$mime = wp_get_image_mime( $tmp );
	if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'bad_type', 'The logo is not a PNG, JPG, GIF or WebP image.' );
	}
	return dcn_sideload_logo_file( $store_id, $tmp, $mime );
}

/** Save a downloaded image file as the store logo. */
function dcn_sideload_logo_file( $store_id, $tmp, $mime ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$types = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);
	if ( dcn_trim_logo_file( $tmp, $mime ) && 'image/gif' === $mime ) {
		$mime = 'image/png'; // trimmed GIFs are saved as PNG
	}
	$name  = sanitize_title( get_post_field( 'post_title', $store_id ) );
	$file  = array(
		'name'     => ( $name ? $name : 'store' ) . '-logo.' . $types[ $mime ],
		'tmp_name' => $tmp,
	);
	$attachment_id = media_handle_sideload( $file, $store_id, get_post_field( 'post_title', $store_id ) . ' logo' );
	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $tmp );
		return $attachment_id;
	}
	set_post_thumbnail( $store_id, $attachment_id );
	update_post_meta( $store_id, '_dcn_logo_trimmed', 1 );
	return true;
}

/**
 * Cut away the empty border around a logo (white, single-colour or transparent), so the logo fills its box.
 * Keeps a small margin. Returns true when the file was changed.
 */
function dcn_trim_logo_file( $path, $mime ) {
	if ( ! function_exists( 'imagecreatefromstring' ) || ! is_readable( $path ) ) {
		return false;
	}
	$img = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore
	if ( ! $img ) {
		return false;
	}
	$w = imagesx( $img );
	$h = imagesy( $img );
	if ( $w < 16 || $h < 16 || $w * $h > 4000000 ) {
		imagedestroy( $img );
		return false;
	}
	if ( ! imageistruecolor( $img ) ) {
		imagepalettetotruecolor( $img );
	}
	$bg   = imagecolorat( $img, 0, 0 );
	$bga  = ( $bg >> 24 ) & 0x7F;
	$bgr  = ( $bg >> 16 ) & 0xFF;
	$bgg  = ( $bg >> 8 ) & 0xFF;
	$bgb  = $bg & 0xFF;
	$is_content = function ( $x, $y ) use ( $img, $bga, $bgr, $bgg, $bgb ) {
		$c = imagecolorat( $img, $x, $y );
		$a = ( $c >> 24 ) & 0x7F;
		if ( $bga > 100 ) {
			return $a < 100; // transparent background: anything visible counts
		}
		if ( $a > 100 ) {
			return false;
		}
		return abs( ( ( $c >> 16 ) & 0xFF ) - $bgr ) + abs( ( ( $c >> 8 ) & 0xFF ) - $bgg ) + abs( ( $c & 0xFF ) - $bgb ) > 36;
	};
	$step = max( 1, (int) floor( max( $w, $h ) / 600 ) );
	$top  = null;
	$bottom = 0;
	$left = $w;
	$right = 0;
	for ( $y = 0; $y < $h; $y += $step ) {
		for ( $x = 0; $x < $w; $x += $step ) {
			if ( $is_content( $x, $y ) ) {
				if ( null === $top ) {
					$top = $y;
				}
				$bottom = $y;
				$left   = min( $left, $x );
				$right  = max( $right, $x );
			}
		}
	}
	if ( null === $top ) {
		imagedestroy( $img );
		return false;
	}
	$cw = $right - $left + 1;
	$ch = $bottom - $top + 1;
	if ( $cw * $ch > 0.9 * $w * $h ) {
		imagedestroy( $img ); // already tight
		return false;
	}
	$pad    = max( 1, (int) round( max( $cw, $ch ) * 0.015 ) );
	$left   = max( 0, $left - $pad );
	$top    = max( 0, $top - $pad );
	$right  = min( $w - 1, $right + $pad + $step );
	$bottom = min( $h - 1, $bottom + $pad + $step );
	$out    = imagecreatetruecolor( $right - $left + 1, $bottom - $top + 1 );
	imagealphablending( $out, false );
	imagesavealpha( $out, true );
	imagecopy( $out, $img, 0, 0, $left, $top, $right - $left + 1, $bottom - $top + 1 );
	if ( 'image/jpeg' === $mime ) {
		$ok = imagejpeg( $out, $path, 92 );
	} elseif ( 'image/webp' === $mime && function_exists( 'imagewebp' ) ) {
		$ok = imagewebp( $out, $path, 92 );
	} else {
		$ok = imagepng( $out, $path, 6 );
	}
	imagedestroy( $img );
	imagedestroy( $out );
	return (bool) $ok;
}

/** Trim the logo a store already has (bulk action). */
function dcn_trim_store_logo( $store_id ) {
	$thumb = get_post_thumbnail_id( $store_id );
	$file  = $thumb ? get_attached_file( $thumb ) : '';
	if ( ! $file || ! file_exists( $file ) ) {
		return false;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$mime = wp_get_image_mime( $file );
	if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
		return false;
	}
	$tmp = wp_tempnam( basename( $file ) );
	if ( ! $tmp || ! copy( $file, $tmp ) ) {
		return false;
	}
	update_post_meta( $store_id, '_dcn_logo_trimmed', 1 );
	if ( ! dcn_trim_logo_file( $tmp, $mime ) ) {
		wp_delete_file( $tmp );
		return false;
	}
	return true === dcn_sideload_logo_file( $store_id, $tmp, 'image/gif' === $mime ? 'image/png' : $mime );
}

/* Logos already on the site get the empty border trimmed by themselves, a few per admin page load. */
add_action( 'admin_init', 'dcn_auto_trim_logos' );
function dcn_auto_trim_logos() {
	if ( wp_doing_ajax() || ! current_user_can( 'upload_files' ) || get_option( 'dcn_logos_trim_done' ) || get_transient( 'dcn_trim_lock' ) ) {
		return;
	}
	set_transient( 'dcn_trim_lock', 1, 20 );
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'any',
			'posts_per_page' => 6,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ),
				array( 'key' => '_dcn_logo_trimmed', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	if ( ! $ids ) {
		update_option( 'dcn_logos_trim_done', 1, false );
		return;
	}
	foreach ( $ids as $id ) {
		if ( ! dcn_trim_store_logo( $id ) ) {
			update_post_meta( $id, '_dcn_logo_trimmed', 1 );
		}
		dcn_maybe_sharper_logo( $id );
	}
	dcn_bump_cache_version();
}

/** A logo smaller than 160px looks blurry when shown big: look once on the store's website for a larger one. */
function dcn_maybe_sharper_logo( $store_id ) {
	if ( get_post_meta( $store_id, '_dcn_logo_upsized', true ) || ! get_post_meta( $store_id, '_dcn_website', true ) ) {
		return;
	}
	update_post_meta( $store_id, '_dcn_logo_upsized', 1 );
	$meta = wp_get_attachment_metadata( get_post_thumbnail_id( $store_id ) );
	$side = ! empty( $meta['width'] ) ? min( (int) $meta['width'], (int) $meta['height'] ) : 0;
	if ( ! $side || $side >= 160 ) {
		return;
	}
	$old_thumb = get_post_thumbnail_id( $store_id );
	$bg        = get_post_meta( $store_id, '_dcn_logo_bg', true );
	$colour    = get_post_meta( $store_id, '_dcn_brand_color', true );
	$result    = dcn_fetch_store_logo( $store_id, '', true );
	$new       = wp_get_attachment_metadata( get_post_thumbnail_id( $store_id ) );
	$new_side  = ! empty( $new['width'] ) ? min( (int) $new['width'], (int) $new['height'] ) : 0;
	if ( true !== $result || $new_side < $side * 1.3 ) {
		// Not sharper: keep the old logo and colours.
		set_post_thumbnail( $store_id, $old_thumb );
		update_post_meta( $store_id, '_dcn_logo_bg', $bg );
		update_post_meta( $store_id, '_dcn_brand_color', $colour );
	}
}

/* ---------- Stores list: bulk action "Fetch logos" ---------- */

add_filter( 'bulk_actions-edit-dcn_store', 'dcn_logo_bulk_action' );
function dcn_logo_bulk_action( $actions ) {
	$actions['dcn_fetch_logos']   = 'Fetch logo from website';
	$actions['dcn_refresh_logos'] = 'Find colour logo & brand colour';
	$actions['dcn_trim_logos']    = 'Make logo fill its box (trim empty border)';
	return $actions;
}

add_filter( 'handle_bulk_actions-edit-dcn_store', 'dcn_handle_logo_bulk_action', 10, 3 );
function dcn_handle_logo_bulk_action( $redirect, $action, $ids ) {
	if ( 'dcn_trim_logos' === $action ) {
		$n = 0;
		foreach ( array_slice( (array) $ids, 0, 40 ) as $id ) {
			if ( current_user_can( 'edit_post', $id ) && dcn_trim_store_logo( $id ) ) {
				++$n;
			}
		}
		dcn_bump_cache_version();
		return add_query_arg( 'dcn_logos_trimmed', $n, $redirect );
	}
	if ( ! in_array( $action, array( 'dcn_fetch_logos', 'dcn_refresh_logos' ), true ) ) {
		return $redirect;
	}
	$force = 'dcn_refresh_logos' === $action;
	// 2.11.1: one click - the page carries on by itself until all selected stores are done.
	if ( dcn_queue_start( $force ? 'logo_force' : 'logo', $ids ) ) {
		return admin_url( 'edit.php?post_type=dcn_store&dcn_queue=1' );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 120 );
	}
	$done    = 0;
	$failed  = array();
	$tried   = 0;
	$per_run = (int) apply_filters( 'dcn_logos_per_run', 8 );
	$later   = 0;
	$had     = 0;
	foreach ( $ids as $id ) {
		if ( ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		if ( has_post_thumbnail( $id ) && ! $force ) {
			++$had;
			if ( ! get_post_meta( $id, '_dcn_brand_color', true ) && $tried < $per_run ) {
				++$tried;
				dcn_detect_brand_color( $id );
			}
			continue;
		}
		if ( $tried >= $per_run ) {
			++$later;
			continue;
		}
		++$tried;
		$result = dcn_fetch_store_logo( $id, '', $force );
		if ( true === $result ) {
			++$done;
		} else {
			$failed[] = get_the_title( $id );
		}
	}
	return add_query_arg(
		array(
			'dcn_logos_done'   => $done,
			'dcn_logos_had'    => $had,
			'dcn_logos_later'  => $later,
			'dcn_logos_failed' => rawurlencode( implode( ', ', $failed ) ),
		),
		$redirect
	);
}

add_action( 'admin_notices', 'dcn_logo_bulk_notice' );
function dcn_logo_bulk_notice() {
	// phpcs:disable WordPress.Security.NonceVerification -- display only.
	if ( isset( $_GET['dcn_logos_trimmed'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( 'Logos trimmed: %d. Logos that were already tight were left as they are.', absint( $_GET['dcn_logos_trimmed'] ) ) ) . '</p></div>';
		return;
	}
	if ( ! isset( $_GET['dcn_logos_done'] ) ) {
		return;
	}
	$done   = absint( $_GET['dcn_logos_done'] );
	$had    = absint( $_GET['dcn_logos_had'] ?? 0 );
	$later  = absint( $_GET['dcn_logos_later'] ?? 0 );
	$failed = sanitize_text_field( rawurldecode( wp_unslash( $_GET['dcn_logos_failed'] ?? '' ) ) );
	// phpcs:enable
	echo '<div class="notice notice-' . ( $failed || $later ? 'warning' : 'success' ) . ' is-dismissible"><p>';
	echo esc_html( sprintf( 'Logos checked: %d.', $done ) );
	if ( $had ) {
		echo ' ' . esc_html( sprintf( '%d already had a logo.', $had ) );
	}
	if ( $later ) {
		echo ' ' . esc_html( sprintf( '%d more still to do - run the same action again (a few are done each time so the page does not time out).', $later ) );
	}
	if ( $failed ) {
		echo ' ' . esc_html( 'No logo found for: ' . $failed . '. Add these by hand (Store logo box on the right of the store page).' );
	}
	echo '</p></div>';
}

/* 2.11.1: look again at logos already saved, so white logos get a dark box (a few per admin page load). */
add_action( 'admin_init', 'dcn_recheck_logo_bg' );
function dcn_recheck_logo_bg() {
	if ( wp_doing_ajax() || ! current_user_can( 'edit_posts' ) || get_option( 'dcn_logo_bg_v3' ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'any',
			'posts_per_page' => 25,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ),
				array( 'key' => '_dcn_logo_bg_v3', 'compare' => 'NOT EXISTS' ),
			),
		)
	);
	if ( ! $ids ) {
		update_option( 'dcn_logo_bg_v3', 1, false );
		dcn_bump_cache_version();
		return;
	}
	foreach ( $ids as $id ) {
		$file = get_attached_file( get_post_thumbnail_id( $id ) );
		if ( $file ) {
			$info = dcn_image_colour_info( $file );
			if ( $info['ok'] ) {
				update_post_meta( $id, '_dcn_logo_bg', $info['bg'] );
			}
		}
		update_post_meta( $id, '_dcn_logo_bg_v3', 1 );
	}
	dcn_bump_cache_version();
}

/** A photo from the store's own website to show when no logo could be found (first product, else banner). */
function dcn_store_photo_id( $store_id ) {
	$items = get_post_meta( $store_id, '_dcn_products', true );
	if ( is_array( $items ) ) {
		foreach ( $items as $it ) {
			if ( ! empty( $it['image'] ) && wp_attachment_is_image( (int) $it['image'] ) ) {
				return (int) $it['image'];
			}
		}
	}
	$banner = (int) get_post_meta( $store_id, '_dcn_banner_id', true );
	return $banner && wp_attachment_is_image( $banner ) ? $banner : 0;
}
