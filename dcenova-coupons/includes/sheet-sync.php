<?php
/**
 * 2.12: Google Sheet sync. Paste the sheet link once; twice a day (and on "Sync now") the site reads it:
 * new rows become stores + codes (logo, banner and products are fetched by themselves), changed codes
 * are updated, and codes removed from the sheet are taken offline (moved to Drafts, never deleted).
 *
 * Accepts the owner's own columns (TÊN DỰ ÁN, NETWORK, LINK REF, MÃ COUPON, OFFER, optional DANH MỤC,
 * WEBSITE, KHU VỰC, HẾT HẠN) or the plugin's CSV columns (store_name, title, ...).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Link shorteners / network hosts: never a store's website. */
function dcn_sheet_not_website( $host ) {
	return (bool) preg_match( '/(^|\.)(snwbl\.io|goaff\.pro|bit\.ly|tinyurl\.com|linktr\.ee|shopmy\.us|collabs\.shop|sjv\.io|tkqlhce\.com|dpbolvw\.net|anrdoezrs\.net|jdoqocy\.com|kqzyfj\.com|awin1\.com|flexlinkspro\.com|fxo\.co|linksynergy\.com|pxf\.io|go2cloud\.org|impact\.com|refersion\.com|goaffpro\.com)$/i', $host );
}

/** "https://docs.google.com/spreadsheets/d/ID/edit#gid=5" -> CSV export link. */
function dcn_sheet_csv_url( $url ) {
	$url = trim( (string) $url );
	if ( ! preg_match( '#docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)#', $url, $m ) ) {
		return '';
	}
	$gid = preg_match( '/[#&?]gid=(\d+)/', $url, $g ) ? $g[1] : '0';
	return 'https://docs.google.com/spreadsheets/d/' . $m[1] . '/export?format=csv&gid=' . $gid;
}

/**
 * 2.14.4: when the owner changes a code in the Sheet (MÃ COUPON), the offer's text still said "Use code OLD...":
 * the text now follows the new code. Other offers of the same store that still carry the OLD code (an older copy of
 * the owner's code) move to "recently expired offers", so shoppers are not sent to a code the owner replaced.
 */
function dcn_sheet_code_changed( $coupon_id ) {
	$cur     = trim( (string) get_post_meta( $coupon_id, '_dcn_code', true ) );
	$content = (string) get_post_field( 'post_content', $coupon_id );
	// 2.20.1: read the whole word after "code" (a code may hold "%", e.g. SOPHIAANDERSON15%). Before, only letters,
	// digits, "_" and "-" were read, so "...15%" never matched "...15" and every sync added one more "%" to the text.
	if ( '' === $cur || ! preg_match( '/\b[Uu]se (?:the )?code (\S{3,})/u', $content, $m ) ) {
		return;
	}
	$old = rtrim( $m[1], '.,;:!?"\'”)' );
	if ( '' === $old || 0 === strcasecmp( $old, $cur ) ) {
		return;
	}
	wp_update_post(
		array(
			'ID'           => $coupon_id,
			'post_content' => str_replace( $old, $cur, $content ),
		)
	);
	$store = (int) get_post_meta( $coupon_id, '_dcn_store_id', true );
	$dupes = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'post__not_in'   => array( $coupon_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => $store ),
				array( 'key' => '_dcn_code', 'value' => $old ),
			),
		)
	);
	foreach ( $dupes as $id ) {
		if ( get_post_meta( $id, '_dcn_sheet', true ) ) {
			continue;
		}
		$exp = (string) get_post_meta( $id, '_dcn_expiry', true );
		if ( '' === $exp || $exp >= dcn_today() ) {
			update_post_meta( $id, '_dcn_expiry', dcn_add_days( dcn_today(), -1 ) );
			update_post_meta( $id, '_dcn_featured', '' );
			update_post_meta( $id, '_dcn_note', 'Moved to expired on ' . dcn_today() . ': old code ' . $old . ' - the Google Sheet now has ' . $cur . '.' );
		}
	}
}

/** Lower-case, accent-free header key: "MÃ COUPON" -> "ma coupon". */
function dcn_sheet_key( $h ) {
	$h = strtolower( trim( remove_accents( str_replace( "\xEF\xBB\xBF", '', (string) $h ) ) ) );
	return preg_replace( '/\s+/', ' ', str_replace( array( '_', '-' ), ' ', $h ) );
}

/**
 * "10%" -> "10% Off Your Order", "$15" -> "$15 Off Your Order", text stays.
 * 2.13: empty -> "{Store} Promo Code" (honest: we do not know the saving, and "Exclusive" may not be true).
 */
function dcn_sheet_offer_title( $offer, $store = '' ) {
	$o = trim( (string) $offer );
	if ( '' === $o || preg_match( '/^(khong|không|none|n\/a|-)/iu', $o ) ) {
		return dcn_placeholder_title( $store );
	}
	if ( preg_match( '/^(\d+(?:[.,]\d+)?)\s*%\s*(first|new|lan dau|lần đầu)/iu', $o, $m ) ) {
		return str_replace( ',', '.', $m[1] ) . '% Off Your First Order';
	}
	if ( preg_match( '/^(\d+(?:[.,]\d+)?)\s*%$/', $o, $m ) ) {
		return str_replace( ',', '.', $m[1] ) . '% Off Your Order';
	}
	$cur = array( '$' => '$', 'usd' => '$', 'a$' => 'A$', 'aud' => 'A$', 'c$' => 'C$', 'cad' => 'C$', '£' => '£', 'gbp' => '£', '€' => '€', 'eur' => '€', '₹' => '₹', 'inr' => '₹', 'rs' => '₹' );
	if ( preg_match( '/^(a\$|c\$|\$|£|€|₹|usd|aud|cad|gbp|eur|inr|rs\.?)\s*(\d+(?:[.,]\d+)?)$/iu', $o, $m ) || preg_match( '/^(\d+(?:[.,]\d+)?)\s*(a\$|c\$|\$|£|€|₹|usd|aud|cad|gbp|eur|inr)$/iu', $o, $m2 ) ) {
		if ( ! empty( $m2 ) ) {
			$m = array( '', $m2[2], $m2[1] );
		}
		$sym = $cur[ rtrim( strtolower( $m[1] ), '.' ) ] ?? '$';
		return $sym . str_replace( ',', '.', $m[2] ) . ' Off Your Order';
	}
	return mb_substr( sanitize_text_field( $o ), 0, 90 );
}

/**
 * 2.15.8: the offer a brand gives through the partner link (column "Giảm Giá Khác"): a deal, no code to type.
 * The amount is read from the cell ("15%", "$10", "£5"), else from OFFER; the owner's Vietnamese words are never shown.
 */
function dcn_sheet_link_offer_title( $other, $offer = '' ) {
	foreach ( array( (string) $other, (string) $offer ) as $txt ) {
		if ( preg_match( '/(\d+(?:[.,]\d+)?)\s*%/u', $txt, $m ) ) {
			return str_replace( ',', '.', $m[1] ) . '% Off Through Our Link';
		}
		if ( preg_match( '/(a\$|c\$|\$|£|€|₹)\s*(\d+(?:[.,]\d+)?)|(\d+(?:[.,]\d+)?)\s*(usd|aud|cad|gbp|eur|inr)\b/iu', $txt, $m ) ) {
			$t = dcn_sheet_offer_title( trim( $m[0] ) );
			return preg_replace( '/ Off Your Order$/', ' Off Through Our Link', $t );
		}
	}
	$o = function_exists( 'remove_accents' ) ? remove_accents( strtolower( (string) $other ) ) : strtolower( (string) $other );
	if ( preg_match( '/free\s*ship|mien phi (ship|van chuyen|giao)/u', $o ) ) {
		return 'Free Shipping Through Our Link';
	}
	if ( preg_match( '/gift|qua( tang)?\b/u', $o ) ) {
		return 'Free Gift Through Our Link';
	}
	return 'Exclusive Offer Through Our Link';
}

/** 2.15.8: turn a Sheet row into the "saving through our link" deal. */
function dcn_sheet_link_offer_row( $row, $other, $offer, $name ) {
	$clean = sanitize_text_field( $name );
	$title = dcn_sheet_link_offer_title( $other, $offer );
	$what  = preg_replace( '/ Through Our Link$/', '', $title );
	$row['title']         = $title;
	$row['title_unknown'] = false;
	$row['offer_type']    = 'deal';
	$row['link_offer']    = true;
	$row['description']   = 'Exclusive Offer' === $what
		? sprintf( 'No code needed: shop %s through our link to get this offer.', $clean )
		: sprintf( 'No code needed: shop %s through our link and the %s is applied by the store.', $clean, strtolower( $what ) );
	$row['terms']         = 'Applied through our partner link - there is no code to type. The store shows the final price at checkout.';
	return $row;
}

