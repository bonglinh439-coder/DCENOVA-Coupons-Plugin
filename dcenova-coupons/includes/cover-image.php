<?php
/**
 * 2.14.1: every article gets a picture.
 * Order: the brand's own picture (store banner / product photo from the store's website, see dcn_guide_fallback_image_id),
 * else a free photo of the topic (Pixabay with the owner's key, then Openverse CC0 / public domain),
 * else (last resort) a DCENOVA cover drawn by the site itself: brand colour, the store logos (two side by side for "A vs B"), the title
 * and the month. Drawn with PHP GD + the Poppins font (SIL OFL, assets/fonts) - no outside service, no copyright issue.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Can this server draw covers? (GD with FreeType) */
function dcn_cover_supported() {
	return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && file_exists( DCN_DIR . 'assets/fonts/Poppins-Bold.ttf' );
}

/** Store IDs of an article: the CỬA HÀNG column first, then the stores named in its shortcodes. */
function dcn_article_store_ids( $post_id ) {
	$ids = array();
	foreach ( array_filter( array_map( 'trim', explode( '|', (string) get_post_meta( $post_id, '_dcn_article_stores', true ) ) ) ) as $name ) {
		$sid = function_exists( 'dcn_store_id_from' ) ? dcn_store_id_from( $name ) : 0;
		if ( $sid ) {
			$ids[] = $sid;
		}
	}
	if ( ! $ids ) {
		preg_match_all( '/\[dcenova_(?:product|coupons|store_card)[^\]]*\bstore=["\']([^"\']+)["\']/', (string) get_post_field( 'post_content', $post_id ), $m );
		foreach ( array_unique( $m[1] ) as $ref ) {
			$sid = dcn_store_id_from( $ref );
			if ( $sid ) {
				$ids[] = $sid;
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/** "#16a34a" -> [22,163,74]; anything else -> null. */
function dcn_hex_rgb( $hex ) {
	$hex = ltrim( (string) sanitize_hex_color( (string) $hex ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return 6 === strlen( $hex ) ? array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ) : null;
}

/** Break a title into lines that fit $max_w pixels. */
function dcn_cover_wrap( $text, $font, $size, $max_w, $max_lines ) {
	$words = preg_split( '/\s+/', trim( $text ) );
	$lines = array();
	$line  = '';
	foreach ( $words as $w ) {
		$try = '' === $line ? $w : $line . ' ' . $w;
		$box = imagettfbbox( $size, 0, $font, $try );
		if ( abs( $box[2] - $box[0] ) > $max_w && '' !== $line ) {
			$lines[] = $line;
			$line    = $w;
		} else {
			$line = $try;
		}
	}
	if ( '' !== $line ) {
		$lines[] = $line;
	}
	if ( count( $lines ) > $max_lines ) {
		$lines                    = array_slice( $lines, 0, $max_lines );
		$lines[ $max_lines - 1 ] .= '…';
	}
	return $lines;
}

/**
 * Draw the cover PNG (1200x630) for an article. Returns the file path in a temp folder, or ''.
 *
 * @param string $title     Article title.
 * @param int[]  $store_ids Up to 3 stores (logos).
 * @param string $date      Y-m-d for the month label.
 */
function dcn_draw_cover( $title, $store_ids, $date = '' ) {
	if ( ! dcn_cover_supported() ) {
		return '';
	}
	$w    = 1200;
	$h    = 630;
	$img  = imagecreatetruecolor( $w, $h );
	$bold = DCN_DIR . 'assets/fonts/Poppins-Bold.ttf';
	$med  = DCN_DIR . 'assets/fonts/Poppins-Medium.ttf';
	$rgb  = null;
	foreach ( $store_ids as $sid ) {
		$rgb = dcn_hex_rgb( get_post_meta( $sid, '_dcn_brand_color', true ) );
		if ( $rgb ) {
			break;
		}
	}
	$rgb = $rgb ? $rgb : array( 21, 128, 61 ); // DCENOVA green.
	// Keep white text readable: darken light brand colours.
	$lum = ( 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2] );
	if ( $lum > 140 ) {
		$k   = 140 / $lum;
		$rgb = array( (int) ( $rgb[0] * $k ), (int) ( $rgb[1] * $k ), (int) ( $rgb[2] * $k ) );
	}
	// Background: brand colour fading to near-black at the bottom right.
	for ( $y = 0; $y < $h; $y++ ) {
		$t   = $y / $h;
		$col = imagecolorallocate( $img, (int) ( $rgb[0] * ( 1 - 0.55 * $t ) ), (int) ( $rgb[1] * ( 1 - 0.55 * $t ) ), (int) ( $rgb[2] * ( 1 - 0.55 * $t ) ) );
		imageline( $img, 0, $y, $w, $y, $col );
	}
	$white = imagecolorallocate( $img, 255, 255, 255 );
	$soft  = imagecolorallocatealpha( $img, 255, 255, 255, 60 );

	// Top: wordmark + month label.
	imagettftext( $img, 26, 0, 60, 86, $white, $bold, 'DCENOVA' );
	$month = $date ? gmdate( 'F Y', strtotime( $date ) ) : gmdate( 'F Y' );
	$box   = imagettfbbox( 20, 0, $med, $month );
	imagettftext( $img, 20, 0, $w - 60 - abs( $box[2] - $box[0] ), 84, $soft, $med, $month );

	// Logos: white cards, up to 3, centred.
	$logos = array();
	foreach ( array_slice( $store_ids, 0, 3 ) as $sid ) {
		$file = get_post_thumbnail_id( $sid ) ? get_attached_file( get_post_thumbnail_id( $sid ) ) : '';
		if ( $file && is_readable( $file ) ) {
			$src = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore
			if ( $src ) {
				$logos[] = $src;
			}
		}
	}
	// Title lines first, so logos + title can be centred together.
	$size  = $logos ? 44 : 58;
	$lines = dcn_cover_wrap( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ), $bold, $size, $w - 160, $logos ? 3 : 4 );
	$lh    = (int) ( $size * 1.32 );
	$block = count( $lines ) * $lh + ( $logos ? 130 + 50 : 0 );
	$top   = 120 + (int) max( 0, ( 440 - $block ) / 2 ); // between the top bar (120) and the footer (560).
	if ( $logos ) {
		$cw  = 250;
		$ch  = 130;
		$gap = 2 === count( $logos ) ? 100 : 40;
		$tot = count( $logos ) * $cw + ( count( $logos ) - 1 ) * $gap;
		$x   = (int) ( ( $w - $tot ) / 2 );
		foreach ( $logos as $i => $src ) {
			imagefilledrectangle( $img, $x, $top, $x + $cw, $top + $ch, $white );
			$sw    = imagesx( $src );
			$sh    = imagesy( $src );
			$scale = min( ( $cw - 40 ) / max( 1, $sw ), ( $ch - 30 ) / max( 1, $sh ) );
			$dw    = (int) ( $sw * $scale );
			$dh    = (int) ( $sh * $scale );
			imagecopyresampled( $img, $src, $x + (int) ( ( $cw - $dw ) / 2 ), $top + (int) ( ( $ch - $dh ) / 2 ), 0, 0, $dw, $dh, $sw, $sh );
			imagedestroy( $src );
			if ( 2 === count( $logos ) && 0 === $i ) {
				$vs = imagettfbbox( 28, 0, $bold, 'vs' );
				imagettftext( $img, 28, 0, $x + $cw + (int) ( ( $gap - abs( $vs[2] - $vs[0] ) ) / 2 ), $top + (int) ( $ch / 2 ) + 12, $white, $bold, 'vs' );
			}
			$x += $cw + $gap;
		}
		$top += $ch + 50;
	}

	// Title.
	$y = $top + $size;
	foreach ( $lines as $line ) {
		$box = imagettfbbox( $size, 0, $bold, $line );
		imagettftext( $img, $size, 0, (int) ( ( $w - abs( $box[2] - $box[0] ) ) / 2 ), $y, $white, $bold, $line );
		$y += $lh;
	}

	// Footer line.
	imageline( $img, 60, 560, $w - 60, 560, $soft );
	imagettftext( $img, 18, 0, 60, 598, $soft, $med, 'Shopping Guides, Coupons & Deals' ); // 2.15.5
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$box  = imagettfbbox( 18, 0, $med, $host );
	imagettftext( $img, 18, 0, $w - 60 - abs( $box[2] - $box[0] ), 598, $soft, $med, $host );

	$tmp = wp_tempnam( 'dcn-cover' );
	imagepng( $img, $tmp, 6 );
	imagedestroy( $img );
	return $tmp;
}

/** Give an article the drawn cover (when it has no picture yet). Returns the attachment ID or 0. */
function dcn_attach_cover( $post_id ) {
	if ( has_post_thumbnail( $post_id ) ) {
		return (int) get_post_thumbnail_id( $post_id );
	}
	$tmp = dcn_draw_cover( get_the_title( $post_id ), dcn_article_store_ids( $post_id ), get_the_date( 'Y-m-d', $post_id ) );
	if ( '' === $tmp ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$file = array(
		'name'     => sanitize_title( get_post_field( 'post_name', $post_id ) ) . '-cover.png',
		'tmp_name' => $tmp,
	);
	$id = media_handle_sideload( $file, $post_id, get_the_title( $post_id ) );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) );
	update_post_meta( $post_id, '_dcn_cover_auto', 1 );
	dcn_mark_picture( $post_id, $id, 'cover' );
	set_post_thumbnail( $post_id, $id );
	return (int) $id;
}

/** 2.14.2: "giữ" (keep) in the TỪ KHOÁ ẢNH cell = never change this article's picture. */
function dcn_picture_locked( $post_id ) {
	return in_array( dcn_sheet_key( (string) get_post_meta( $post_id, '_dcn_image_query', true ) ), array( 'giu', 'giu anh', 'keep' ), true );
}

/** 2.14.2: remember which picture this process set, and from where (brand / photo / cover). */
function dcn_mark_picture( $post_id, $att_id, $src ) {
	update_post_meta( $post_id, '_dcn_pic_att', (int) $att_id );
	update_post_meta( $post_id, '_dcn_pic_src', $src );
}

/* ---------- 2.14.1: free topic photo (Pixabay, then Openverse) ---------- */

/**
 * What to search for: the TỪ KHOÁ ẢNH cell, else the event, else the store category, else (only when $from_title)
 * words of the title. Replacing a picture someone chose needs a solid topic, so the title is not used then.
 */
function dcn_article_image_query( $post_id, $from_title = true ) {
	$q = trim( (string) get_post_meta( $post_id, '_dcn_image_query', true ) );
	if ( dcn_picture_locked( $post_id ) ) {
		$q = '';
	}
	if ( '' !== $q ) {
		return $q;
	}
	$events = array(
		'black-friday'    => 'black friday shopping bags',
		'cyber-monday'    => 'online shopping laptop',
		'christmas'       => 'christmas gifts',
		'new-year'        => 'new year celebration',
		'valentines-day'  => 'valentine gift',
		'mothers-day'     => 'mothers day flowers gift',
		'fathers-day'     => 'fathers day gift',
		'easter'          => 'easter spring',
		'halloween'       => 'halloween pumpkin',
		'back-to-school'  => 'back to school supplies',
		'prime-day'       => 'online shopping packages',
		'singles-day'     => 'online shopping sale',
		'boxing-day'      => 'shopping sale bags',
		'labor-day'       => 'summer shopping sale',
		'memorial-day'    => 'summer shopping sale',
		'thanksgiving'    => 'thanksgiving table',
		'lunar-new-year'  => 'lunar new year red lanterns',
	);
	$event = (string) get_post_meta( $post_id, '_dcn_article_event', true );
	foreach ( $events as $slug => $words ) {
		if ( '' !== $event && false !== strpos( $event, $slug ) ) {
			return $words;
		}
	}
	foreach ( dcn_article_store_ids( $post_id ) as $sid ) {
		$terms = get_the_terms( $sid, 'dcn_category' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			return trim( preg_replace( '/[^a-z ]+/i', ' ', html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) ) ) . ' products';
		}
	}
	if ( ! $from_title ) {
		return '';
	}
	$t = strtolower( html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) );
	$t = preg_replace( '/\b(20\d\d|best|top|deals?|coupons?|codes?|promo|vs|guide|review|our|picks?|the|for|and|of|in|at|to|with|a|an)\b|[^a-z ]/', ' ', $t );
	return trim( preg_replace( '/\s+/', ' ', $t ) );
}

