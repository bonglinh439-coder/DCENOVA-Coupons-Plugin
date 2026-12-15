<?php
/**
 * 2.19.0: the web waits for the owner before following a CHANGE in the Sheet (owner, 14/12/2026:
 * "chờ tôi xác nhận, vì nhiều khi sai sót").
 *
 * Held until confirmed: a deleted row, a changed or emptied MÃ COUPON, a changed LINK REF, OFFER or GIẢM GIÁ KHÁC.
 * Not held: a new row (adding loses nothing), and everything else (category, website, logo, name spelling).
 * While a change waits, the store page stays exactly as it was.
 *
 * Confirming (owner, 14/12: "tôi ghi rõ ra là đã làm những gì, ví dụ xoá dòng dự án nào và mã nào"):
 * - a line in the tab XÁC NHẬN THAY ĐỔI (gid 1017): NGÀY · TÊN DỰ ÁN · BẠN ĐÃ LÀM GÌ. Works for deleted rows too;
 * - or new words in the CHECK cell of a row that is still in the Sheet (anything new written there while a change waits);
 * - or the Confirm button on Stores > Google Sheet Sync.
 * A line is used once: lines already there before a change are not a confirmation of it.
 * Putting the Sheet back as it was also ends the wait (nothing changed any more).
 * While something waits, the site looks every hour for a confirmation and then syncs at once.
 *
 * Options: dcn_sheet_applied = what the web follows, per store (loose name key):
 *   array( key => array( 'name', 'sig' => array(code, link, offer, other), 'check', 'id' ) )
 * dcn_sheet_holds = changes waiting: array( key => array( 'name', 'type' (changed|removed), 'old', 'new', 'since', 'approved' ) )
 *
 * @package DCENOVA
 */

defined( 'ABSPATH' ) || exit;

/** Text of a CHECK cell, compared without accents, capitals or spaces. */
function dcn_hold_norm( $s ) {
	return function_exists( 'dcn_sheet_key' ) ? dcn_sheet_key( (string) $s ) : strtolower( trim( (string) $s ) );
}

/** True when the CHECK cell has new words since the web last followed this row. */
function dcn_hold_check_new( $check, $before ) {
	return '' !== dcn_hold_norm( $check ) && dcn_hold_norm( $check ) !== dcn_hold_norm( $before );
}

/** Link of the tab XÁC NHẬN THAY ĐỔI (same spreadsheet as the main Sheet link). */
function dcn_hold_notes_url() {
	$url = (string) get_option( 'dcn_hold_notes_url', '' );
	if ( '' === $url && preg_match( '#(https://docs\.google\.com/spreadsheets/d/(?!e/)[a-zA-Z0-9_-]{20,})#', (string) get_option( 'dcn_sheet_url', '' ), $m ) ) {
		$url = $m[1] . '/edit#gid=' . (int) apply_filters( 'dcn_hold_notes_gid', 1017 );
	}
	return $url;
}

/**
 * Lines of the tab XÁC NHẬN THAY ĐỔI: array( fingerprint => store key ). Empty array when the tab is missing or empty.
 *
 * @param string|null $body CSV text (tests), or null to download it.
 */