/** Read the sheet and turn every row into a plugin import row. */
function dcn_sheet_rows( $csv_url ) {
	$res = wp_remote_get( $csv_url, array( 'timeout' => 20, 'redirection' => 5 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || stripos( $body, '<html' ) !== false ) {
		return new WP_Error( 'sheet', 'Could not read the sheet. In Google Sheets: Share > General access > "Anyone with the link" (Viewer).' );
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	// 2.15.7: note rows above the column names are skipped (the header is the row with the brand-name column).
	list( $header, $header_row ) = dcn_csv_find_header( $fh, array( 'store name', 'ten du an', 'ten thuong hieu', 'thuong hieu', 'brand', 'store' ) );
	if ( ! $header ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'sheet', 'Could not find the brand-name column (e.g. "TÊN DỰ ÁN" or "store_name") in the top 5 rows.' );
	}
	$keys = array_map( 'dcn_sheet_key', $header );
	$map  = array(
		'store_name'     => array( 'store name', 'ten du an', 'ten thuong hieu', 'thuong hieu', 'brand', 'store' ),
		'affiliate_link' => array( 'affiliate link', 'link ref', 'link aff', 'link affiliate', 'link' ),
		'coupon_code'    => array( 'coupon code', 'ma coupon', 'ma giam gia', 'ma', 'code' ),
		'offer'          => array( 'offer', 'offer coupon', 'uu dai', 'muc giam' ), // 2.19.1: "OFFER COUPON" (owner renamed OFFER, 15/12)
		'discount_code'  => array( 'ma discount' ), // 2.19.1: second code column (owner, 15/12)
		'discount_offer' => array( 'offer discount' ), // 2.19.1
		'title'          => array( 'title', 'tieu de' ),
		'category'       => array( 'category', 'danh muc' ),
		'store_website'  => array( 'store website', 'website', 'web' ),
		'region'         => array( 'region', 'khu vuc', 'quoc gia' ),
		'expiry_date'    => array( 'expiry date', 'het han', 'ngay het han' ),
		'description'    => array( 'description', 'mo ta', 'ghi chu mo ta' ),
		'note'           => array( 'note', 'network', 'ghi chu' ),
		'logo_url'       => array( 'link anh logo', 'anh logo', 'link logo', 'logo url', 'store logo url' ), // 2.14.8
		'other_discount' => array( 'giam gia khac', 'uu dai khac', 'other discount', 'other offer' ), // 2.15.8
		'check'          => array( 'check' ), // 2.19.0: the owner's words there can confirm a change (sheet-hold.php)
	);
	$col = array();
	foreach ( $map as $field => $names ) {
		foreach ( $names as $n ) {
			$i = array_search( $n, $keys, true );
			if ( false !== $i ) {
				$col[ $field ] = $i;
				break;
			}
		}
	}
	if ( ! isset( $col['store_name'] ) ) {
		return new WP_Error( 'sheet', 'Could not find the brand-name column (e.g. "TÊN DỰ ÁN" or "store_name").' );
	}
	$rows = array();
	$line = $header_row; // 2.15.7: real Sheet row numbers
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		++$line;
		$get  = function ( $f ) use ( $col, $cells ) {
			// 2.13.4: drop invisible characters (zero-width spaces, BOM) that sneak in when names are copy-pasted.
			// 2.14.7: a no-break space counts as a space, and runs of spaces become one.
			return isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? trim( (string) preg_replace( '/[ \x{00A0}]{2,}|\x{00A0}/u', ' ', (string) preg_replace( '/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00AD}]/u', '', (string) $cells[ $col[ $f ] ] ) ) ) : '';
		};
		$name = $get( 'store_name' );
		$raw_name = isset( $col['store_name'], $cells[ $col['store_name'] ] ) ? (string) $cells[ $col['store_name'] ] : '';
		if ( '' === $name ) {
			continue;
		}
		$code = $get( 'coupon_code' );
		if ( preg_match( '/^(khong|không|none|n\/a|-)/iu', $code ) ) {
			$code = '';
		}
		$offer = $get( 'offer' );
		// 2.19.1: the owner added MÃ DISCOUNT + OFFER DISCOUNT (15/12) and moved some codes there. A row with no
		// MÃ COUPON uses that code and its offer, exactly as it did when the code sat in MÃ COUPON.
		// 2.20.0: a row with BOTH codes shows both, one card each (owner, 15/12: the ads always run a coupon group and
		// a discount group, so each code must be on the page).
		$dcode = $get( 'discount_code' );
		if ( preg_match( '/^(khong|không|none|n\/a|-)/iu', $dcode ) ) {
			$dcode = '';
		}
		$second = null; // array( code, offer ) of the MÃ DISCOUNT card when the row also has MÃ COUPON
		if ( '' === $code && '' !== $dcode ) {
			$code = $dcode;
			if ( '' !== $get( 'discount_offer' ) ) {
				$offer = $get( 'discount_offer' );
			}
		} elseif ( '' !== $dcode && 0 !== strcasecmp( $dcode, $code ) ) {
			$second = array( $dcode, $get( 'discount_offer' ) );
		}
		$link = $get( 'affiliate_link' );
		if ( $link && ! preg_match( '#^https?://#i', $link ) ) {
			$link = 'https://' . $link;
		}
		$row = array(
			'store_name'     => $name,
			'title'          => $get( 'title' ) ? $get( 'title' ) : dcn_sheet_offer_title( $offer, $name ),
			'title_unknown'  => ! $get( 'title' ) && dcn_placeholder_title( $name ) === dcn_sheet_offer_title( $offer, $name ),
			'affiliate_link' => $link,
			'coupon_code'    => $code,
			'line'           => $line,
			'name_dirty'     => '' !== $name && $raw_name !== $name, // 2.14.7: spaces or invisible characters were removed
			'hold_sig'       => dcn_hold_sig( $code, $link, $offer, $get( 'other_discount' ), $second ), // 2.19.0
			'check'          => $get( 'check' ),
		);
		foreach ( array( 'category', 'store_website', 'region', 'expiry_date', 'description', 'logo_url' ) as $f ) {
			if ( '' !== $get( $f ) ) {
				$row[ $f ] = $get( $f );
			}
		}
		if ( '' !== $get( 'note' ) ) {
			$row['note'] = 'Network: ' . $get( 'note' );
		}
		// 2.15.8: "Giảm Giá Khác" = a saving the brand gives through the partner LINK, not a code
		// (e.g. "Tặng khách hàng 15% giảm giá thông qua link giới thiệu"). Without a code it IS the row's offer;
		// with a code it is shown as a second offer next to the code.
		$other = $get( 'other_discount' );
		if ( '' !== $other && ! preg_match( '/^(khong|không|none|n\/a|-)$/iu', $other ) ) {
			if ( '' === $code ) {
				$row = dcn_sheet_link_offer_row( $row, $other, $offer, $name );
			} else {
				$rows[] = $row;
				$extra  = dcn_sheet_link_offer_row( $row, $other, '', $name );
				$extra['coupon_code'] = '';
				unset( $extra['category'], $extra['logo_url'] );
				$row = $extra;
			}
		}
		// 2.22.0: no code at all -> no "Promo Code" title and no "checks the code" terms (owner, 15/12: ULANZI).
		if ( '' === $row['coupon_code'] && empty( $row['link_offer'] ) ) {
			$fixed = dcn_no_code_fix_title( $row['title'], $name );
			if ( $fixed !== $row['title'] || ! empty( $row['title_unknown'] ) ) {
				$row['title']         = $fixed !== $row['title'] ? $fixed : dcn_no_code_title( $name );
				$row['title_unknown'] = false;
				if ( empty( $row['description'] ) ) {
					$row['description'] = sprintf( 'Shop %s through this link to get the current offer.', sanitize_text_field( $name ) );
				}
			}
		}
		$rows[] = $row;
		// 2.20.0: the MÃ DISCOUNT card. Its own title (a different title keeps it a separate offer on the site).
		if ( $second ) {
			$main_title = ''; // title of this row's MÃ COUPON card
			foreach ( $rows as $prev ) {
				if ( $prev['store_name'] === $name && $prev['coupon_code'] === $code ) {
					$main_title = $prev['title'];
				}
			}
			$t2 = dcn_sheet_offer_title( $second[1], $name );
			$two = array(
				'store_name'     => $name,
				'title'          => $t2,
				'title_unknown'  => dcn_placeholder_title( $name ) === $t2,
				'affiliate_link' => $link,
				'coupon_code'    => $second[0],
				'line'           => $line,
				'hold_sig'       => $row['hold_sig'],
				'check'          => $get( 'check' ),
			);
			if ( 0 === strcasecmp( $t2, $main_title ) || $two['title_unknown'] ) {
				$two['title']         = $t2 . ' (Second Code)';
				$two['title_unknown'] = false;
			}
			if ( '' !== $get( 'note' ) ) {
				$two['note'] = 'Network: ' . $get( 'note' );
			}
			$rows[] = $two;
		}
	}
	return $rows;
}

/**
 * Run a sync. Returns a summary array (also kept in the log).
 *
 * @param bool $fetch_now Fetch logos/pictures inside this request (cron); the admin button uses the auto-continue queue instead.
 */
