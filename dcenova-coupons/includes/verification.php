<?php
/**
 * 2.16.0: the cart-test log ("sổ kiểm định").
 *
 * Claude (and the owner) try each code in a real cart, without paying, and write the result in the Google Sheet:
 *   - tab "MÃ CLAUDE TÌM" (codes Claude found on the store's site) - columns 🧪 KẾT QUẢ KIỂM ĐỊNH, 🧪 NGÀY THỬ GIỎ;
 *   - tab "KIỂM ĐỊNH MÃ RIÊNG" (the owner's own partner codes, default tab id 1016) - same columns, matched by store
 *     name (TÊN DỰ ÁN) and code (MÃ RIÊNG).
 * Optional column "🧪 VÍ DỤ GIỎ (tiếng Anh, web hiện)": one short English line shown under the offer
 * (e.g. "Tried on a $68 dress: -$10.20").
 *
 * What the site does with it:
 *   - the green badge now reads "Cart-tested" and shows only when the code applied in a cart in the last 7 days;
 *   - a code that did not apply in the last test shows "Didn't apply in our cart test on <date> - re-checking"
 *     (it is NOT hidden: the owner decides);
 *   - the store's "Up to X% off" never comes from a code that failed its last test.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Header key without emoji or signs: "🧪 KẾT QUẢ KIỂM ĐỊNH" -> "ket qua kiem dinh". */
function dcn_test_hkey( $h ) {
	$k = dcn_sheet_key( $h );
	$k = preg_replace( '/[^a-z0-9 ]+/', ' ', $k );
	return trim( preg_replace( '/\s+/', ' ', $k ) );
}

/**
 * The result cell -> short key: ok, cond (works with conditions), nobetter (works but no better than without it),
 * untested, retry (re-checking after a failed try), fail, expired. '' = empty / unknown.
 */
function dcn_test_result_key( $text ) {
	$t = trim( (string) $text );
	if ( '' === $t ) {
		return '';
	}
	$emoji = array(
		'✅' => 'ok',
		'⚠' => 'cond',
		'➖' => 'nobetter',
		'❓' => 'untested',
		'⏳' => 'retry',
		'❌' => 'fail',
		'🕓' => 'expired',
	);
	foreach ( $emoji as $e => $key ) {
		if ( 0 === strpos( $t, $e ) ) {
			return $key;
		}
	}
	$k     = dcn_test_hkey( $t );
	$words = array(
		'chay co dieu kien'        => 'cond',
		'chay nhung khong loi hon' => 'nobetter',
		'chua thu gio'             => 'untested',
		'dang kiem lai'            => 'retry',
		'khong ap duoc'            => 'fail',
		'het han'                  => 'expired',
		'chay'                     => 'ok',
	);
	foreach ( $words as $w => $key ) {
		if ( 0 === strpos( $k, $w ) ) {
			return $key;
		}
	}
	return '';
}

/** The code went through in the cart (with or without conditions). */
function dcn_test_applied( $key ) {
	return in_array( $key, array( 'ok', 'cond', 'nobetter' ), true );
}

/** The code did not go through in the last cart test. */
function dcn_test_failed( $key ) {
	return in_array( $key, array( 'retry', 'fail' ), true );
}

/** How many days a cart test keeps the "Cart-tested" badge. */
function dcn_test_days() {
	return max( 1, (int) apply_filters( 'dcn_test_days', 7 ) );
}

/** Applied in a cart within the last 7 days? */
function dcn_cart_tested( $coupon_id ) {
	$key  = (string) get_post_meta( $coupon_id, '_dcn_test_result', true );
	$date = (string) get_post_meta( $coupon_id, '_dcn_test_date', true );
	return dcn_test_applied( $key ) && dcn_within_days( $date, dcn_test_days() );
}

