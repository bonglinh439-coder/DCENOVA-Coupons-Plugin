<?php
/**
 * 2.15.7: "Shopping tips at {Store}" box on the store page, from the Google Sheet tab "MẸO MUA".
 *
 * Claude collects the tips on each store's official website (shipping, returns, whether codes stack, other tips).
 * Columns (found by name; note rows above the column names are skipped):
 *   TÊN DỰ ÁN · GIAO HÀNG · ĐỔI TRẢ · MÃ CỘNG DỒN? · MẸO KHÁC · LINK NGUỒN · NGÀY KIỂM
 * A store without a row (or with only "Not stated") shows no box. Nothing links out: the store's own pages are named,
 * not linked, so shoppers still go to the store through the tracked button.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** The tab's link: option dcn_tips_url, else the main sheet with tab id 1013. */
function dcn_tips_url() {
	$url = (string) get_option( 'dcn_tips_url', '' );
	if ( '' === $url ) {
		$main = (string) get_option( 'dcn_sheet_url', '' );
		if ( preg_match( '#(https://docs\.google\.com/spreadsheets/d/[a-zA-Z0-9_-]+)#', $main, $m ) ) {
			$url = $m[1] . '/edit#gid=' . (int) apply_filters( 'dcn_tips_gid', 1013 );
		}
	}
	return $url;
}

/** A cell that says nothing ("Not stated", "-", "không rõ") counts as empty. */
function dcn_tip_text( $v ) {
	$v = trim( preg_replace( '/\s+/u', ' ', (string) $v ) );
	if ( '' === $v || preg_match( '/^(not stated|n\/a|none|unknown|-|–|khong ro|không rõ|chua ro|chưa rõ)\.?$/iu', $v ) ) {
		return '';
	}
	return mb_substr( sanitize_text_field( $v ), 0, 400 );
}