function dcn_sheet_sync( $fetch_now = true ) {
	$sum = array(
		'time'    => current_time( 'mysql' ),
		'stores'  => 0,
		'created' => 0,
		'updated' => 0,
		'removed' => 0,
		'errors'  => array(),
		'new'     => array(),
	);
	$url = apply_filters( 'dcn_sheet_csv_url', dcn_sheet_csv_url( get_option( 'dcn_sheet_url', '' ) ) );
	if ( ! $url ) {
		$sum['errors'][] = 'No Google Sheet link saved.';
		return dcn_sheet_log( $sum );
	}
	$rows = dcn_sheet_rows( $url );
	if ( is_wp_error( $rows ) ) {
		$sum['errors'][] = $rows->get_error_message();
		return dcn_sheet_log( $sum );
	}
	if ( count( $rows ) < 1 ) {
		$sum['errors'][] = 'The sheet has no rows - nothing was changed.';
		return dcn_sheet_log( $sum );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 180 );
	}
	$keep      = array(); // coupon ids that are in the sheet
	$sheet_stores = array();
	$cat_seen     = array();
	$new_ids   = array();
	$name_link    = array(); // 2.14.6: first LINK REF seen for each TÊN DỰ ÁN
	$GLOBALS['dcn_loose_map'] = null;
	$sheet_loose  = array(); // 2.14.7: every name in the Sheet, compared loosely
	foreach ( $rows as $one ) {
		$sheet_loose[ dcn_loose_name( $one['store_name'] ) ] = true;
	}
	// 2.19.0: a deleted row or a changed code / link / offer waits for the owner's confirmation (sheet-hold.php).
	$all_rows   = $rows;
	$hold_notes = dcn_hold_notes();
	list( $rows, $hold_keep_ids, $hold_list, $hold_now ) = dcn_hold_filter( $rows, $hold_notes );
	$hold_store_ids = array(); // store key => store id, for the rows applied now
	$dupes        = array();
	$name_issues  = array(); // 2.14.7: TÊN DỰ ÁN that look wrong (reported, never changed by the web)
	foreach ( $rows as $row ) {
		// 2.14.6: two rows with the same TÊN DỰ ÁN share one store page. A later row with ANOTHER link must not
		// overwrite the first row's link (commission would go to the wrong program): skip it and report it.
		// 2.14.7: compared without spaces, capitals and punctuation ("WISKII" = "Wiskii."), like the store-name matching.
		$name_key = dcn_loose_name( $row['store_name'] );
		if ( '' === $name_key ) {
			$name_key = strtolower( trim( $row['store_name'] ) );
		}
		$link_now = dcn_clean_url( (string) $row['affiliate_link'] );
		if ( isset( $name_link[ $name_key ] ) ) {
			if ( '' !== $link_now && '' !== $name_link[ $name_key ] && $link_now !== $name_link[ $name_key ] ) {
				$dupes[] = array( 'line' => $row['line'], 'name' => sanitize_text_field( $row['store_name'] ), 'network' => trim( preg_replace( '/^Network:\s*/i', '', sanitize_text_field( (string) ( $row['note'] ?? '' ) ) ) ) );
				$sum['errors'][] = 'Row ' . $row['line'] . ': "' . $row['store_name'] . '" is already on row with another LINK REF - skipped (rename one of them).';
				$dupe_store = dcn_find_post_by_title( 'dcn_store', sanitize_text_field( $row['store_name'] ) );
				if ( $dupe_store ) {
					$sheet_stores[ $dupe_store ] = true;
				}
				continue;
			}
		} else {
			$name_link[ $name_key ] = $link_now;
		}
		$existing = dcn_find_post_by_title( 'dcn_store', sanitize_text_field( $row['store_name'] ) );
		// 2.14.7: the Sheet decides the store's name. A small correction of TÊN DỰ ÁN (spaces, capitals, a dot, an
		// invisible character copied with the name) renames the same page: same address, logo and history.
		if ( ! $existing ) {
			$existing = dcn_store_by_loose_name( $row['store_name'] );
		}
		// 2.14.7: report names that look mistyped, so the owner can fix the Sheet.
		$check_site = ! empty( $row['store_website'] ) ? $row['store_website'] : ( $existing ? (string) get_post_meta( $existing, '_dcn_website', true ) : '' );
		$issue      = dcn_sheet_name_issue( $row['store_name'], $check_site, ! empty( $row['name_dirty'] ) );
		// A mistyped name ("Lacemdae" for lacemade.com) keeps using the store's page (same address, so ads keep
		// working) instead of making a new page - only when exactly one page has that website and no other row owns it.
		if ( ! $existing && 'site' === $issue ) {
			$existing = dcn_store_by_site_unclaimed( $check_site, $sheet_loose );
		}
		// ...and when the name is corrected again, the page that carried the wrong name is found by its earlier name.
		if ( ! $existing ) {
			$existing = dcn_store_by_prev_name( $row['store_name'], $sheet_loose );
		}
		if ( $existing ) {
			dcn_store_follow_sheet_name( $existing, $row['store_name'] );
		}
		// 2.15.5: the owner empties MÃ COUPON when the code stops working. The offer becomes an honest deal: no
		// "Use code OLD" text and no saving that only the old code gave. Typing a code again makes it a code offer again.
		if ( $existing && empty( $row['link_offer'] ) ) {
			if ( '' !== $row['coupon_code'] ) {
				delete_post_meta( $existing, '_dcn_code_removed' );
			} else {
				if ( dcn_sheet_store_had_code( (int) $existing ) ) {
					update_post_meta( $existing, '_dcn_code_removed', dcn_today() );
				}
				if ( get_post_meta( $existing, '_dcn_code_removed', true ) && ! preg_match( '/free shipping|free gift|bogo|buy one/i', (string) $row['title'] ) ) {
					$clean_name           = sanitize_text_field( $row['store_name'] );
					$row['title']         = sprintf( 'Shop %s Deals', $clean_name );
					$row['title_unknown'] = false;
					$row['description']   = sprintf( 'Shop %s through this link to get the current offer.', $clean_name );
				}
			}
		}
		if ( $issue ) {
			$name_issues[] = array( 'line' => $row['line'], 'name' => sanitize_text_field( $row['store_name'] ), 'site' => $check_site, 'issue' => $issue );
		}
		// Website: an explicit WEBSITE column wins; otherwise take the link's domain, only for stores that have none.
		if ( empty( $row['store_website'] ) && ( ! $existing || ! get_post_meta( $existing, '_dcn_website', true ) ) && $row['affiliate_link'] ) {
			$host = preg_replace( '#^www\.#', '', (string) wp_parse_url( $row['affiliate_link'], PHP_URL_HOST ) );
			if ( $host && ! dcn_sheet_not_website( $host ) ) {
				$row['store_website'] = $host;
			}
		}
		// Same store + same code already on the site (e.g. imported earlier with its own wording): keep that offer.
		if ( $existing && '' !== $row['coupon_code'] && ! dcn_find_post_by_title( 'dcn_coupon', sanitize_text_field( $row['title'] ), (int) $existing ) ) {
			$same = get_posts(
				array(
					'post_type'      => 'dcn_coupon',
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array( 'key' => '_dcn_store_id', 'value' => (int) $existing ),
						array( 'key' => '_dcn_code', 'value' => $row['coupon_code'] ),
					),
				)
			);
			if ( $same && ! get_post_meta( $same[0], '_dcn_sheet', true ) ) {
				$row['title'] = get_the_title( $same[0] );
			}
		}
		if ( ! dcn_find_post_by_title( 'dcn_coupon', sanitize_text_field( $row['title'] ), (int) $existing ) ) {
			$name = sanitize_text_field( $row['store_name'] );
			if ( empty( $row['description'] ) ) {
				$row['description'] = '' !== $row['coupon_code'] ? sprintf( 'Use code %s at checkout to save on your %s order.', $row['coupon_code'], $name ) : sprintf( 'Shop %s through this link to get the current offer.', $name );
			}
			$row['checked_date'] = dcn_today(); // the day it was added, not a fake "verified today"
			if ( empty( $row['terms'] ) ) {
				$row['terms'] = '' !== $row['coupon_code'] ? 'Exclusions may apply - the store checks the code at checkout.' : dcn_no_code_terms(); // 2.22.0
			}
		}
		if ( '' === $row['affiliate_link'] ) {
			unset( $row['affiliate_link'] ); // never wipe a link that is already on the site
		}
		$line = $row['line'];
		unset( $row['line'], $row['link_offer'], $row['hold_sig'], $row['check'] );
		// Only a real link counts: notes such as "already has a logo" in that cell are ignored.
		$logo_link = ( isset( $row['logo_url'] ) && preg_match( '#^https://\S+$#i', trim( $row['logo_url'] ) ) ) ? dcn_clean_url( $row['logo_url'] ) : '';
		unset( $row['logo_url'] ); // handled here, not by the CSV importer
		// 2.13.4: the sheet decides a store's categories. The first row of a store replaces them
		// (so a corrected DANH MỤC removes the old one); later rows of the same store add to them.
		$cat_key = strtolower( sanitize_text_field( $row['store_name'] ) );
		if ( ! empty( $row['category'] ) && ! isset( $cat_seen[ $cat_key ] ) ) {
			$row['category_replace'] = true;
		}
		$cat_seen[ $cat_key ] = true;
		$r = dcn_import_row( $row, true, 'publish' );
		if ( is_wp_error( $r ) ) {
			$sum['errors'][] = 'Row ' . $line . ': ' . $r->get_error_message();
			if ( $existing ) {
				$sheet_stores[ $existing ] = true; // 2.14.7: a row with a mistake is still in the Sheet - never hide its page for that
			}
			continue;
		}
		$sum['stores']  += $r['stores'];
		$sum['created'] += $r['created'];
		$sum['updated'] += $r['updated'];
		if ( $r['stores'] ) {
			$new_ids[]     = $r['store_id'];
			$sum['new'][] = get_the_title( $r['store_id'] );
		}
		$sheet_stores[ $r['store_id'] ] = true;
		$hold_store_ids[ '' !== $name_key ? $name_key : strtolower( trim( $row['store_name'] ) ) ] = (int) $r['store_id'];
		if ( ! empty( $logo_link ) ) {
			dcn_sheet_logo_queue( $r['store_id'], $logo_link ); // 2.14.8: LINK ẢNH LOGO
		}
		// 2.14.6: a store page hidden because it had left the Sheet is back in the Sheet: show it again.
		if ( 'publish' !== get_post_status( $r['store_id'] ) && get_post_meta( $r['store_id'], '_dcn_orphan_off', true ) ) {
			wp_update_post( array( 'ID' => $r['store_id'], 'post_status' => 'publish' ) );
			delete_post_meta( $r['store_id'], '_dcn_orphan_off' );
			delete_post_meta( $r['store_id'], '_dcn_orphan' );
			delete_post_meta( $r['store_id'], '_dcn_redirect_to' );
		}
		if ( ! empty( $r['coupon_id'] ) ) {
			$keep[ $r['coupon_id'] ] = true;
			update_post_meta( $r['coupon_id'], '_dcn_sheet', 1 );
			dcn_sheet_code_changed( (int) $r['coupon_id'] );
			if ( 'draft' === get_post_status( $r['coupon_id'] ) && get_post_meta( $r['coupon_id'], '_dcn_sheet_off', true ) ) {
				wp_update_post( array( 'ID' => $r['coupon_id'], 'post_status' => 'publish' ) ); // back in the sheet
				delete_post_meta( $r['coupon_id'], '_dcn_sheet_off' );
			}
		}
	}
	// 2.19.0: stores whose change waits for the owner stay exactly as they are.
	foreach ( $hold_keep_ids as $sid ) {
		if ( $sid && get_post( $sid ) ) {
			$sheet_stores[ $sid ] = true;
			foreach ( dcn_hold_store_coupons( $sid ) as $cid ) {
				$keep[ $cid ] = true;
			}
		}
	}
	dcn_hold_save( $all_rows, $hold_now, $hold_store_ids, $hold_list, $hold_notes );
	$sum['waiting'] = count( $hold_list );
	// Codes the sheet put on the site but that are no longer in it: take offline (Drafts), never delete.
	if ( count( $keep ) >= max( 1, (int) floor( count( $all_rows ) * 0.5 ) ) ) { // safety: a half-empty download never wipes the site
		$sheet_coupons = get_posts(
			array(
				'post_type'      => 'dcn_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_dcn_sheet', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 1, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $sheet_coupons as $cid ) {
			if ( ! isset( $keep[ $cid ] ) ) {
				wp_update_post( array( 'ID' => $cid, 'post_status' => 'draft' ) );
				update_post_meta( $cid, '_dcn_sheet_off', 1 );
				++$sum['removed'];
			}
		}
	}
	$sum['no_code_fixed'] = dcn_no_code_offers_fix(); // 2.22.0
	if ( function_exists( 'dcn_title_mode_refresh' ) ) {
		$sum['renamed_pages'] = dcn_title_mode_refresh(); // 2.23.0: "Promo Codes" or "Deals" in the page name
	}
	update_option( 'dcn_sheet_store_ids', array_map( 'intval', array_keys( $sheet_stores ) ), false );
	update_option( 'dcn_sheet_dupes', $dupes, false );
	$sum['logos'] = dcn_sheet_logo_process( 5 ); // 2.14.8: a few LINK ẢNH LOGO per sync
	update_option( 'dcn_sheet_name_issues', $name_issues, false );
	// 2.14.6: store pages that are no longer in the Sheet (renamed or removed rows) are hidden; visitors of the old
	// address go to the store's current page (same website) or to the store list. Same safety as above.
	if ( count( $keep ) >= max( 1, (int) floor( count( $all_rows ) * 0.5 ) ) && count( $sheet_stores ) >= 10 ) {
		$sum['hidden'] = dcn_hide_orphan_stores( $sheet_stores );
	}
	if ( $new_ids ) {
		delete_option( 'dcn_media_done' ); // let the background picture job look at the new stores
	}
	dcn_bump_cache_version();

	// Pictures for new stores.
	if ( $new_ids && $fetch_now ) {
		$start = microtime( true );
		foreach ( $new_ids as $sid ) {
			if ( microtime( true ) - $start > 60 ) {
				break; // the rest are done by the next run / the background job
			}
			if ( ! has_post_thumbnail( $sid ) && get_post_meta( $sid, '_dcn_website', true ) ) {
				dcn_fetch_store_logo( $sid, '' );
			}
			dcn_fetch_store_media( $sid );
		}
	}
	$sum['new_ids'] = $new_ids;
	return dcn_sheet_log( $sum );
}