/** Save the test of one offer. Returns true when something changed. */
function dcn_test_save( $coupon_id, $result_text, $date_text, $example = '' ) {
	$key  = dcn_test_result_key( $result_text );
	$date = '' !== $key ? dcn_parse_date( $date_text ) : '';
	$ex   = sanitize_text_field( (string) $example );
	if ( function_exists( 'mb_substr' ) ) {
		$ex = mb_substr( $ex, 0, 160 );
	}
	// 2.23.0: count failed cart tests in a row (a new test date only), so one failed test never renames the page.
	if ( '' !== $date && (string) get_post_meta( $coupon_id, '_dcn_test_date', true ) !== $date ) {
		if ( dcn_test_failed( $key ) ) {
			update_post_meta( $coupon_id, '_dcn_test_fail_run', (int) get_post_meta( $coupon_id, '_dcn_test_fail_run', true ) + 1 );
		} elseif ( dcn_test_applied( $key ) ) {
			delete_post_meta( $coupon_id, '_dcn_test_fail_run' );
		}
	}
	$new     = array( '_dcn_test_result' => $key, '_dcn_test_date' => $date, '_dcn_test_cart' => $ex );
	$changed = false;
	foreach ( $new as $meta => $value ) {
		if ( (string) get_post_meta( $coupon_id, $meta, true ) === $value ) {
			continue;
		}
		$changed = true;
		if ( '' === $value ) {
			delete_post_meta( $coupon_id, $meta );
		} else {
			update_post_meta( $coupon_id, $meta, $value );
		}
	}
	return $changed;
}

/** The short line shown with the offer: "Cart-tested Dec 14, 2026" / "Didn't apply in our cart test on ..." / ''. */
function dcn_test_note( $coupon_id ) {
	$key  = (string) get_post_meta( $coupon_id, '_dcn_test_result', true );
	$date = (string) get_post_meta( $coupon_id, '_dcn_test_date', true );
	if ( '' === $date ) {
		return '';
	}
	if ( dcn_cart_tested( $coupon_id ) ) {
		return 'Cart-tested ' . dcn_format_date( $date );
	}
	if ( dcn_test_failed( $key ) && dcn_within_days( $date, 30 ) ) {
		return sprintf( 'Didn\'t apply in our cart test on %s - re-checking', dcn_format_date( $date ) );
	}
	return '';
}

/** The English cart example, only while the test is fresh. */
function dcn_test_example( $coupon_id ) {
	if ( ! dcn_cart_tested( $coupon_id ) ) {
		return '';
	}
	return (string) get_post_meta( $coupon_id, '_dcn_test_cart', true );
}

/** Column positions of the three test columns in a header row (keys compared without emoji). */
function dcn_test_columns( $header ) {
	$keys = array_map( 'dcn_test_hkey', (array) $header );
	$col  = array();
	foreach ( $keys as $i => $k ) {
		if ( ! isset( $col['result'] ) && 'ket qua kiem dinh' === $k ) {
			$col['result'] = $i;
		} elseif ( ! isset( $col['date'] ) && 'ngay thu gio' === $k ) {
			$col['date'] = $i;
		} elseif ( ! isset( $col['example'] ) && 0 === strpos( $k, 'vi du gio' ) ) {
			$col['example'] = $i;
		} elseif ( ! isset( $col['claim'] ) && 'cach nhan' === $k ) {
			$col['claim'] = $i; // 2.16.1
		}
	}
	return $col;
}

/* ---------- Tab "KIỂM ĐỊNH MÃ RIÊNG": tests of the owner's own codes ---------- */

/** The tab's link: option dcn_owner_tests_url, else the main sheet with tab id 1016. */
function dcn_owner_tests_url() {
	$url = (string) get_option( 'dcn_owner_tests_url', '' );
	if ( '' === $url ) {
		// 2.16.3: the main sheet link, else the MÃ CLAUDE TÌM link (same spreadsheet). A published "/d/e/…" link is skipped.
		foreach ( array( (string) get_option( 'dcn_sheet_url', '' ), (string) get_option( 'dcn_claude_offers_url', '' ) ) as $main ) {
			if ( preg_match( '#(https://docs\.google\.com/spreadsheets/d/(?!e/)[a-zA-Z0-9_-]{20,})#', $main, $m ) ) {
				$url = $m[1] . '/edit#gid=' . (int) apply_filters( 'dcn_owner_tests_gid', 1016 );
				break;
			}
		}
	}
	return $url;
}