/** Photo ids already used by an article (so two articles do not get the same photo). */
function dcn_used_photo_ids() {
	return array_map( 'strval', (array) get_option( 'dcn_used_photo_ids', array() ) );
}

/** Pixabay: needs the free key saved on Stores > Settings. Returns candidates. */
function dcn_pixabay_search( $query, $any_kind = false ) {
	$key = trim( (string) get_option( 'dcn_pixabay_key', '' ) );
	if ( '' === $key || '' === $query ) {
		return array();
	}
	$url = add_query_arg(
		array(
			'key'         => rawurlencode( $key ),
			'q'           => rawurlencode( $query ),
			'image_type'  => $any_kind ? 'all' : 'photo', // holidays: festive illustrations too (Santa, "Merry Christmas" cards).
			'editors_choice' => 'false',
			'orientation' => 'horizontal',
			'safesearch'  => 'true',
			'min_width'   => 1200,
			'per_page'    => 30,
			'order'       => 'popular',
		),
		'https://pixabay.com/api/'
	);
	// Pixabay asks API users to keep answers for 24 hours instead of asking again.
	$ckey = 'dcn_pix_' . md5( $query . '|' . (int) $any_kind );
	$data = get_transient( $ckey );
	if ( ! is_array( $data ) ) {
		$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		$data = (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
		set_transient( $ckey, $data, DAY_IN_SECONDS );
	}
	$out = array();
	foreach ( (array) ( $data['hits'] ?? array() ) as $h ) {
		if ( empty( $h['largeImageURL'] ) ) {
			continue;
		}
		$out[] = array(
			'id'     => 'px' . $h['id'],
			'url'    => $h['largeImageURL'],
			'page'   => $h['pageURL'] ?? 'https://pixabay.com/',
			'author' => $h['user'] ?? '',
			'site'   => 'Pixabay',
		);
	}
	return $out;
}

/** Openverse: no key, only CC0 / public domain photos (free for commercial use, no credit needed - we give it anyway). */
function dcn_openverse_search( $query ) {
	if ( '' === $query ) {
		return array();
	}
	$url = add_query_arg(
		array(
			'q'            => rawurlencode( $query ),
			'license'      => 'cc0,pdm',
			'category'     => 'photograph',
			'aspect_ratio' => 'wide',
			'size'         => 'large',
			'mature'       => 'false',
			'page_size'    => 30,
		),
		'https://api.openverse.org/v1/images/'
	);
	$ckey = 'dcn_ov_' . md5( $query );
	$data = get_transient( $ckey );
	if ( ! is_array( $data ) ) {
		$res = wp_remote_get( $url, array( 'timeout' => 15, 'headers' => array( 'User-Agent' => 'DCENOVA Coupons/' . DCN_VERSION . ' (' . home_url() . ')' ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		$data = (array) json_decode( (string) wp_remote_retrieve_body( $res ), true );
		set_transient( $ckey, $data, DAY_IN_SECONDS );
	}
	$out = array();
	foreach ( (array) ( $data['results'] ?? array() ) as $r ) {
		if ( empty( $r['url'] ) || ( isset( $r['width'] ) && (int) $r['width'] < 1000 ) ) {
			continue;
		}
		$out[] = array(
			'id'     => 'ov' . $r['id'],
			'url'    => $r['url'],
			'page'   => $r['foreign_landing_url'] ?? 'https://openverse.org/',
			'author' => $r['creator'] ?? '',
			'site'   => 'Openverse',
		);
	}
	return $out;
}

/** Download a free photo for the article and make it the picture. Returns the attachment ID or 0. */
function dcn_attach_topic_photo( $post_id, $from_title = true ) {
	$query = trim( mb_substr( dcn_article_image_query( $post_id, $from_title ), 0, 90 ) ); // Pixabay: 100 characters at most.
	if ( '' === $query ) {
		return 0;
	}
	$used  = dcn_used_photo_ids();
	$festive = '' !== (string) get_post_meta( $post_id, '_dcn_article_event', true );
	$cands   = array_merge( dcn_pixabay_search( $query, $festive ), dcn_openverse_search( $query ) );
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tries = 0;
	foreach ( $cands as $c ) {
		if ( in_array( (string) $c['id'], $used, true ) || ! dcn_valid_target_url( $c['url'] ) ) {
			continue;
		}
		if ( ++$tries > 3 ) {
			break;
		}
		$tmp = download_url( $c['url'], 15 );
		if ( is_wp_error( $tmp ) ) {
			continue;
		}
		$mime = wp_get_image_mime( $tmp );
		$dims = @getimagesize( $tmp ); // phpcs:ignore
		// 900 px: Openverse often serves a 960 px copy of large photos (enough for a featured image).
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || ! $dims || (int) $dims[0] < 900 || $dims[0] < $dims[1] ) {
			wp_delete_file( $tmp );
			continue;
		}
		$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
		$file = array(
			'name'     => sanitize_title( $query ) . '-' . sanitize_key( $c['id'] ) . '.' . $ext[ $mime ],
			'tmp_name' => $tmp,
		);
		$id = media_handle_sideload( $file, $post_id, ucfirst( $query ) );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			continue;
		}
		$credit = trim( 'Photo' . ( '' !== $c['author'] ? ' by ' . $c['author'] : '' ) . ' on ' . $c['site'] );
		wp_update_post( array( 'ID' => $id, 'post_excerpt' => $credit ) ); // caption.
		update_post_meta( $id, '_wp_attachment_image_alt', html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ) );
		update_post_meta( $id, '_dcn_photo_credit', array( 'text' => $credit, 'url' => esc_url_raw( $c['page'] ) ) );
		set_post_thumbnail( $post_id, $id );
		dcn_mark_picture( $post_id, $id, 'photo' );
		update_post_meta( $post_id, '_dcn_cover_photo', $c['id'] );
		$used[] = (string) $c['id'];
		update_option( 'dcn_used_photo_ids', array_slice( $used, -2000 ), false );
		return (int) $id;
	}
	return 0;
}

/* The photographer's credit, small, at the end of the article. */
add_filter( 'the_content', 'dcn_photo_credit_line', 30 );
function dcn_photo_credit_line( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$thumb  = get_post_thumbnail_id();
	$credit = $thumb ? get_post_meta( $thumb, '_dcn_photo_credit', true ) : '';
	if ( ! is_array( $credit ) || empty( $credit['text'] ) ) {
		return $content;
	}
	return $content . '<p class="dcn-photo-credit"><small>Cover photo: <a href="' . esc_url( $credit['url'] ) . '" target="_blank" rel="nofollow noopener">' . esc_html( preg_replace( '/^Photo /', '', $credit['text'] ) ) . '</a></small></p>';
}

/**
 * Picture for an article (2.14.1), in this order:
 * 1 the brand's own picture (store banner / product photo), 2 a free photo of the topic (Pixabay, then Openverse),
 * 3 a drawn DCENOVA cover (last resort, so the article still has a picture to share).
 */
function dcn_article_picture( $post_id ) {
	if ( has_post_thumbnail( $post_id ) ) {
		return;
	}
	$img = function_exists( 'dcn_guide_fallback_image_id' ) ? dcn_guide_fallback_image_id( $post_id ) : 0;
	if ( $img ) {
		set_post_thumbnail( $post_id, $img );
		dcn_mark_picture( $post_id, $img, 'brand' );
		return;
	}
	if ( dcn_attach_topic_photo( $post_id ) ) {
		return;
	}
	dcn_attach_cover( $post_id );
}

/* Articles already on the site without a picture: a few per hourly batch. */
add_action( 'dcn_hourly_batch', 'dcn_cover_backfill', 45 );
function dcn_cover_backfill() {
	// 3 a run; an article that got nothing is tried again the next day (not every hour).
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 3,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array( 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ),
				array(
					'relation' => 'OR',
					array( 'key' => '_dcn_pic_tried', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_dcn_pic_tried', 'value' => dcn_today(), 'compare' => '<', 'type' => 'DATE' ),
				),
			),
		)
	);
	$start = microtime( true );
	foreach ( $ids as $id ) {
		if ( microtime( true ) - $start > 60 ) {
			break;
		}
		update_post_meta( $id, '_dcn_pic_tried', dcn_today() );
		dcn_article_picture( $id );
	}
}