function dcn_sheet_log( $sum ) {
	$log = (array) get_option( 'dcn_sheet_log', array() );
	$row = $sum;
	unset( $row['new_ids'] );
	array_unshift( $log, $row );
	update_option( 'dcn_sheet_log', array_slice( $log, 0, 20 ), false );
	return $sum;
}

/* Twice a day by itself. */
add_filter( 'cron_schedules', 'dcn_sheet_cron_schedule' );
function dcn_sheet_cron_schedule( $s ) {
	$s['dcn_twice_daily'] = array( 'interval' => 12 * HOUR_IN_SECONDS, 'display' => 'Twice a day (DCENOVA)' );
	return $s;
}
add_action( 'init', 'dcn_sheet_schedule' );
function dcn_sheet_schedule() {
	$on = (bool) get_option( 'dcn_sheet_url' );
	$at = wp_next_scheduled( 'dcn_sheet_sync_event' );
	if ( $on && ! $at ) {
		wp_schedule_event( time() + 300, 'dcn_twice_daily', 'dcn_sheet_sync_event' );
	} elseif ( ! $on && $at ) {
		wp_clear_scheduled_hook( 'dcn_sheet_sync_event' );
	}
}
add_action( 'dcn_sheet_sync_event', 'dcn_sheet_cron_run' );
function dcn_sheet_cron_run() {
	if ( ! dcn_lock( 'sheet', 600 ) ) {
		return; // 2.14.1: the button run is still going.
	}
	dcn_sheet_sync( true );
	dcn_unlock( 'sheet' );
}

/* ---------- Admin page: Stores > Google Sheet ---------- */
add_action( 'admin_menu', 'dcn_sheet_menu' );
function dcn_sheet_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Google Sheet Sync', 'Google Sheet Sync', 'manage_options', 'dcn-sheet', 'dcn_sheet_page' );
}

