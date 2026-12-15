<?php
/**
 * 2.14.1: offers Claude finds on each store's own website - Google Sheet tab "MÃ CLAUDE TÌM".
 *
 * One row per offer. Columns (any order, accents optional):
 *   TÊN DỰ ÁN   store name, exactly as on the site (required)
 *   LOẠI        code / deal / free_shipping / signup / free_trial (also: mã, freeship, đăng ký, dùng thử)
 *   MÃ          the code (empty for a deal)
 *   ƯU ĐÃI      the offer title, e.g. "15% Off Sitewide" (required)
 *   MÔ TẢ       optional short description
 *   ĐIỀU KIỆN   terms (minimum order, new customers...)
 *   LINK NGUỒN  the page of the STORE's website where it was found (required, https)
 *   NGÀY TÌM    date first found
 *   NGÀY KIỂM   date last seen on the store's site (shown as "Found on ...'s website <date>")
 *   HẾT HẠN     expiry date (optional)
 *   KHU VỰC     region (optional)
 *   TRẠNG THÁI  "đang chạy" (live) / "hết" (ended -> 2.14.2: moves to "recently expired offers" at the bottom of the
 *               store page; a row removed from the tab is taken off the site as a draft)
 * A row removed from the tab = the offer is taken off the site (draft). Nothing is ever deleted.
 * The owner's own partner code always wins: a row with the same code for the same store is skipped.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** The tab's link: saved on Stores > Google Sheet Sync, else the main sheet with the default tab id (1008). */
function dcn_claude_offers_url() {
	$url = (string) get_option( 'dcn_claude_offers_url', '' );
	if ( '' === $url ) {
		$main = (string) get_option( 'dcn_sheet_url', '' );
		if ( preg_match( '#(https://docs\.google\.com/spreadsheets/d/[a-zA-Z0-9_-]+)#', $main, $m ) ) {
			$url = $m[1] . '/edit#gid=' . (int) apply_filters( 'dcn_claude_offers_gid', 1008 );
		}
	}
	return $url;
}

/** LOẠI text -> offer type key. */
function dcn_claude_type( $text, $code ) {
	$k   = dcn_sheet_key( $text );
	$map = array(
		'code'          => array( 'code', 'ma', 'ma giam gia', 'coupon', 'promo code' ),
		'deal'          => array( 'deal', 'sale', 'khuyen mai', 'uu dai' ),
		'free_shipping' => array( 'free shipping', 'free ship', 'freeship', 'mien phi van chuyen' ),
		'signup'        => array( 'signup', 'sign up', 'dang ky', 'newsletter', 'email' ),
		'free_trial'    => array( 'free trial', 'trial', 'dung thu' ),
	);
	foreach ( $map as $type => $words ) {
		if ( in_array( $k, $words, true ) || $k === str_replace( '_', ' ', $type ) ) {
			return dcn_normalise_type( $type, $code );
		}
	}
	return dcn_normalise_type( '', $code );
}