/** Parse the tab's CSV text. @return array|WP_Error rows with store, code, result, date, example, line. */
function dcn_owner_test_rows_from_csv( $body ) {
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, (string) $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	list( $header, $header_row ) = dcn_csv_find_header( $fh, array( 'ten du an' ) );
	if ( ! $header ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'owner_tests', 'The KIỂM ĐỊNH MÃ RIÊNG tab has no TÊN DỰ ÁN column.' );
	}
	$keys = array_map( 'dcn_test_hkey', $header );
	$col  = dcn_test_columns( $header );
	$col['store'] = array_search( 'ten du an', $keys, true );
	foreach ( array( 'ma rieng', 'ma coupon', 'ma' ) as $n ) {
		$i = array_search( $n, $keys, true );
		if ( false !== $i ) {
			$col['code'] = $i;
			break;
		}
	}
	if ( ! isset( $col['code'], $col['result'] ) ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'owner_tests', 'The KIỂM ĐỊNH MÃ RIÊNG tab needs MÃ RIÊNG and KẾT QUẢ KIỂM ĐỊNH columns.' );
	}
	$rows = array();
	$line = $header_row;
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		++$line;
		$row = array( 'line' => $line );
		foreach ( array( 'store', 'code', 'result', 'date', 'example', 'claim' ) as $f ) {
			$row[ $f ] = isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? trim( (string) $cells[ $col[ $f ] ] ) : '';
		}
		if ( '' === $row['store'] || '' === $row['code'] ) {
			continue;
		}
		$rows[] = $row;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $rows;
}