add_action( 'admin_post_dcn_sheet_save', 'dcn_sheet_save' );
function dcn_sheet_save() {
	check_admin_referer( 'dcn_sheet' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	$url = esc_url_raw( trim( wp_unslash( $_POST['dcn_sheet_url'] ?? '' ) ) );
	if ( $url && ! dcn_sheet_csv_url( $url ) ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=dcn_store&page=dcn-sheet&dcn_sheet_msg=badlink' ) );
		exit;
	}
	update_option( 'dcn_sheet_url', $url, false );
	// 2.13: optional second tab with articles.
	$art = esc_url_raw( trim( wp_unslash( $_POST['dcn_articles_url'] ?? '' ) ) );
	update_option( 'dcn_articles_url', $art && dcn_sheet_csv_url( $art ) ? $art : '', false );
	// 2.14.1: optional link of the MÃ CLAUDE TÌM tab (empty = the main sheet, tab id 1008).
	$cl = esc_url_raw( trim( wp_unslash( $_POST['dcn_claude_offers_url'] ?? '' ) ) );
	update_option( 'dcn_claude_offers_url', $cl && dcn_sheet_csv_url( $cl ) ? $cl : '', false );
	// 2.13.7: optional update link (one-click plugin updates).
	$upd = esc_url_raw( trim( wp_unslash( $_POST['dcn_update_url'] ?? '' ) ) );
	if ( $upd !== (string) get_option( 'dcn_update_url', '' ) ) {
		update_option( 'dcn_update_url', preg_match( '#^https://#i', $upd ) ? $upd : '', false );
		delete_transient( 'dcn_update_manifest' );
		delete_site_transient( 'update_plugins' );
	}
	$back = admin_url( 'edit.php?post_type=dcn_store&page=dcn-sheet' );
	if ( $url && ! empty( $_POST['dcn_sync_now'] ) ) {
		if ( ! dcn_lock( 'sheet', 600 ) ) {
			wp_safe_redirect( add_query_arg( 'dcn_sheet_msg', 'busy', $back ) ); // 2.14.1: a sync is already running.
			exit;
		}
		$sum = dcn_sheet_sync( false );
		dcn_unlock( 'sheet' );
		if ( function_exists( 'dcn_articles_sync' ) ) {
			dcn_articles_sync();
		}
		if ( function_exists( 'dcn_claude_offers_sync' ) ) {
			dcn_claude_offers_sync();
		}
		if ( function_exists( 'dcn_owner_tests_sync' ) ) {
			dcn_owner_tests_sync(); // 2.16.2: tab KIỂM ĐỊNH MÃ RIÊNG on "Save & sync now" too
		}
		if ( function_exists( 'dcn_tips_sync' ) ) {
			dcn_tips_sync(); // 2.21.1: tab MẸO MUA on "Save & sync now" too
		}
		if ( function_exists( 'dcn_local_sync' ) ) {
			dcn_local_sync(); // 2.21.1: tab ĐOẠN NGÔN NGỮ KHÁC on "Save & sync now" too
		}
		// Pictures: the page carries on by itself (logos first, then banners & products).
		$ids = (array) ( $sum['new_ids'] ?? array() );
		$all = array_values( array_filter( (array) get_option( 'dcn_sheet_store_ids', array() ), function ( $id ) {
			return ! get_post_meta( $id, '_dcn_media_checked', true ) || ( ! has_post_thumbnail( $id ) && ! dcn_store_photo_id( $id ) );
		} ) );
		$need_logo = array_values( array_filter( array_merge( $ids, $all ), function ( $id ) {
			return ! has_post_thumbnail( $id );
		} ) );
		if ( $need_logo ) {
			dcn_queue_start( 'logo', $need_logo, array(), true, array_unique( array_merge( $ids, $all ) ) );
		} elseif ( $all ) {
			dcn_queue_start( 'media', $all );
		}
		$back = add_query_arg( 'dcn_sheet_msg', 'synced', $back );
	} else {
		$back = add_query_arg( 'dcn_sheet_msg', 'saved', $back );
	}
	wp_safe_redirect( $back );
	exit;
}

function dcn_sheet_page() {
	$url = (string) get_option( 'dcn_sheet_url', '' );
	$log = (array) get_option( 'dcn_sheet_log', array() );
	$msg = sanitize_key( $_GET['dcn_sheet_msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$next = wp_next_scheduled( 'dcn_sheet_sync_event' );
	?>
	<div class="wrap">
		<h1>Google Sheet Sync</h1>
		<?php if ( 'badlink' === $msg ) : ?>
			<div class="notice notice-error"><p>That is not a Google Sheets link. Copy the link from the address bar of the sheet.</p></div>
		<?php elseif ( 'busy' === $msg ) : ?>
			<div class="notice notice-warning"><p>A sync is already running. Wait a minute, then reload this page.</p></div>
		<?php elseif ( 'confirmed' === $msg ) : ?>
			<div class="notice notice-success"><p>Confirmed. The web now follows the Sheet for that change.</p></div>
		<?php elseif ( 'saved' === $msg ) : ?>
			<div class="notice notice-success"><p>Saved.</p></div>
		<?php elseif ( 'synced' === $msg && $log ) : ?>
			<div class="notice notice-<?php echo $log[0]['errors'] ? 'warning' : 'success'; ?>"><p><strong>Sync finished.</strong> <?php echo esc_html( dcn_sheet_summary( $log[0] ) ); ?></p></div>
		<?php endif; ?>
		<p>Your team adds brands to the Google Sheet; the site reads it <strong>twice a day</strong> by itself (or now, with the button).</p>
		<ul style="list-style:disc;margin-left:20px">
			<li><strong>New row</strong> &rarr; a new store and code are added; logo, banner and products are fetched from the brand's website.</li>
			<li><strong>Changed code, link, OFFER or GIẢM GIÁ KHÁC</strong> &rarr; waits for your confirmation (list below), then updated on the site.</li>
			<li><strong>Row deleted</strong> &rarr; waits for your confirmation, then the store leaves the web (nothing is deleted for good).</li>
			<li><strong>Confirm</strong> by writing a line in the Sheet tab XÁC NHẬN THAY ĐỔI (date, store, what you did) - checked every hour - or with the buttons below.</li>
			<li>Stores and codes added by hand in WordPress are never touched by the sync.</li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="var f=this;setTimeout(function(){f.querySelectorAll('[type=submit]').forEach(function(b){b.disabled=true;});},0);">
			<input type="hidden" name="action" value="dcn_sheet_save">
			<?php wp_nonce_field( 'dcn_sheet' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="dcn_sheet_url">Google Sheet link</label></th>
					<td><input type="url" class="large-text" id="dcn_sheet_url" name="dcn_sheet_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://docs.google.com/spreadsheets/d/.../edit">
					<p class="description">In Google Sheets: <em>Share &gt; General access &gt; Anyone with the link (Viewer)</em>. The first tab is read (or the tab open in the link).</p></td></tr>
				<tr><th scope="row"><label for="dcn_articles_url">Articles tab (optional)</label></th>
					<td><input type="url" class="large-text" id="dcn_articles_url" name="dcn_articles_url" value="<?php echo esc_attr( (string) get_option( 'dcn_articles_url', '' ) ); ?>" placeholder="https://docs.google.com/spreadsheets/d/.../edit#gid=...">
					<p class="description">Link of the <em>BÀI VIẾT</em> tab (open the tab, copy the address). Columns: <code>SLUG</code>, <code>TIÊU ĐỀ</code>, <code>LOẠI</code>, <code>SỰ KIỆN</code>, <code>MÔ TẢ</code>, <code>NỘI DUNG</code>, <code>CỬA HÀNG</code>, <code>ĐĂNG</code> (auto / draft), <code>TỪ KHOÁ ẢNH</code> (optional, English words for the article photo, e.g. <em>christmas gifts</em>). Drafts appear in the CẢNH BÁO report with a one-click publish link.
					<?php $al = (array) get_option( 'dcn_articles_last', array() ); if ( ! empty( $al['time'] ) ) { echo '<br>Last read: ' . esc_html( mysql2date( 'M j, H:i', $al['time'] ) ) . ' - new ' . (int) $al['new'] . ', updated ' . (int) $al['updated'] . ', published ' . (int) $al['published'] . ', drafts ' . (int) $al['drafts'] . ( $al['error'] ? ' - ' . esc_html( $al['error'] ) : '' ); } ?></p></td></tr>
				<tr><th scope="row"><label for="dcn_claude_offers_url">Offers found by Claude (optional)</label></th>
					<td><input type="url" class="large-text" id="dcn_claude_offers_url" name="dcn_claude_offers_url" value="<?php echo esc_attr( (string) get_option( 'dcn_claude_offers_url', '' ) ); ?>" placeholder="Empty = the MÃ CLAUDE TÌM tab of the sheet above">
					<p class="description">Codes, deals and free shipping that Claude found on each store's own website. Shown as <em>"Found on {Store}'s website {date}. Apply it at checkout to confirm."</em> A row marked <code>hết</code> moves to "recently expired offers" at the bottom of the store page; a row removed from the tab is taken off the site (kept as a draft). Your own partner codes always win over a row with the same code.
					<?php $cl = (array) get_option( 'dcn_claude_offers_last', array() ); if ( ! empty( $cl['time'] ) ) { echo '<br>Last read: ' . esc_html( mysql2date( 'M j, H:i', $cl['time'] ) ) . ' - new ' . (int) $cl['new'] . ', updated ' . (int) $cl['updated'] . ', taken off ' . (int) $cl['off'] . ', skipped ' . (int) $cl['skipped'] . ( ! empty( $cl['errors'] ) ? ' - ' . esc_html( implode( ' / ', array_slice( (array) $cl['errors'], 0, 3 ) ) ) : '' ); } ?>
					<?php $ot = (array) get_option( 'dcn_owner_tests_last', array() ); echo '<br>Cart tests of your own codes (tab KIỂM ĐỊNH MÃ RIÊNG): ' . ( ! empty( $ot['time'] ) ? 'last read ' . esc_html( mysql2date( 'M j, H:i', $ot['time'] ) ) . ' - rows ' . (int) ( $ot['rows'] ?? 0 ) . ', matched ' . (int) ( $ot['matched'] ?? 0 ) . ', updated ' . (int) ( $ot['updated'] ?? 0 ) . ( ! empty( $ot['errors'] ) ? ' - ' . esc_html( implode( ' / ', array_slice( (array) $ot['errors'], 0, 3 ) ) ) : '' ) : 'not read yet' ) . ( function_exists( 'dcn_owner_tests_url' ) ? ' - link: ' . esc_html( dcn_owner_tests_url() ? 'gid ' . ( preg_match( '/gid=(\d+)/', dcn_owner_tests_url(), $g ) ? $g[1] : '?' ) : 'none' ) : '' ); // 2.16.3 ?>
					<?php $lt = (array) get_option( 'dcn_local_last', array() ); echo '<br>Texts in another language (tab ĐOẠN NGÔN NGỮ KHÁC): ' . ( ! empty( $lt['time'] ) ? 'last read ' . esc_html( mysql2date( 'M j, H:i', $lt['time'] ) ) . ' - stores ' . (int) ( $lt['stores'] ?? 0 ) . ', changed ' . (int) ( $lt['changed'] ?? 0 ) . ', unknown stores ' . (int) ( $lt['skipped'] ?? 0 ) . ( ! empty( $lt['error'] ) ? ' - ' . esc_html( $lt['error'] ) : '' ) : 'not read yet' ); // 2.21.1 ?></p></td></tr>
				<tr><th scope="row"><label for="dcn_update_url">Plugin update link (optional)</label></th>
					<td><input type="url" class="large-text" id="dcn_update_url" name="dcn_update_url" value="<?php echo esc_attr( (string) get_option( 'dcn_update_url', '' ) ); ?>" placeholder="https://.../dcenova-update.json">
					<p class="description">Leave empty unless Claude gives you a link. With it, new versions of this plugin appear in <em>Plugins</em> with the normal <strong>Update now</strong> button - no zip upload.<?php $um = function_exists( 'dcn_update_manifest' ) ? dcn_update_manifest() : null; if ( $um ) { echo '<br>Latest version at the link: <strong>' . esc_html( $um['version'] ) . '</strong> (installed: ' . esc_html( DCN_VERSION ) . ').'; } ?></p></td></tr>
				<tr><th scope="row">Columns</th><td><p class="description">Required: <code>TÊN DỰ ÁN</code> (brand name). Used: <code>LINK REF</code>, <code>MÃ COUPON</code>, <code>OFFER COUPON</code> (or <code>OFFER</code>, e.g. 10% or $15), <code>MÃ DISCOUNT</code> + <code>OFFER DISCOUNT</code> (a second code: its own card; the only card when MÃ COUPON is empty), <code>NETWORK</code>. Optional extra columns: <code>DANH MỤC</code> (category, several with |), <code>WEBSITE</code> (needed when LINK REF is a short link like snwbl.io / goaff.pro), <code>KHU VỰC</code> (region), <code>HẾT HẠN</code> (expiry, YYYY-MM-DD).</p></td></tr>
			</table>
			<p>
				<?php submit_button( 'Save', 'secondary', 'dcn_save_only', false ); ?>
				<?php submit_button( 'Save & sync now', 'primary', 'dcn_sync_now', false ); ?>
			</p>
		</form>
		<?php dcn_hold_admin_box(); // 2.19.0 ?>
		<?php if ( $url && $next ) : ?>
			<p>Next automatic sync: <?php echo esc_html( wp_date( 'M j, H:i', $next ) ); ?> (runs by itself).</p>
		<?php endif; ?>
		<?php if ( $log ) : ?>
			<h2>Recent syncs</h2>
			<table class="widefat striped" style="max-width:900px"><thead><tr><th>When</th><th>Result</th></tr></thead><tbody>
			<?php foreach ( $log as $l ) : ?>
				<tr><td><?php echo esc_html( mysql2date( 'M j, H:i', $l['time'] ) ); ?></td><td><?php echo esc_html( dcn_sheet_summary( $l ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

function dcn_sheet_summary( $l ) {
	$t = sprintf( 'New stores: %d · New codes: %d · Updated: %d · Taken offline: %d.', $l['stores'], $l['created'], $l['updated'], $l['removed'] );
	if ( ! empty( $l['waiting'] ) ) {
		$t .= sprintf( ' Waiting for your confirmation: %d.', $l['waiting'] ); // 2.19.0
	}
	if ( ! empty( $l['new'] ) ) {
		$t .= ' New: ' . implode( ', ', array_slice( $l['new'], 0, 15 ) ) . ( count( $l['new'] ) > 15 ? '…' : '' ) . '.';
	}
	if ( ! empty( $l['errors'] ) ) {
		$t .= ' Problems: ' . implode( ' | ', array_slice( $l['errors'], 0, 5 ) );
	}
	return $t;
}


/** 2.15.5: true when one of the store's live Sheet offers still carries a code. */
function dcn_sheet_store_had_code( $store_id ) {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $store_id ),
				array( 'key' => '_dcn_sheet', 'value' => '1' ),
			),
		)
	);
	foreach ( $ids as $id ) {
		if ( '' !== trim( (string) get_post_meta( $id, '_dcn_code', true ) ) ) {
			return true;
		}
	}
	return false;
}

/** Title of a code whose saving is not known yet. */
function dcn_placeholder_title( $store ) {
	$store = trim( wp_strip_all_tags( (string) $store ) );
	return '' !== $store ? $store . ' Promo Code' : 'Promo Code';
}

/* ---------- 2.22.0: a store without a code never shows "Promo Code" / "Coupon Code" on an offer ---------- */

/** Title of a Sheet offer that has no code and no known saving: "Shop ULANZI Deals". */
function dcn_no_code_title( $store ) {
	$store = trim( wp_strip_all_tags( html_entity_decode( (string) $store, ENT_QUOTES, 'UTF-8' ) ) );
	return '' !== $store ? sprintf( 'Shop %s Deals', $store ) : 'Shop Deals';
}

/** Terms line of an offer without a code (the old default spoke of "the code"). */
function dcn_no_code_terms() {
	return 'Exclusions may apply - the store\'s own terms apply at checkout.';
}

/**
 * The honest title of an offer WITHOUT a code. Returns the title unchanged when it does not claim a code.
 * "ULANZI Promo Code" -> "Shop ULANZI Deals"; "20% Off Coupon Code" -> "20% Off";
 * "Promo Code - exclusive discount" -> "Exclusive Discount" is not guessed: a title that is only code words
 * (with the store name, dashes, "exclusive", "discount", "special") becomes "Shop {Store} Deals".
 * "No Code Needed" / "- No Code" / "without a code" are honest and stay.
 */
function dcn_no_code_fix_title( $title, $store ) {
	$t = trim( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) );
	// Words that say there is NO code are fine; look only at what is left.
	$probe = preg_replace( '/\b(no|without(?:\s+a)?|not\s+a)\s+(promo\s+|coupon\s+|discount\s+|voucher\s+)?codes?(\s+(needed|required))?\b/iu', ' ', $t );
	if ( ! preg_match( '/\bcodes?\b/iu', $probe ) ) {
		return $title;
	}
	$store_plain = trim( html_entity_decode( (string) $store, ENT_QUOTES, 'UTF-8' ) );
	$rest        = preg_replace( '/\b(promo|coupon|discount|voucher|exclusive|special|partner|dcenova|secret)?\s*codes?\b/iu', ' ', $probe );
	if ( '' !== $store_plain ) {
		$rest = str_ireplace( $store_plain, ' ', $rest );
	}
	$rest = trim( preg_replace( '/\s+/u', ' ', preg_replace( '/[^\p{L}\p{N}%$€£¥₹\s]+/u', ' ', $rest ) ) );
	// Nothing left but filler words -> the honest deal title.
	if ( '' === $rest || preg_match( '/^((exclusive|special|discount|discounts|offer|offers|deal|deals|our|the|a|an|with|for|use|get|and|&)\s*)+$/iu', $rest ) ) {
		return dcn_no_code_title( $store_plain );
	}
	// A real saving stays, without the code words: "20% Off Coupon Code" -> "20% Off".
	$clean = preg_replace( '/\s*[-–—:|·]?\s*\b(?:(?:use|with|enter)\s+)?(?:(?:our|the|a|an|this|exclusive|special|partner)\s+)*(?:promo|coupon|discount|voucher)?\s*codes?\b\s*[-–—:|·]?\s*/iu', ' ', $t );
	$clean = trim( preg_replace( '/\s{2,}/u', ' ', $clean ), " \t-–—:|·" );
	$clean = trim( preg_replace( '/^(?:at\s+(?:the\s+)?checkout\b\s*)?(?:(?:for|to\s+get)\s+)?/iu', '', $clean ) ); // "Use Code at Checkout for 10% Off" -> "10% Off"
	$clean = preg_replace_callback( '/^\p{Ll}/u', function ( $m ) { return mb_strtoupper( $m[0] ); }, $clean );
	return '' !== $clean ? $clean : dcn_no_code_title( $store_plain );
}

/**
 * 2.22.0: every live offer without a code whose title or terms still talk about a code is made honest.
 * Runs after each Sheet read, each MÃ CLAUDE TÌM read and once after the update. Returns how many offers changed.
 * The owner's rule (15/12): a store without a code must not show "Code" / "Promo Code" on any card or button.
 * (The page heading "X Coupons & Promo Codes" is the site-wide SEO name and is not changed here.)
 */
function dcn_no_code_offers_fix() {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => '_dcn_code', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_dcn_code', 'value' => '' ),
			),
		)
	);
	$changed = 0;
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( '' !== trim( (string) get_post_meta( $id, '_dcn_code', true ) ) ) {
			continue;
		}
		$store_id = (int) get_post_meta( $id, '_dcn_store_id', true );
		$store    = $store_id ? html_entity_decode( get_the_title( $store_id ), ENT_QUOTES, 'UTF-8' ) : '';
		$title    = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
		$new      = dcn_no_code_fix_title( $title, $store );
		if ( $new !== $title ) {
			// The store already has a LIVE offer with the honest title: take this copy off instead of showing it twice.
			// An old draft with that title is renamed out of the way, so the Sheet keeps finding this offer by its title.
			$twin = function_exists( 'dcn_find_post_by_title' ) ? (int) dcn_find_post_by_title( 'dcn_coupon', $new, $store_id ) : 0;
			if ( $twin && $twin !== $id ) {
				if ( 'publish' === get_post_status( $twin ) ) {
					wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
					update_post_meta( $id, '_dcn_note', 'Taken off on ' . dcn_today() . ': no code, and the store already has "' . $new . '".' );
					++$changed;
					continue;
				}
				wp_update_post( array( 'ID' => $twin, 'post_title' => $new . ' (old copy)' ) );
			}
			$post = array( 'ID' => $id, 'post_title' => $new );
			$desc = trim( (string) get_post_field( 'post_content', $id ) );
			if ( '' === $desc || preg_match( '/\b(use|enter|apply|type)\b[^.]*\bcode\b/i', $desc ) ) {
				$post['post_content'] = sprintf( 'Shop %s through this link to get the current offer.', $store );
			}
			wp_update_post( $post );
			update_post_meta( $id, '_dcn_no_code_title', $title . ' -> ' . $new . ' (' . dcn_today() . ')' );
			++$changed;
		}
		$terms = trim( (string) get_post_meta( $id, '_dcn_terms', true ) );
		if ( '' !== $terms && preg_match( '/\bchecks the code\b/i', $terms ) ) {
			update_post_meta( $id, '_dcn_terms', dcn_no_code_terms() );
			++$changed;
		}
	}
	if ( $changed ) {
		if ( function_exists( 'dcn_note_content_change' ) ) {
			dcn_note_content_change();
		}
		dcn_bump_cache_version();
	}
	update_option( 'dcn_no_code_fix_last', array( 'time' => current_time( 'mysql' ), 'changed' => $changed ), false );
	return $changed;
}