/**
 * 2.14.2: once a week per article, a better picture replaces a "stand-in" one:
 * - the drawn DCENOVA cover, or
 * - a picture the owner set by hand because none was found (the owner's choice: those are temporary).
 * The new picture must be a real one: the brand's own picture first, else a free photo of the topic. When nothing is
 * found the current picture stays. The owner's file stays in the Media Library; only the unused drawn cover is deleted.
 * Pictures this process already found (brand / photo) are kept. "giữ" in the TỪ KHOÁ ẢNH cell keeps any picture as it is.
 */
add_action( 'dcn_hourly_batch', 'dcn_cover_upgrade', 46 );
function dcn_cover_upgrade() {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ),
				array(
					'relation' => 'OR',
					array( 'key' => '_dcn_cover_retry', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_dcn_cover_retry', 'value' => dcn_add_days( dcn_today(), -7 ), 'compare' => '<=', 'type' => 'DATE' ),
				),
			),
		)
	);
	$start = microtime( true );
	foreach ( $ids as $id ) {
		if ( microtime( true ) - $start > 60 ) {
			break; // the rest next hour (the hourly batch has other jobs too).
		}
		update_post_meta( $id, '_dcn_cover_retry', dcn_today() );
		if ( dcn_picture_locked( $id ) ) {
			continue;
		}
		$old  = (int) get_post_thumbnail_id( $id );
		$ours = $old && (int) get_post_meta( $id, '_dcn_pic_att', true ) === $old;
		$src  = $ours ? (string) get_post_meta( $id, '_dcn_pic_src', true ) : 'owner';
		if ( in_array( $src, array( 'brand', 'photo' ), true ) ) {
			continue; // already a real picture found by this process.
		}
		$brand = function_exists( 'dcn_guide_fallback_image_id' ) ? (int) dcn_guide_fallback_image_id( $id ) : 0;
		if ( $brand && $brand === $old ) {
			dcn_mark_picture( $id, $old, 'brand' ); // already the brand's own picture (set by an older version).
			continue;
		}
		if ( $brand ) {
			set_post_thumbnail( $id, $brand );
			dcn_mark_picture( $id, $brand, 'brand' );
		} else {
			delete_post_thumbnail( $id );
			if ( ! dcn_attach_topic_photo( $id, 'owner' !== $src ) ) {
				set_post_thumbnail( $id, $old ); // nothing better: keep the current picture.
				continue;
			}
		}
		if ( 'cover' === $src ) {
			wp_delete_attachment( $old, true ); // the drawn cover is no longer used.
		}
		delete_post_meta( $id, '_dcn_cover_auto' );
	}
}