/** Read the tab and save the tips on each store. @return array summary. */
function dcn_tips_sync() {
	$sum = array( 'stores' => 0, 'changed' => 0, 'skipped' => 0, 'error' => '' );
	$csv = dcn_sheet_csv_url( dcn_tips_url() );
	if ( ! $csv || ! dcn_lock( 'tips', 600 ) ) {
		return $sum;
	}
	$res  = wp_remote_get( $csv, array( 'timeout' => 25, 'redirection' => 5 ) );
	$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || false !== stripos( $body, '<html' ) ) {
		$sum['error'] = 'Could not read the MẸO MUA tab.';
		dcn_unlock( 'tips' );
		update_option( 'dcn_tips_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	list( $header ) = dcn_csv_find_header( $fh, array( 'ten du an', 'store' ) );
	$keys           = $header ? array_map( 'dcn_sheet_key', $header ) : array();
	$map            = array(
		'store'    => array( 'ten du an', 'store' ),
		'shipping' => array( 'giao hang', 'shipping' ),
		'returns'  => array( 'doi tra', 'returns' ),
		'stacking' => array( 'ma cong don?', 'ma cong don', 'stacking' ),
		'other'    => array( 'meo khac', 'tips', 'other' ),
		'checked'  => array( 'ngay kiem', 'checked' ),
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
	if ( ! isset( $col['store'] ) ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sum['error'] = 'The MẸO MUA tab needs a TÊN DỰ ÁN column.';
		dcn_unlock( 'tips' );
		update_option( 'dcn_tips_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	$seen = array();
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$get      = function ( $f ) use ( $col, $cells ) {
			return isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? (string) $cells[ $col[ $f ] ] : '';
		};
		$store_id = dcn_store_id_from( trim( $get( 'store' ) ) );
		if ( ! $store_id ) {
			if ( '' !== trim( $get( 'store' ) ) ) {
				++$sum['skipped'];
			}
			continue;
		}
		$tips = array_filter(
			array(
				'shipping' => dcn_tip_text( $get( 'shipping' ) ),
				'returns'  => dcn_tip_text( $get( 'returns' ) ),
				'stacking' => dcn_tip_text( $get( 'stacking' ) ),
				'other'    => dcn_tip_text( $get( 'other' ) ),
			)
		);
		if ( $tips ) {
			$tips['checked'] = dcn_parse_date( $get( 'checked' ) );
		}
		$seen[ $store_id ] = true;
		++$sum['stores'];
		if ( get_post_meta( $store_id, '_dcn_tips', true ) !== $tips ) {
			$tips ? update_post_meta( $store_id, '_dcn_tips', $tips ) : delete_post_meta( $store_id, '_dcn_tips' );
			++$sum['changed'];
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	// A store no longer in the tab loses its box (only when the download looks complete).
	$had = get_posts( array( 'post_type' => 'dcn_store', 'post_status' => 'any', 'posts_per_page' => 1000, 'fields' => 'ids', 'meta_key' => '_dcn_tips', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( count( $seen ) >= (int) floor( count( $had ) * 0.5 ) ) {
		foreach ( $had as $id ) {
			if ( empty( $seen[ $id ] ) ) {
				delete_post_meta( $id, '_dcn_tips' );
				++$sum['changed'];
			}
		}
	}
	dcn_unlock( 'tips' );
	update_option( 'dcn_tips_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
	if ( $sum['changed'] ) {
		dcn_bump_cache_version();
	}
	return $sum;
}
add_action( 'dcn_sheet_sync_event', 'dcn_tips_sync', 30 );

/* First read right after the update (then twice a day with the Sheet). */
add_action( 'dcn_hourly_batch', 'dcn_tips_first_sync', 7 );
function dcn_tips_first_sync() {
	if ( ! get_option( 'dcn_tips_last' ) ) {
		dcn_tips_sync();
	}
}

/** A store's tips while still fresh (checked in the last 120 days), else array(). 2.17.0: shared with the category page. */
function dcn_store_tips_fresh( $store_id ) {
	$tips = get_post_meta( $store_id, '_dcn_tips', true );
	if ( ! is_array( $tips ) || ! array_diff_key( $tips, array( 'checked' => 1 ) ) ) {
		return array();
	}
	$checked = (string) ( $tips['checked'] ?? '' );
	if ( '' !== $checked && $checked < dcn_add_days( dcn_today(), -120 ) ) {
		return array();
	}
	return $tips;
}

/** Tip labels shown to shoppers. */
function dcn_tip_labels() {
	return array(
		'shipping' => 'Shipping',
		'returns'  => 'Returns',
		'stacking' => 'Can you combine codes?',
		'other'    => 'Good to know',
	);
}

/** The box. Old tips (over 120 days since the check) are not shown. */
function dcn_store_tips_html( $store_id, $name ) {
	$tips = dcn_store_tips_fresh( $store_id );
	if ( ! $tips ) {
		return '';
	}
	$checked = (string) ( $tips['checked'] ?? '' );
	$labels = dcn_tip_labels();
	$html = '<section class="dcn-howto dcn-tips"><h2 class="dcn-section-title">' . esc_html( sprintf( 'Shopping tips at %s', $name ) ) . '</h2><ul>';
	foreach ( $labels as $k => $label ) {
		if ( ! empty( $tips[ $k ] ) ) {
			$html .= '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $tips[ $k ] ) . '</li>';
		}
	}
	$html .= '</ul><p class="dcn-muted">' . esc_html(
		$checked
			? sprintf( 'From %s\'s official website, checked %s. Policies can change: check them at checkout.', $name, date_i18n( 'M j, Y', strtotime( $checked ) ) )
			: sprintf( 'From %s\'s official website. Policies can change: check them at checkout.', $name )
	) . '</p></section>';
	return $html;
}

add_filter( 'dcn_store_after_offers', 'dcn_store_tips_filter', 8, 3 );
function dcn_store_tips_filter( $html, $store_id, $name ) {
	return $html . dcn_store_tips_html( (int) $store_id, (string) $name );
}