/* ---------- 2.14.6: store pages that are no longer in the Sheet ---------- */

/** Host of a URL without "www." (lower case), or ''. */
function dcn_plain_host( $url ) {
	return strtolower( preg_replace( '#^www\.#i', '', (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
}

/** Was this store made by an affiliate-network import (not the Sheet)? Those are left alone. */
function dcn_store_from_network( $store_id ) {
	foreach ( array_keys( (array) get_post_meta( $store_id ) ) as $key ) {
		if ( 0 === strpos( $key, '_dcn_net_' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Hide published store pages that no Sheet row points to any more. The old address keeps working: it sends visitors
 * (301) to the store's current page when one has the same website, else to the store list.
 *
 * @param array $sheet_stores store_id => true for every store in the Sheet.
 * @return int number of pages hidden now.
 */
function dcn_hide_orphan_stores( $sheet_stores ) {
	$live = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	// Safety: the Sheet must cover at least half of the published stores.
	if ( count( $sheet_stores ) < (int) floor( count( $live ) * 0.5 ) ) {
		return 0;
	}
	// 2.15.0: pages hidden by 2.14.6-2.14.9 (drafts) are removed the same way now.
	$old_drafts = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'draft',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_orphan_off', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$live = array_merge( $live, $old_drafts );
	$by_host = array();
	foreach ( array_keys( $sheet_stores ) as $sid ) {
		$h = dcn_plain_host( get_post_meta( $sid, '_dcn_website', true ) );
		if ( $h && ! isset( $by_host[ $h ] ) && 'publish' === get_post_status( $sid ) ) {
			$by_host[ $h ] = (int) $sid;
		}
	}
	$hidden = 0;
	foreach ( $live as $id ) {
		if ( isset( $sheet_stores[ $id ] ) || dcn_store_from_network( $id ) ) {
			continue;
		}
		$h      = dcn_plain_host( get_post_meta( $id, '_dcn_website', true ) );
		$target = ( $h && isset( $by_host[ $h ] ) ) ? $by_host[ $h ] : 0;
		update_post_meta( $id, '_dcn_redirect_to', $target ? $target : 'stores' );
		if ( ! get_post_meta( $id, '_dcn_orphan', true ) ) {
			update_post_meta( $id, '_dcn_orphan', dcn_today() );
		}
		update_post_meta( $id, '_dcn_orphan_off', 1 );
		dcn_remove_store( $id, $target );
		++$hidden;
	}
	if ( $hidden ) {
		dcn_bump_cache_version();
	}
	return $hidden;
}

/** Old address of a hidden store page → its current page (or the store list), permanent redirect. */
add_action( 'template_redirect', 'dcn_orphan_store_redirect', 0 );
function dcn_orphan_store_redirect() {
	if ( is_admin() ) {
		return;
	}
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! preg_match( '#/store/([^/]+)/?$#', $path, $m ) ) {
		return;
	}
	$slug = sanitize_title( rawurldecode( $m[1] ) );
	// 2.15.0: removed stores (moved to the bin, then deleted by WordPress) are remembered by their address.
	$map = (array) get_option( 'dcn_removed_store_paths', array() );
	if ( isset( $map[ $slug ] ) ) {
		$live = get_posts(
			array(
				'post_type'      => 'dcn_store',
				'name'           => $slug,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! $live ) {
			$to = $map[ $slug ];
			wp_safe_redirect( ( is_numeric( $to ) && 'publish' === get_post_status( (int) $to ) ) ? get_permalink( (int) $to ) : home_url( '/stores/' ), 301, 'DCENOVA' );
			exit;
		}
	}
	$old = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'name'           => $slug,
			'post_status'    => 'draft',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_orphan_off', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	if ( ! $old ) {
		return;
	}
	wp_safe_redirect( dcn_orphan_target_url( $old[0] ), 301, 'DCENOVA' );
	exit;
}

/** Where visitors of a hidden store go: its current page (same website) if live, else the store list. */
function dcn_orphan_target_url( $store_id ) {
	$to = get_post_meta( $store_id, '_dcn_redirect_to', true );
	return ( is_numeric( $to ) && 'publish' === get_post_status( (int) $to ) ) ? get_permalink( (int) $to ) : home_url( '/stores/' );
}

/** Report rows: pages hidden in the last 14 days, and Sheet rows skipped as duplicate names. */
function dcn_sheet_owner_report_rows() {
	$rows = array();
	$ids  = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'draft', 'trash' ),
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_orphan_off', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		if ( (string) get_post_meta( $id, '_dcn_orphan', true ) < dcn_add_days( dcn_today(), -14 ) ) {
			continue;
		}
		$where  = dcn_orphan_target_url( $id );
		$slug   = (string) get_post_meta( $id, '_dcn_orphan_slug', true );
		$slug   = '' !== $slug ? $slug : preg_replace( '/__trashed$/', '', (string) get_post_field( 'post_name', $id ) );
		$rows[] = array( 'STORE NOT IN SHEET', get_the_title( $id ), home_url( '/store/' . $slug . '/' ), 'Store removed from the web on ' . get_post_meta( $id, '_dcn_orphan', true ) . ' (no row in the Sheet any more; moved to the WordPress bin, deleted for good after 30 days). Its old address now goes to ' . $where . '. Do not run ads to the old address. Add the row back to the Sheet to put it on the web again.' );
	}
	foreach ( (array) get_option( 'dcn_sheet_name_issues', array() ) as $d ) {
		$why    = 'spaces' === $d['issue']
			? 'Sheet row ' . (int) $d['line'] . ': TÊN DỰ ÁN had extra spaces or invisible characters. The web removed them and shows "' . $d['name'] . '" - please fix the cell too.'
			: 'Sheet row ' . (int) $d['line'] . ': TÊN DỰ ÁN "' . $d['name'] . '" does not look like the store website ' . $d['site'] . ' - check the spelling (or the WEBSITE column).';
		$rows[] = array( 'NAME CHECK', $d['name'], (string) $d['site'], $why );
	}
	if ( function_exists( 'dcn_hold_report_rows' ) ) {
		$rows = array_merge( $rows, dcn_hold_report_rows() ); // 2.19.0
	}
	foreach ( (array) get_option( 'dcn_sheet_dupes', array() ) as $d ) {
		$rows[] = array( 'DUPLICATE NAME', $d['name'], '', 'Sheet row ' . (int) $d['line'] . ' has the same TÊN DỰ ÁN as an earlier row but another LINK REF' . ( $d['network'] ? ' (' . $d['network'] . ')' : '' ) . '. It was skipped so it does not overwrite the other link. Rename it, e.g. "' . $d['name'] . ' ' . ( $d['network'] ? $d['network'] : 'NETWORK' ) . '".' );
	}
	return $rows;
}

/* ---------- 2.14.7: store names follow the Sheet ---------- */

/** Name for comparing: no accents, invisible characters, entities, spaces or punctuation; lower case. */
function dcn_loose_name( $name ) {
	$name = html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );
	$name = remove_accents( preg_replace( '/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00AD}]/u', '', $name ) );
	return strtolower( preg_replace( '/[^a-z0-9]+/i', '', $name ) );
}

/** The one store (any status but trash) whose name is the same as $name apart from spaces, capitals and punctuation. */
function dcn_store_by_loose_name( $name ) {
	$key = dcn_loose_name( $name );
	if ( strlen( $key ) < 3 ) {
		return 0;
	}
	$map = &$GLOBALS['dcn_loose_map']; // emptied at the start of every sync
	if ( null === $map ) {
		$map = array();
		$ids = get_posts(
			array(
				'post_type'      => 'dcn_store',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$map[ dcn_loose_name( get_post_field( 'post_title', $id ) ) ][] = (int) $id;
		}
	}
	return ( isset( $map[ $key ] ) && 1 === count( $map[ $key ] ) ) ? $map[ $key ][0] : 0;
}

/** Make the store's title exactly the (cleaned) Sheet name. The address (slug) is kept. */
function dcn_store_follow_sheet_name( $store_id, $sheet_name ) {
	$clean = trim( preg_replace( '/\s+/u', ' ', str_replace( "\xC2\xA0", ' ', sanitize_text_field( $sheet_name ) ) ) );
	$now   = (string) get_post_field( 'post_title', $store_id );
	if ( '' === $clean || html_entity_decode( $now, ENT_QUOTES, 'UTF-8' ) === wp_specialchars_decode( $clean, ENT_QUOTES ) ) {
		return false;
	}
	$prev   = array_values( array_unique( array_merge( array( dcn_loose_name( $now ) ), (array) get_post_meta( $store_id, '_dcn_prev_names', true ) ) ) );
	update_post_meta( $store_id, '_dcn_prev_names', array_slice( array_filter( $prev ), 0, 5 ) );
	wp_update_post( array( 'ID' => $store_id, 'post_title' => $clean ) );
	$GLOBALS['dcn_loose_map'] = null;
	if ( function_exists( 'dcn_note_content_change' ) ) {
		dcn_note_content_change(); // the new name must show at once (page cache)
	}
	return true;
}

/**
 * 2.14.7: does a TÊN DỰ ÁN look wrong? 'spaces' = extra spaces / invisible characters were cleaned;
 * 'site' = no word of the name is in the website address (a typo such as "Lacemdae" for lacemade.com).
 * Names that are written another way but clearly the same brand pass: "Design Within Reach" for dwr.com (first
 * letters), "Full Shine Hair" for fullshine.net, "SEO bot" for seobotai.com.
 */
function dcn_sheet_name_issue( $name, $website, $dirty = false ) {
	if ( $dirty ) {
		return 'spaces';
	}
	$host = dcn_plain_host( $website );
	if ( '' === $host ) {
		return '';
	}
	$labels = array_filter( explode( '.', $host ), fn( $l ) => strlen( $l ) >= 2 && ! in_array( $l, array( 'com', 'net', 'org', 'co', 'io', 'ai', 'shop', 'store', 'us', 'uk', 'de', 'fr', 'in', 'ca', 'au', 'jp', 'it', 'za', 'ua', 'cn', 'vip', 'pro', 'so', 'app', 'www', 'en', 'sea', 'eu', 'example', 'test', 'local' ), true ) );
	$site   = strtolower( preg_replace( '/[^a-z0-9]/i', '', implode( '', $labels ) ) );
	$full   = dcn_loose_name( $name );
	if ( '' === $site || strlen( $full ) < 2 ) {
		return '';
	}
	if ( str_contains( $site, $full ) || str_contains( $full, $site ) ) {
		return '';
	}
	$words    = preg_split( '/[^a-z0-9]+/', strtolower( remove_accents( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
	$initials = '';
	foreach ( $words as $w ) {
		$initials .= $w[0];
		if ( strlen( $w ) >= 3 && ! in_array( $w, array( 'the', 'and', 'shop', 'store', 'official', 'company', 'with' ), true ) && str_contains( $site, $w ) ) {
			return '';
		}
	}
	if ( strlen( $initials ) >= 2 && str_contains( $site, $initials ) ) {
		return '';
	}
	return 'site';
}

/** 2.14.7: the one store page (not in trash) with this website whose name is not used by any Sheet row, or 0. */
function dcn_store_by_site_unclaimed( $website, $sheet_loose ) {
	$host = dcn_plain_host( $website );
	if ( '' === $host ) {
		return 0;
	}
	$found = array();
	$ids   = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		if ( dcn_plain_host( get_post_meta( $id, '_dcn_website', true ) ) === $host && ! isset( $sheet_loose[ dcn_loose_name( get_post_field( 'post_title', $id ) ) ] ) && ! dcn_store_from_network( $id ) ) {
			$found[] = (int) $id;
		}
	}
	return 1 === count( $found ) ? $found[0] : 0;
}

/** 2.14.7: the one store page that had this name before (renamed by the Sheet) and whose current name no row uses, or 0. */
function dcn_store_by_prev_name( $name, $sheet_loose ) {
	$key = dcn_loose_name( $name );
	if ( strlen( $key ) < 3 ) {
		return 0;
	}
	$found = array();
	$ids   = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_prev_names', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare'   => 'EXISTS',
		)
	);
	foreach ( $ids as $id ) {
		if ( in_array( $key, (array) get_post_meta( $id, '_dcn_prev_names', true ), true ) && ! isset( $sheet_loose[ dcn_loose_name( get_post_field( 'post_title', $id ) ) ] ) ) {
			$found[] = (int) $id;
		}
	}
	return 1 === count( $found ) ? $found[0] : 0;
}

/* ---------- 2.14.8: LINK ẢNH LOGO column ---------- */

/** Remember a logo link from the Sheet; it is downloaded a few at a time. A link already used (or failed) is not fetched again. */
function dcn_sheet_logo_queue( $store_id, $url ) {
	if ( ! preg_match( '#^https://#i', $url ) ) {
		return;
	}
	if ( get_post_meta( $store_id, '_dcn_sheet_logo_url', true ) === $url ) {
		return;
	}
	// 2.15.7: a link that failed is tried again after 7 days (the store's site may have been down or blocking).
	if ( get_post_meta( $store_id, '_dcn_sheet_logo_failed', true ) === $url && (string) get_post_meta( $store_id, '_dcn_sheet_logo_failed_on', true ) > dcn_add_days( dcn_today(), -7 ) ) {
		return;
	}
	update_post_meta( $store_id, '_dcn_sheet_logo_pending', $url );
}

/**
 * Download waiting logo links (at most $max, about 40 seconds). A logo (PNG/GIF/WebP, or a wide/small image)
 * becomes the store logo; a big photo (a product picture) becomes the store photo shown in place of a logo.
 *
 * @return int images saved.
 */
function dcn_sheet_logo_process( $max = 5 ) {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => $max,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_sheet_logo_pending', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare'   => 'EXISTS',
		)
	);
	if ( ! $ids ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$start = microtime( true );
	$saved = 0;
	foreach ( $ids as $id ) {
		if ( microtime( true ) - $start > 40 ) {
			break;
		}
		$url = (string) get_post_meta( $id, '_dcn_sheet_logo_pending', true );
		delete_post_meta( $id, '_dcn_sheet_logo_pending' );
		$ok = dcn_sheet_logo_save( $id, $url );
		if ( true === $ok ) {
			update_post_meta( $id, '_dcn_sheet_logo_url', $url );
			delete_post_meta( $id, '_dcn_sheet_logo_failed' );
			delete_post_meta( $id, '_dcn_sheet_logo_error' );
			++$saved;
		} else {
			update_post_meta( $id, '_dcn_sheet_logo_failed', $url );
			update_post_meta( $id, '_dcn_sheet_logo_error', is_wp_error( $ok ) ? $ok->get_error_message() : 'unknown error' );
			update_post_meta( $id, '_dcn_sheet_logo_failed_on', dcn_today() );
		}
	}
	if ( $saved ) {
		dcn_bump_cache_version();
		if ( function_exists( 'dcn_note_content_change' ) ) {
			dcn_note_content_change();
		}
	}
	return $saved;
}

/** Save one image from the Sheet: logo, or (big photo) the store photo. True or WP_Error. */
function dcn_sheet_logo_save( $store_id, $url ) {
	$tmp = dcn_download_url( $url, 15 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$mime = wp_get_image_mime( $tmp );
	if ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'bad_type', 'The link is not a PNG, JPG, GIF or WebP image.' );
	}
	$size = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$w    = $size ? (int) $size[0] : 0;
	$h    = $size ? (int) $size[1] : 0;
	if ( $w < 64 || $h < 32 ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'too_small', 'The image is too small (' . $w . 'x' . $h . ').' );
	}
	$ratio = $h ? $w / $h : 0;
	$photo = 'image/jpeg' === $mime && $w >= 500 && $h >= 500 && $ratio > 0.6 && $ratio < 1.7;
	if ( ! $photo ) {
		$info = function_exists( 'dcn_image_colour_info' ) ? dcn_image_colour_info( $tmp ) : array();
		$res  = dcn_sideload_logo_file( $store_id, $tmp, $mime );
		if ( true !== $res ) {
			return $res;
		}
		delete_post_meta( $store_id, '_dcn_logo_auto' ); // chosen by hand (in the Sheet): never replaced automatically
		update_post_meta( $store_id, '_dcn_logo_src', 'sheet' );
		update_post_meta( $store_id, '_dcn_logo_upsized', 1 );
		if ( ! empty( $info['bg'] ) ) {
			update_post_meta( $store_id, '_dcn_logo_bg', $info['bg'] );
		}
		if ( ! empty( $info['colour'] ) && ! get_post_meta( $store_id, '_dcn_brand_color_manual', true ) && ! get_post_meta( $store_id, '_dcn_brand_color', true ) ) {
			update_post_meta( $store_id, '_dcn_brand_color', $info['colour'] );
		}
		return true;
	}
	// A product picture: shown in place of the logo (cropped to the box), like the photos taken from store websites.
	$name = sanitize_title( get_post_field( 'post_title', $store_id ) );
	$aid  = media_handle_sideload(
		array(
			'name'     => ( $name ? $name : 'store' ) . '-photo.jpg',
			'tmp_name' => $tmp,
		),
		$store_id,
		get_post_field( 'post_title', $store_id )
	);
	if ( is_wp_error( $aid ) ) {
		wp_delete_file( $tmp );
		return $aid;
	}
	update_post_meta( $store_id, '_dcn_banner_id', $aid );
	if ( has_post_thumbnail( $store_id ) && 'site-icon' === get_post_meta( $store_id, '_dcn_logo_src', true ) ) {
		delete_post_thumbnail( $store_id ); // a tiny site icon is worse than a real photo
	}
	return true;
}