/** Read the tab. @return array|WP_Error */
function dcn_claude_offer_rows( $tab_url ) {
	$csv = dcn_sheet_csv_url( $tab_url );
	if ( ! $csv ) {
		return new WP_Error( 'claude_offers', 'Not a Google Sheets tab link.' );
	}
	$res = wp_remote_get( $csv, array( 'timeout' => 25, 'redirection' => 5 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || false !== stripos( $body, '<html' ) ) {
		return new WP_Error( 'claude_offers', 'Could not read the MÃ CLAUDE TÌM tab.' );
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	// 2.15.6: the owner may keep a note row ("MỤC ĐÍCH TAB NÀY") above the column names: the header is the first
	// of the top 5 rows that has a TÊN DỰ ÁN column. 2.15.7: shared helper (same rule for every tab).
	list( $header, $header_row ) = dcn_csv_find_header( $fh, array( 'ten du an', 'cua hang', 'store' ) );
	if ( ! $header ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array();
	}
	$keys = array_map( 'dcn_sheet_key', $header );
	$map  = array(
		'store'   => array( 'ten du an', 'cua hang', 'store' ),
		'type'    => array( 'loai', 'type' ),
		'code'    => array( 'ma', 'ma coupon', 'code' ),
		'title'   => array( 'uu dai', 'offer', 'title' ),
		'desc'    => array( 'mo ta', 'description' ),
		'terms'   => array( 'dieu kien', 'terms' ),
		'source'  => array( 'link nguon', 'nguon', 'source' ),
		'found'   => array( 'ngay tim', 'found' ),
		'checked' => array( 'ngay kiem', 'checked' ),
		'expiry'  => array( 'het han', 'expiry' ),
		'region'  => array( 'khu vuc', 'region' ),
		'status'  => array( 'trang thai', 'status' ),
	);
	$col = array();
	foreach ( $map as $f => $names ) {
		foreach ( $names as $n ) {
			$i = array_search( $n, $keys, true );
			if ( false !== $i ) {
				$col[ $f ] = $i;
				break;
			}
		}
	}
	if ( ! isset( $col['store'], $col['title'], $col['source'] ) ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'claude_offers', 'The MÃ CLAUDE TÌM tab needs TÊN DỰ ÁN, ƯU ĐÃI and LINK NGUỒN columns.' );
	}
	$tcol = function_exists( 'dcn_test_columns' ) ? dcn_test_columns( $header ) : array(); // 2.16.0: 🧪 cart-test columns
	$rows = array();
	$line = $header_row; // 2.15.6: real Sheet row numbers when a note row is above the column names
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		++$line;
		$row = array( 'line' => $line );
		foreach ( array_keys( $map ) as $f ) {
			$row[ $f ] = isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? trim( (string) $cells[ $col[ $f ] ] ) : '';
		}
		foreach ( array( 'test_result' => 'result', 'test_date' => 'date', 'test_example' => 'example', 'claim' => 'claim' ) as $f => $t ) {
			$row[ $f ] = isset( $tcol[ $t ], $cells[ $tcol[ $t ] ] ) ? trim( (string) $cells[ $tcol[ $t ] ] ) : '';
		}
		if ( '' === $row['store'] || '' === $row['title'] ) {
			continue;
		}
		$rows[] = $row;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $rows;
}

/** 2.15.7: does another live offer of the store (not this one) already use this title? */
function dcn_claude_title_taken( $store_id, $title, $exclude = 0 ) {
	$others = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'post__not_in'   => $exclude ? array( $exclude ) : array(),
			'meta_query'     => array( array( 'key' => '_dcn_store_id', 'value' => $store_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $others as $oid ) {
		if ( get_post_meta( $oid, '_dcn_claude', true ) && ! get_post_meta( $oid, '_dcn_sheet', true ) ) {
			continue; // two of Claude's own rows: the tab already tells them apart
		}
		$exp = (string) get_post_meta( $oid, '_dcn_expiry', true );
		if ( '' !== $exp && $exp < dcn_today() ) {
			continue;
		}
		if ( 0 === strcasecmp( trim( html_entity_decode( get_the_title( $oid ), ENT_QUOTES, 'UTF-8' ) ), trim( $title ) ) ) {
			return true;
		}
	}
	return false;
}

/** Is the row marked as gone? */
function dcn_claude_row_gone( $status ) {
	return in_array( dcn_sheet_key( $status ), array( 'het', 'het han', 'gone', 'ended', 'khong con', 'ngung' ), true );
}

/** Create / update / take off the Claude offers. @return array summary. */
function dcn_claude_offers_sync() {
	$sum = array( 'new' => 0, 'updated' => 0, 'off' => 0, 'skipped' => 0, 'errors' => array() );
	$url = dcn_claude_offers_url();
	if ( '' === $url || ! dcn_lock( 'claude_offers', 600 ) ) {
		return $sum;
	}
	$rows = dcn_claude_offer_rows( $url );
	if ( is_wp_error( $rows ) ) {
		dcn_unlock( 'claude_offers' );
		$sum['errors'][] = $rows->get_error_message();
		update_option( 'dcn_claude_offers_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	$seen = array();
	foreach ( $rows as $row ) {
		$store_id = dcn_store_id_from( $row['store'] );
		$source   = dcn_clean_url( $row['source'] );
		if ( ! $store_id ) {
			$sum['errors'][] = 'Line ' . $row['line'] . ': store "' . $row['store'] . '" is not on the site.';
			++$sum['skipped'];
			continue;
		}
		if ( ! $source ) {
			$sum['errors'][] = 'Line ' . $row['line'] . ': LINK NGUỒN is missing.';
			++$sum['skipped'];
			continue;
		}
		$code = sanitize_text_field( $row['code'] );
		$type = dcn_claude_type( $row['type'], $code );
		$key  = md5( $store_id . '|' . strtolower( '' !== $code ? 'code:' . $code : 'title:' . $row['title'] ) );
		// The owner's own partner code for the same store wins.
		if ( '' !== $code ) {
			$partner = get_posts(
				array(
					'post_type'      => 'dcn_coupon',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array( 'key' => '_dcn_store_id', 'value' => $store_id ),
						array( 'key' => '_dcn_code', 'value' => $code ),
						array( 'key' => '_dcn_claude', 'compare' => 'NOT EXISTS' ),
					),
				)
			);
			if ( $partner ) {
				++$sum['skipped'];
				continue;
			}
		}
		$seen[] = $key;
		$found  = get_posts(
			array(
				'post_type'      => 'dcn_coupon',
				'post_status'    => array( 'publish', 'draft', 'pending', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_dcn_claude_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'cache_results'  => false,
			)
		);
		$gone  = dcn_claude_row_gone( $row['status'] );
		$name  = html_entity_decode( get_the_title( $store_id ), ENT_QUOTES, 'UTF-8' );
		$desc  = '' !== $row['desc'] ? $row['desc'] : sprintf( 'Found on %s\'s official website. Apply it at checkout to confirm it works for your order.', $name );
		$title = sanitize_text_field( $row['title'] );
		// 2.15.7: same title as another live offer of this store (Lacemade: the owner's "15% Off Your Order" code and
		// LACEMADE15 found on Lacemade's site): Claude's card says where its code comes from, so shoppers can tell them apart.
		if ( ! $gone && dcn_claude_title_taken( $store_id, $title, $found ? (int) $found[0] : 0 ) ) {
			$title .= ' ' . ( '' !== $code ? sprintf( '(Public Code From %s\'s Website)', $name ) : sprintf( '(On %s\'s Website)', $name ) );
		}
		// 2.15.7: the tab is read every hour - a row that did not change is not written again (no cache purge).
		$hash = md5( wp_json_encode( array( $title, $desc, $type, $code, $source, $row['terms'], $row['region'], $row['expiry'], $row['checked'], $row['found'], $gone, $row['test_result'], $row['test_date'], $row['test_example'], $row['claim'] ) ) );
		if ( $found ) {
			$id     = (int) $found[0];
			$status = get_post_status( $id );
			if ( in_array( $status, array( 'publish', 'pending' ), true ) && get_post_meta( $id, '_dcn_claude_hash', true ) === $hash && ! get_post_meta( $id, '_dcn_sheet', true ) ) {
				continue; // nothing changed since the last read
			}
			// 2.14.2: never touch an offer the owner deleted, or one that became the owner's own Sheet code.
			if ( 'trash' === $status ) {
				++$sum['skipped'];
				continue;
			}
			if ( get_post_meta( $id, '_dcn_sheet', true ) ) {
				delete_post_meta( $id, '_dcn_claude' );
				delete_post_meta( $id, '_dcn_claude_key' );
				++$sum['skipped'];
				continue;
			}
			if ( $gone ) {
				// 2.14.2: ended offers stay on the store page, in "recently expired offers" (like the owner's codes).
				$exp = (string) get_post_meta( $id, '_dcn_expiry', true );
				if ( 'publish' === $status && ( '' === $exp || $exp >= dcn_today() ) ) {
					update_post_meta( $id, '_dcn_expiry', dcn_add_days( dcn_today(), -1 ) );
					update_post_meta( $id, '_dcn_claude_ended', 1 );
					++$sum['off'];
				}
				update_post_meta( $id, '_dcn_claude_hash', $hash );
				continue;
			}
			delete_post_meta( $id, '_dcn_claude_ended' );
			$upd = array(
				'ID'           => $id,
				'post_title'   => $title,
				'post_content' => wp_kses_post( $desc ),
			);
			// Back on the site only if this sync took it off. Codes hidden after "did not work" votes (pending)
			// and offers the owner put to draft stay as they are.
			if ( 'draft' === $status && get_post_meta( $id, '_dcn_claude_off', true ) ) {
				$upd['post_status'] = 'publish';
				delete_post_meta( $id, '_dcn_claude_off' );
			}
			wp_update_post( $upd );
			++$sum['updated'];
		} else {
			if ( $gone ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => 'dcn_coupon',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => wp_kses_post( $desc ),
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_dcn_claude', 1 );
			update_post_meta( $id, '_dcn_claude_key', $key );
			update_post_meta( $id, '_dcn_store_id', $store_id );
			$cats = wp_get_object_terms( $store_id, 'dcn_category', array( 'fields' => 'ids' ) );
			if ( $cats && ! is_wp_error( $cats ) ) {
				wp_set_object_terms( $id, array_map( 'intval', $cats ), 'dcn_category' );
			}
			++$sum['new'];
		}
		update_post_meta( $id, '_dcn_type', $type );
		update_post_meta( $id, '_dcn_code', $code );
		update_post_meta( $id, '_dcn_source', $source );
		update_post_meta( $id, '_dcn_terms', sanitize_textarea_field( '' !== $row['terms'] ? $row['terms'] : ( '' !== $code ? 'Exclusions may apply - the store checks the code at checkout.' : dcn_no_code_terms() ) ) );
		update_post_meta( $id, '_dcn_region', sanitize_text_field( $row['region'] ) );
		update_post_meta( $id, '_dcn_expiry', dcn_parse_date( $row['expiry'] ) );
		$checked = dcn_parse_date( '' !== $row['checked'] ? $row['checked'] : $row['found'] );
		update_post_meta( $id, '_dcn_verified', $checked ? $checked : dcn_today() );
		update_post_meta( $id, '_dcn_claude_hash', $hash );
		if ( function_exists( 'dcn_test_save' ) ) {
			dcn_test_save( $id, $row['test_result'], $row['test_date'], $row['test_example'] ); // 2.16.0: the cart-test log
			dcn_claim_save( $id, $row['claim'] ); // 2.16.1: how the shopper gets it
		}
		if ( function_exists( 'dcn_event_expire_offer' ) ) {
			dcn_event_expire_offer( $id ); // 2.15.5: an offer named after an event that is over stays expired
		}
	}
	// Offers no longer in the tab: off the site (kept as drafts).
	// 2.14.2: same safety as the main sheet - a half-empty download never takes Claude's offers off.
	$live_count = count( get_posts( array( 'post_type' => 'dcn_coupon', 'post_status' => 'publish', 'posts_per_page' => 500, 'fields' => 'ids', 'meta_key' => '_dcn_claude', 'meta_value' => '1' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( count( $seen ) < (int) floor( $live_count * 0.5 ) ) {
		$sum['errors'][] = 'The MÃ CLAUDE TÌM tab has far fewer offers than the site (' . count( $seen ) . ' / ' . $live_count . ') - nothing was taken off. Check the tab.';
		dcn_unlock( 'claude_offers' );
		update_option( 'dcn_claude_offers_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		if ( $sum['new'] || $sum['updated'] ) {
			dcn_bump_cache_version();
		}
		return $sum;
	}
	$live = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_claude', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $live as $id ) {
		if ( get_post_meta( $id, '_dcn_sheet', true ) ) {
			continue; // the owner's own code now - not Claude's to take off.
		}
		if ( ! in_array( (string) get_post_meta( $id, '_dcn_claude_key', true ), $seen, true ) ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			update_post_meta( $id, '_dcn_claude_off', 1 );
			++$sum['off'];
		}
	}
	dcn_no_code_offers_fix(); // 2.22.0: an offer without a code never says "Code"
	if ( function_exists( 'dcn_title_mode_refresh' ) ) {
		dcn_title_mode_refresh(); // 2.23.0: cart tests decide "Promo Codes" or "Deals" in the page name
	}
	dcn_unlock( 'claude_offers' );
	update_option( 'dcn_claude_offers_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
	if ( $sum['new'] || $sum['updated'] || $sum['off'] ) {
		dcn_bump_cache_version();
	}
	return $sum;
}
add_action( 'dcn_sheet_sync_event', 'dcn_claude_offers_sync', 25 );

/* The report for the Google Sheet: lines of the tab that could not be used. */
function dcn_claude_offers_report_rows() {
	$last = (array) get_option( 'dcn_claude_offers_last', array() );
	$rows = array();
	foreach ( array_slice( (array) ( $last['errors'] ?? array() ), 0, 20 ) as $err ) {
		$rows[] = array( 'CLAUDE OFFER SKIPPED', '', '', $err );
	}
	// 2.16.0: the KIỂM ĐỊNH MÃ RIÊNG tab could not be read (same report type, so the CẢNH BÁO tab needs no change).
	$tests = (array) get_option( 'dcn_owner_tests_last', array() );
	foreach ( array_slice( (array) ( $tests['errors'] ?? array() ), 0, 5 ) as $err ) {
		$rows[] = array( 'CLAUDE OFFER SKIPPED', '', '', $err );
	}
	return $rows;
}