function dcn_hold_notes( $body = null ) {
	if ( null === $body ) {
		$csv = dcn_sheet_csv_url( dcn_hold_notes_url() );
		if ( '' === $csv ) {
			return array();
		}
		$res = wp_remote_get( $csv, array( 'timeout' => 20, 'redirection' => 5 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		$body = (string) wp_remote_retrieve_body( $res );
		if ( stripos( $body, '<html' ) !== false ) {
			return array();
		}
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, (string) $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	list( $header ) = dcn_csv_find_header( $fh, array( 'ten du an', 'store name', 'store' ) );
	$out = array();
	if ( $header ) {
		$keys  = array_map( 'dcn_sheet_key', $header );
		$i_nm  = array_search( 'ten du an', $keys, true );
		$i_nm  = false === $i_nm ? 0 : $i_nm;
		$i_did = false;
		foreach ( $keys as $i => $k ) {
			if ( false !== strpos( $k, 'da lam' ) && false === strpos( $k, 'web' ) ) {
				$i_did = $i;
				break;
			}
		}
		while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$name = trim( (string) ( $cells[ $i_nm ] ?? '' ) );
			$did  = false === $i_did ? '' : trim( (string) ( $cells[ $i_did ] ?? '' ) );
			if ( '' === $name || '' === $did ) {
				continue;
			}
			$key = dcn_loose_name( $name );
			$fp  = md5( implode( '|', array_map( 'trim', array_slice( (array) $cells, 0, max( $i_nm, (int) $i_did ) + 1 ) ) ) );
			$out[ $fp ] = '' === $key ? strtolower( $name ) : $key;
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $out;
}

/** Store keys that have a line in XÁC NHẬN THAY ĐỔI not used before. */
function dcn_hold_new_note_keys( $notes ) {
	$seen = (array) get_option( 'dcn_hold_notes_seen', array() );
	$keys = array();
	foreach ( $notes as $fp => $key ) {
		if ( ! isset( $seen[ $fp ] ) ) {
			$keys[ $key ] = true;
		}
	}
	return $keys;
}

/** The four values a change of which must wait. */
function dcn_hold_sig( $code, $link, $offer, $other, $second = null ) {
	$sig = array(
		'code'  => trim( (string) $code ),
		'link'  => function_exists( 'dcn_clean_url' ) ? dcn_clean_url( trim( (string) $link ) ) : trim( (string) $link ),
		'offer' => trim( (string) $offer ),
		'other' => trim( (string) $other ),
	);
	// 2.20.0: the MÃ DISCOUNT code of a row that also has MÃ COUPON. Only rows with two codes get these keys,
	// so every other store keeps the signature it had (no false "waiting" after the update).
	if ( is_array( $second ) && '' !== trim( (string) $second[0] ) ) {
		$sig['code2']  = trim( (string) $second[0] );
		$sig['offer2'] = trim( (string) ( $second[1] ?? '' ) );
	}
	return $sig;
}

/** Plain words for what changed, e.g. "MÃ COUPON: ABC → (empty)". */
function dcn_hold_describe( $old, $new ) {
	$names = array( 'code' => 'MÃ COUPON', 'link' => 'LINK REF', 'offer' => 'OFFER', 'other' => 'GIẢM GIÁ KHÁC', 'code2' => 'MÃ DISCOUNT', 'offer2' => 'OFFER DISCOUNT' );
	$out   = array();
	foreach ( $names as $k => $label ) {
		$a = (string) ( $old[ $k ] ?? '' );
		$b = (string) ( $new[ $k ] ?? '' );
		if ( $a !== $b ) {
			$out[] = $label . ': ' . ( '' === $a ? '(empty)' : $a ) . ' → ' . ( '' === $b ? '(empty)' : $b );
		}
	}
	return implode( '; ', $out );
}

/**
 * Before a sync: decide which stores follow the Sheet now and which wait.
 *
 * @param array $rows Rows from dcn_sheet_rows() (each carries 'hold_sig' and 'check').
 * @return array( rows to apply, store ids to keep as they are, new holds, keys applied now )
 */
function dcn_hold_filter( $rows, $notes = array() ) {
	$applied = get_option( 'dcn_sheet_applied', null );
	$noted   = dcn_hold_new_note_keys( $notes );
	$holds   = (array) get_option( 'dcn_sheet_holds', array() );
	$by_key  = array();
	foreach ( $rows as $row ) {
		$key = dcn_loose_name( $row['store_name'] );
		if ( '' === $key ) {
			$key = strtolower( trim( $row['store_name'] ) );
		}
		if ( ! isset( $by_key[ $key ] ) ) {
			$by_key[ $key ] = array(
				'name'  => $row['store_name'],
				'sig'   => $row['hold_sig'] ?? dcn_hold_sig( $row['coupon_code'] ?? '', $row['affiliate_link'] ?? '', '', '' ),
				'check' => (string) ( $row['check'] ?? '' ),
			);
		}
	}
	if ( ! is_array( $applied ) ) {
		// First sync with 2.19.0: what the Sheet says now is the starting point. Nothing waits.
		return array( $rows, array(), array(), array_keys( $by_key ) );
	}
	$wait      = array(); // key => true: rows of this store are not applied
	$keep_ids  = array();
	$new_holds = array();
	$today     = function_exists( 'dcn_today' ) ? dcn_today() : gmdate( 'Y-m-d' );
	foreach ( $by_key as $key => $s ) {
		if ( ! isset( $applied[ $key ] ) ) {
			continue; // a new store: added at once
		}
		$old = (array) $applied[ $key ]['sig'];
		if ( $old == $s['sig'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			continue; // nothing changed (or the owner put it back)
		}
		$h        = $holds[ $key ] ?? array();
		$check_new = dcn_hold_check_new( $s['check'], $applied[ $key ]['check'] ?? '' );
		if ( ! empty( $h['approved'] ) || $check_new || isset( $noted[ $key ] ) ) {
			continue; // confirmed: follow the Sheet now
		}
		$wait[ $key ]      = true;
		$new_holds[ $key ] = array(
			'name'     => $s['name'],
			'type'     => 'changed',
			'old'      => $old,
			'new'      => $s['sig'],
			'since'    => ( isset( $h['since'] ) && 'changed' === ( $h['type'] ?? '' ) ) ? $h['since'] : $today,
			'approved' => false,
		);
		if ( ! empty( $applied[ $key ]['id'] ) ) {
			$keep_ids[] = (int) $applied[ $key ]['id'];
		}
	}
	foreach ( $applied as $key => $a ) {
		if ( isset( $by_key[ $key ] ) ) {
			continue;
		}
		$h = $holds[ $key ] ?? array();
		if ( ! empty( $h['approved'] ) || isset( $noted[ $key ] ) ) {
			continue; // removal confirmed: the store leaves the web in this sync
		}
		$new_holds[ $key ] = array(
			'name'     => $a['name'],
			'type'     => 'removed',
			'old'      => (array) $a['sig'],
			'new'      => array(),
			'since'    => ( isset( $h['since'] ) && 'removed' === ( $h['type'] ?? '' ) ) ? $h['since'] : $today,
			'approved' => false,
		);
		if ( ! empty( $a['id'] ) ) {
			$keep_ids[] = (int) $a['id'];
		}
	}
	$apply = array();
	$now   = array();
	foreach ( $rows as $row ) {
		$key = dcn_loose_name( $row['store_name'] );
		if ( '' === $key ) {
			$key = strtolower( trim( $row['store_name'] ) );
		}
		if ( isset( $wait[ $key ] ) ) {
			continue;
		}
		$apply[]     = $row;
		$now[ $key ] = true;
	}
	return array( $apply, array_values( array_unique( $keep_ids ) ), $new_holds, array_keys( $now ) );
}

/**
 * After a sync: remember what the web now follows.
 *
 * @param array $rows      All rows of the Sheet.
 * @param array $now_keys  Store keys applied in this sync.
 * @param array $store_ids Store id per key, from the rows applied.
 * @param array $holds     Changes still waiting.
 */
function dcn_hold_save( $rows, $now_keys, $store_ids, $holds, $notes = array() ) {
	if ( $notes ) {
		$seen = (array) get_option( 'dcn_hold_notes_seen', array() );
		foreach ( array_keys( $notes ) as $fp ) {
			$seen[ $fp ] = 1; // a line confirms once; lines that confirmed nothing are not kept for a later change
		}
		update_option( 'dcn_hold_notes_seen', $seen, false );
	}
	$applied = get_option( 'dcn_sheet_applied', null );
	$applied = is_array( $applied ) ? $applied : array();
	$now     = array_flip( $now_keys );
	$seen    = array();
	foreach ( $rows as $row ) {
		$key = dcn_loose_name( $row['store_name'] );
		if ( '' === $key ) {
			$key = strtolower( trim( $row['store_name'] ) );
		}
		if ( ! isset( $now[ $key ] ) || isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ]    = true;
		$applied[ $key ] = array(
			'name'  => $row['store_name'],
			'sig'   => $row['hold_sig'] ?? array(),
			'check' => (string) ( $row['check'] ?? '' ),
			'id'    => (int) ( $store_ids[ $key ] ?? ( $applied[ $key ]['id'] ?? 0 ) ),
		);
	}
	// Removals that were confirmed (not waiting any more and not in the Sheet) are forgotten.
	$in_sheet = array();
	foreach ( $rows as $row ) {
		$k = dcn_loose_name( $row['store_name'] );
		$in_sheet[ '' === $k ? strtolower( trim( $row['store_name'] ) ) : $k ] = true;
	}
	foreach ( array_keys( $applied ) as $key ) {
		if ( ! isset( $in_sheet[ $key ] ) && ! isset( $holds[ $key ] ) ) {
			unset( $applied[ $key ] );
		}
	}
	update_option( 'dcn_sheet_applied', $applied, false );
	update_option( 'dcn_sheet_holds', $holds, false );
}

/** Sheet coupons of a store that are live now (kept as they are while a change waits). */
function dcn_hold_store_coupons( $store_id ) {
	return get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $store_id ),
				array( 'key' => '_dcn_sheet', 'value' => '1' ),
			),
		)
	);
}

/** Report rows for DỮ LIỆU WEB / CẢNH BÁO: one per change waiting. */
function dcn_hold_report_rows() {
	$rows = array();
	foreach ( (array) get_option( 'dcn_sheet_holds', array() ) as $h ) {
		if ( 'removed' === $h['type'] ) {
			$why = 'Row deleted from the Sheet on ' . $h['since'] . '. The store stays on the web until you confirm: write a line in the tab XÁC NHẬN THAY ĐỔI (date, store name, what you did). Put the row back if it was a mistake.';
		} else {
			$why = 'Sheet changed on ' . $h['since'] . ': ' . dcn_hold_describe( $h['old'], $h['new'] ) . '. The web still shows the old values until you confirm: write a line in the tab XÁC NHẬN THAY ĐỔI (date, store name, what you did) or write what you did in the CHECK cell of this row.';
		}
		$rows[] = array( 'SHEET CHANGE WAITING', $h['name'], '', $why );
	}
	return $rows;
}

/* ---------- Confirm / confirm all buttons ---------- */
add_action( 'admin_post_dcn_hold_confirm', 'dcn_hold_confirm' );
function dcn_hold_confirm() {
	check_admin_referer( 'dcn_hold' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	$holds = (array) get_option( 'dcn_sheet_holds', array() );
	$key   = sanitize_text_field( wp_unslash( $_POST['dcn_hold_key'] ?? '' ) );
	foreach ( $holds as $k => $h ) {
		if ( '__all' === $key || $k === $key ) {
			$holds[ $k ]['approved'] = true;
		}
	}
	update_option( 'dcn_sheet_holds', $holds, false );
	$back = admin_url( 'edit.php?post_type=dcn_store&page=dcn-sheet' );
	if ( dcn_lock( 'sheet', 600 ) ) {
		dcn_sheet_sync( false );
		dcn_unlock( 'sheet' );
		$back = add_query_arg( 'dcn_sheet_msg', 'confirmed', $back );
	} else {
		$back = add_query_arg( 'dcn_sheet_msg', 'busy', $back );
	}
	wp_safe_redirect( $back );
	exit;
}

/** The list on Stores > Google Sheet Sync. */
function dcn_hold_admin_box() {
	$holds = (array) get_option( 'dcn_sheet_holds', array() );
	echo '<h2>Sheet changes waiting for you</h2>';
	if ( ! $holds ) {
		echo '<p>None. When a row is deleted, or MÃ COUPON / LINK REF / OFFER / GIẢM GIÁ KHÁC changes, the web waits here for your OK before changing the store page. New rows go on the web at once.</p>';
		return;
	}
	echo '<p>The web still shows the old values for these stores. Confirm here, or write a line in the Sheet tab <strong>XÁC NHẬN THAY ĐỔI</strong> (date, store name, what you did) - the site looks for it every hour. Put the Sheet back as it was to cancel.</p>';
	echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Store</th><th>Change</th><th>Since</th><th></th></tr></thead><tbody>';
	foreach ( $holds as $k => $h ) {
		$what = 'removed' === $h['type'] ? 'Row deleted - store will leave the web' : dcn_hold_describe( $h['old'], $h['new'] );
		echo '<tr><td>' . esc_html( $h['name'] ) . '</td><td>' . esc_html( $what ) . ( ! empty( $h['approved'] ) ? ' <em>(confirmed, applied at the next sync)</em>' : '' ) . '</td><td>' . esc_html( $h['since'] ) . '</td><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0">';
		echo '<input type="hidden" name="action" value="dcn_hold_confirm"><input type="hidden" name="dcn_hold_key" value="' . esc_attr( $k ) . '">';
		wp_nonce_field( 'dcn_hold' );
		echo '<button type="submit" class="button">Confirm</button></form></td></tr>';
	}
	echo '</tbody></table>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
	echo '<input type="hidden" name="action" value="dcn_hold_confirm"><input type="hidden" name="dcn_hold_key" value="__all">';
	wp_nonce_field( 'dcn_hold' );
	echo '<button type="submit" class="button button-primary">Confirm all</button></form>';
}

/* Every hour while something waits: a confirmation written in the Sheet is followed within the hour. */
add_action( 'dcn_hourly_batch', 'dcn_hold_hourly', 9 );
function dcn_hold_hourly() {
	if ( ! get_option( 'dcn_sheet_holds' ) ) {
		return;
	}
	$url = (string) get_option( 'dcn_sheet_url', '' );
	$csv = $url ? dcn_sheet_csv_url( $url ) : '';
	if ( '' === $csv ) {
		return;
	}
	$rows = dcn_sheet_rows( $csv );
	if ( is_wp_error( $rows ) || ! $rows ) {
		return;
	}
	list( , , $still ) = dcn_hold_filter( $rows, dcn_hold_notes() );
	$before = (array) get_option( 'dcn_sheet_holds', array() );
	$done   = array_diff_key( $before, $still );
	foreach ( $before as $k => $h ) {
		if ( isset( $still[ $k ] ) && $still[ $k ]['new'] != $h['new'] ) { // phpcs:ignore Universal.Operators.StrictComparisons
			$done[ $k ] = true; // changed again: refresh the list
		}
	}
	if ( $done && dcn_lock( 'sheet', 600 ) ) {
		dcn_sheet_sync( true );
		dcn_unlock( 'sheet' );
	}
}