/** Report rows: LINK ẢNH LOGO that could not be used (last 14 days). */
function dcn_sheet_logo_report_rows() {
	$rows = array();
	$ids  = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_sheet_logo_failed', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare'   => 'EXISTS',
		)
	);
	foreach ( $ids as $id ) {
		if ( (string) get_post_meta( $id, '_dcn_sheet_logo_failed_on', true ) < dcn_add_days( dcn_today(), -14 ) ) {
			continue;
		}
		$rows[] = array( 'LOGO LINK FAILED', get_the_title( $id ), (string) get_post_meta( $id, '_dcn_sheet_logo_failed', true ), 'The image in LINK ẢNH LOGO could not be used: ' . get_post_meta( $id, '_dcn_sheet_logo_error', true ) . '. Put a direct link to a PNG/JPG/WebP image (from the brand\'s own website).' );
	}
	return $rows;
}

/**
 * 2.15.0: remove a store that left the Sheet: the store and its offers go to the WordPress bin (WordPress deletes
 * them for good after 30 days). Its address is remembered so old links still lead somewhere useful.
 */
function dcn_remove_store( $store_id, $target ) {
	$slug = preg_replace( '/__trashed$/', '', (string) get_post_field( 'post_name', $store_id ) );
	if ( '' !== $slug ) {
		$map          = (array) get_option( 'dcn_removed_store_paths', array() );
		$map[ $slug ] = $target ? (int) $target : 'stores';
		update_option( 'dcn_removed_store_paths', $map, false );
		update_post_meta( $store_id, '_dcn_orphan_slug', $slug );
	}
	$offers = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (int) $store_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $offers as $cid ) {
		wp_trash_post( $cid );
	}
	wp_trash_post( $store_id );
}