/** Download and read the tab. @return array|WP_Error */
function dcn_owner_test_rows( $tab_url ) {
	$csv = dcn_sheet_csv_url( $tab_url );
	if ( ! $csv ) {
		return new WP_Error( 'owner_tests', 'Not a Google Sheets tab link.' );
	}
	$res = wp_remote_get( $csv, array( 'timeout' => 25, 'redirection' => 5 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || false !== stripos( $body, '<html' ) ) {
		return new WP_Error( 'owner_tests', 'Could not read the KIỂM ĐỊNH MÃ RIÊNG tab.' );
	}
	return dcn_owner_test_rows_from_csv( $body );
}

/** Hourly, after the main sheet: copy the test results onto the owner's own codes. */
function dcn_owner_tests_sync() {
	$sum = array( 'rows' => 0, 'matched' => 0, 'updated' => 0, 'errors' => array() );
	$url = dcn_owner_tests_url();
	if ( '' === $url ) {
		$sum['errors'][] = 'No link for the KIỂM ĐỊNH MÃ RIÊNG tab (main Google Sheet link missing).';
		update_option( 'dcn_owner_tests_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	if ( ! dcn_lock( 'owner_tests', 600 ) ) {
		return $sum;
	}
	$missing = array();
	$rows = dcn_owner_test_rows( $url );
	if ( is_wp_error( $rows ) ) {
		$sum['errors'][] = $rows->get_error_message();
	} else {
		$sum['rows'] = count( $rows );
		foreach ( $rows as $row ) {
			$store_id = dcn_store_id_from( $row['store'] );
			if ( ! $store_id ) {
				continue; // a store not on the site: nothing to show (the main sheet already reports it)
			}
			$found = false;
			$ids = get_posts(
				array(
					'post_type'      => 'dcn_coupon',
					'post_status'    => array( 'publish', 'pending', 'draft' ),
					'posts_per_page' => 20,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array( 'key' => '_dcn_store_id', 'value' => $store_id ),
						array( 'key' => '_dcn_sheet', 'compare' => 'EXISTS' ),
					),
				)
			);
			foreach ( $ids as $id ) {
				if ( 0 !== strcasecmp( trim( (string) get_post_meta( $id, '_dcn_code', true ) ), $row['code'] ) ) {
					continue;
				}
				$found   = true;
				++$sum['matched'];
				$changed = dcn_test_save( $id, $row['result'], $row['date'], $row['example'] );
				if ( dcn_claim_save( $id, $row['claim'] ) || $changed ) {
					++$sum['updated'];
				}
			}
			if ( ! $found && '' !== dcn_test_result_key( $row['result'] ) && 'untested' !== dcn_test_result_key( $row['result'] ) ) {
				$missing[] = $row['store'] . ' (' . $row['code'] . ')'; // tested, but no code of the owner with that code on the site
			}
		}
		if ( $missing ) {
			$sum['errors'][] = 'KIỂM ĐỊNH MÃ RIÊNG: no matching owner code on the site for ' . implode( ', ', array_slice( $missing, 0, 5 ) ) . ( count( $missing ) > 5 ? ' …' : '' ) . '.';
		}
	}
	dcn_unlock( 'owner_tests' );
	update_option( 'dcn_owner_tests_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
	if ( $sum['updated'] ) {
		dcn_bump_cache_version();
	}
	return $sum;
}
add_action( 'dcn_sheet_sync_event', 'dcn_owner_tests_sync', 26 ); // twice a day; 2.16.2: also every hour and on "Save & sync now" (sheet-sync.php)

/* ---------- 2.16.1: how the shopper gets the discount (column 🧪 CÁCH NHẬN) ---------- */

/**
 * CÁCH NHẬN text -> key: code (typed at checkout), link (applied by itself through our link), popup (through our link,
 * then a pop-up / Redeem / Claim button on the store's page), auto (the store takes it off by itself, no code). '' = other.
 */
function dcn_claim_key( $text ) {
	$k = dcn_test_hkey( $text );
	if ( '' === $k ) {
		return '';
	}
	if ( preg_match( '/popup|pop up|claim|redeem/', $k ) ) {
		return 'popup';
	}
	if ( 0 === strpos( $k, 'nhap ma' ) ) {
		return 'code';
	}
	if ( 0 === strpos( $k, 'tu ap' ) ) {
		return 'link';
	}
	if ( 0 === strpos( $k, 'tu dong' ) ) {
		return 'auto';
	}
	return '';
}

/** Save CÁCH NHẬN on one offer. Returns true when it changed. */
function dcn_claim_save( $coupon_id, $text ) {
	$key = dcn_claim_key( $text );
	if ( (string) get_post_meta( $coupon_id, '_dcn_claim', true ) === $key ) {
		return false;
	}
	if ( '' === $key ) {
		delete_post_meta( $coupon_id, '_dcn_claim' );
	} else {
		update_post_meta( $coupon_id, '_dcn_claim', $key );
	}
	return true;
}

/** A code offer whose code the shopper cannot type (link / pop-up / store's own discount). */
function dcn_code_not_typed( $coupon_id ) {
	return in_array( (string) get_post_meta( $coupon_id, '_dcn_claim', true ), array( 'link', 'popup', 'auto' ), true );
}

/** Show the "Get Code" window (copy the code)? Only for a code the shopper types at checkout. */
function dcn_show_as_code( $coupon_id, $type, $code ) {
	return 'code' === $type && '' !== (string) $code && ! dcn_code_not_typed( $coupon_id );
}

/** Button text of an offer that opens the store: Activate Offer / Get Discount / Get Deal / the usual label. */
function dcn_offer_button_label( $coupon_id, $type ) {
	if ( 'code' === $type ) {
		$labels = array( 'link' => 'Activate Offer', 'popup' => 'Get Discount', 'auto' => 'Get Deal' );
		$claim  = (string) get_post_meta( $coupon_id, '_dcn_claim', true );
		if ( isset( $labels[ $claim ] ) ) {
			return $labels[ $claim ];
		}
	}
	return dcn_button_label( $type );
}

/** Small tag on the card instead of "Code" when there is nothing to type. */
function dcn_claim_badge( $coupon_id ) {
	$labels = array( 'link' => 'Auto-applied', 'popup' => 'Claim offer', 'auto' => 'No code needed' );
	return $labels[ (string) get_post_meta( $coupon_id, '_dcn_claim', true ) ] ?? '';
}

/** One line on how to get it (cards). */
function dcn_claim_note( $coupon_id ) {
	$notes = array(
		'link'  => 'The discount is applied at checkout when you shop through this link - no code to type.',
		'popup' => 'Shop through this link, then claim the discount from the pop-up or "Claim" button on the store\'s page.',
		'auto'  => 'The store takes the discount off automatically - no code needed.',
	);
	return $notes[ (string) get_post_meta( $coupon_id, '_dcn_claim', true ) ] ?? '';
}