/* ---------- 2.15.7: every hour, the LINK ẢNH LOGO column (the rest of the Sheet stays twice a day) ---------- */

add_action( 'dcn_hourly_batch', 'dcn_sheet_logo_hourly', 9 );
/**
 * Reads the main tab and queues only logo links that are new or changed, then downloads a few. Nothing else of the
 * Sheet is imported here, so a store, a code or a page never changes outside the twice-a-day sync.
 */
function dcn_sheet_logo_hourly() {
	$url = (string) get_option( 'dcn_sheet_url', '' );
	$csv = $url ? dcn_sheet_csv_url( $url ) : '';
	if ( ! $csv || ! dcn_lock( 'sheet_logo_hourly', 600 ) ) {
		return;
	}
	// 2.15.7, once: links that failed with the old downloader (blocked as a robot) are tried again now.
	if ( ! get_option( 'dcn_2157_logo_retry' ) ) {
		foreach ( get_posts( array( 'post_type' => 'dcn_store', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 500, 'fields' => 'ids', 'meta_key' => '_dcn_sheet_logo_failed', 'meta_compare' => 'EXISTS' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			update_post_meta( $id, '_dcn_sheet_logo_failed_on', '2000-01-01' );
		}
		update_option( 'dcn_2157_logo_retry', 1, false );
	}
	// 2.24.0, once: the same for links refused because the store sent an AVIF image.
	if ( ! get_option( 'dcn_2240_logo_retry' ) ) {
		foreach ( get_posts( array( 'post_type' => 'dcn_store', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 500, 'fields' => 'ids', 'meta_key' => '_dcn_sheet_logo_failed', 'meta_compare' => 'EXISTS' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			update_post_meta( $id, '_dcn_sheet_logo_failed_on', '2000-01-01' );
		}
		update_option( 'dcn_2240_logo_retry', 1, false );
	}
	$rows = dcn_sheet_rows( $csv );
	if ( ! is_wp_error( $rows ) ) {
		foreach ( $rows as $row ) {
			$link = ( isset( $row['logo_url'] ) && preg_match( '#^https://\S+$#i', trim( $row['logo_url'] ) ) ) ? dcn_clean_url( $row['logo_url'] ) : '';
			if ( ! $link ) {
				continue;
			}
			$store_id = dcn_find_post_by_title( 'dcn_store', sanitize_text_field( $row['store_name'] ) );
			if ( $store_id ) {
				dcn_sheet_logo_queue( (int) $store_id, $link );
			}
		}
		dcn_sheet_logo_process( 5 );
	}
	dcn_unlock( 'sheet_logo_hourly' );
}

/* 2.15.7: MÃ CLAUDE TÌM every hour (was twice a day): a row marked "hết" leaves the store page within the hour. */
add_action( 'dcn_hourly_batch', 'dcn_claude_offers_hourly', 8 );
function dcn_claude_offers_hourly() {
	if ( function_exists( 'dcn_claude_offers_sync' ) ) {
		dcn_claude_offers_sync();
	}
	if ( function_exists( 'dcn_owner_tests_sync' ) ) {
		dcn_owner_tests_sync(); // 2.16.2: the owner's cart tests every hour as well (badge and button follow within the hour)
	}
}
