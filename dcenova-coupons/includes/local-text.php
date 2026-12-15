<?php
/**
 * 2.21.0: a short text in another language on a store page, from the Google Sheet tab "ĐOẠN NGÔN NGỮ KHÁC".
 *
 * For ads in another language (WHIPL: German ads for "Whipl Gutscheincode"): the shopper who clicks a German ad
 * sees a short German box right under the store name, then the usual English page. The box carries lang="de", so
 * browsers and search engines read it as German; the page itself stays English (no hreflang, SEO tags unchanged).
 *
 * Columns (found by name; note rows above the column names are skipped):
 *   TÊN DỰ ÁN · NGÔN NGỮ (de, fr, es…) · TIÊU ĐỀ · NỘI DUNG · NGÀY KIỂM
 * NỘI DUNG: one paragraph per line; a line starting with "- " or "• " is a list item.
 * A row older than 120 days (NGÀY KIỂM) is not shown. Nothing links out: the box only explains the offers below.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** The tab's link: option dcn_local_url, else the main sheet with tab id 1019. */
function dcn_local_url() {
	$url = (string) get_option( 'dcn_local_url', '' );
	if ( '' === $url ) {
		$main = (string) get_option( 'dcn_sheet_url', '' );
		if ( preg_match( '#(https://docs\.google\.com/spreadsheets/d/[a-zA-Z0-9_-]+)#', $main, $m ) ) {
			$url = $m[1] . '/edit#gid=' . (int) apply_filters( 'dcn_local_gid', 1019 );
		}
	}
	return $url;
}

/** "de", "DE", "de-AT", "Deutsch (de)" → "de" / "de-AT"; anything else → ''. */
function dcn_local_lang( $v ) {
	$v = trim( (string) $v );
	if ( preg_match( '/^([a-z]{2})(?:[-_]([a-z]{2}))?$/i', $v, $m ) || preg_match( '/\(\s*([a-z]{2})(?:[-_]([a-z]{2}))?\s*\)/i', $v, $m ) ) {
		return strtolower( $m[1] ) . ( ! empty( $m[2] ) ? '-' . strtoupper( $m[2] ) : '' );
	}
	return '';
}

/** Read the tab and save the texts on each store. @return array summary. */
function dcn_local_sync() {
	$sum = array( 'stores' => 0, 'changed' => 0, 'skipped' => 0, 'error' => '' );
	$csv = dcn_sheet_csv_url( dcn_local_url() );
	if ( ! $csv || ! dcn_lock( 'local', 600 ) ) {
		return $sum;
	}
	$res  = wp_remote_get( $csv, array( 'timeout' => 25, 'redirection' => 5 ) );
	$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || false !== stripos( $body, '<html' ) ) {
		// A missing tab is not an error worth a warning: the box is optional.
		$sum['error'] = 'Could not read the ĐOẠN NGÔN NGỮ KHÁC tab.';
		dcn_unlock( 'local' );
		update_option( 'dcn_local_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	list( $header ) = dcn_csv_find_header( $fh, array( 'ten du an', 'store' ) );
	$keys           = $header ? array_map( 'dcn_sheet_key', $header ) : array();
	$map            = array(
		'store'   => array( 'ten du an', 'store' ),
		'lang'    => array( 'ngon ngu', 'language', 'lang' ),
		'title'   => array( 'tieu de', 'title' ),
		'body'    => array( 'noi dung', 'text', 'body' ),
		'checked' => array( 'ngay kiem', 'checked' ),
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
	if ( ! isset( $col['store'], $col['lang'], $col['body'] ) ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sum['error'] = 'The ĐOẠN NGÔN NGỮ KHÁC tab needs TÊN DỰ ÁN, NGÔN NGỮ and NỘI DUNG columns.';
		dcn_unlock( 'local' );
		update_option( 'dcn_local_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	$new = array();
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$get  = function ( $f ) use ( $col, $cells ) {
			return isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? (string) $cells[ $col[ $f ] ] : '';
		};
		$name = trim( $get( 'store' ) );
		$lang = dcn_local_lang( $get( 'lang' ) );
		$text = trim( str_replace( "\r", '', $get( 'body' ) ) );
		if ( '' === $name || '' === $lang || '' === $text ) {
			continue;
		}
		$store_id = dcn_store_id_from( $name );
		if ( ! $store_id ) {
			++$sum['skipped'];
			continue;
		}
		$new[ $store_id ][ $lang ] = array(
			'title'   => mb_substr( sanitize_text_field( $get( 'title' ) ), 0, 120 ),
			'body'    => mb_substr( sanitize_textarea_field( $text ), 0, 1500 ),
			'checked' => dcn_parse_date( $get( 'checked' ) ),
		);
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$had = get_posts( array( 'post_type' => 'dcn_store', 'post_status' => 'any', 'posts_per_page' => 1000, 'fields' => 'ids', 'meta_key' => '_dcn_local', 'meta_compare' => 'EXISTS' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	foreach ( $new as $store_id => $texts ) {
		++$sum['stores'];
		if ( get_post_meta( $store_id, '_dcn_local', true ) !== $texts ) {
			update_post_meta( $store_id, '_dcn_local', $texts );
			++$sum['changed'];
		}
	}
	// A store no longer in the tab loses its box (only when the download looks complete).
	if ( count( $new ) >= (int) floor( count( $had ) * 0.5 ) ) {
		foreach ( $had as $id ) {
			if ( empty( $new[ $id ] ) ) {
				delete_post_meta( $id, '_dcn_local' );
				++$sum['changed'];
			}
		}
	}
	dcn_unlock( 'local' );
	update_option( 'dcn_local_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
	if ( $sum['changed'] ) {
		dcn_bump_cache_version();
	}
	return $sum;
}
add_action( 'dcn_sheet_sync_event', 'dcn_local_sync', 31 );

/* First read right after the update (then with the Sheet sync). */
add_action( 'dcn_hourly_batch', 'dcn_local_first_sync', 7 );
function dcn_local_first_sync() {
	if ( ! get_option( 'dcn_local_last' ) ) {
		dcn_local_sync();
	}
}

/** A store's texts still fresh (checked in the last 120 days, or no date). */
function dcn_store_local_texts( $store_id ) {
	$texts = get_post_meta( $store_id, '_dcn_local', true );
	if ( ! is_array( $texts ) ) {
		return array();
	}
	$limit = dcn_add_days( dcn_today(), -120 );
	return array_filter(
		$texts,
		function ( $t ) use ( $limit ) {
			return is_array( $t ) && '' !== (string) ( $t['body'] ?? '' ) && ( '' === (string) ( $t['checked'] ?? '' ) || (string) $t['checked'] >= $limit );
		}
	);
}

/** The box(es): a heading, paragraphs and list items, marked with the language. */
function dcn_store_local_html( $store_id ) {
	$html = '';
	foreach ( dcn_store_local_texts( $store_id ) as $lang => $t ) {
		$out  = '';
		$list = '';
		foreach ( explode( "\n", (string) $t['body'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(?:[-•*]|\d+[.)])\s+(.+)$/u', $line, $m ) ) {
				$list .= '<li>' . esc_html( $m[1] ) . '</li>';
				continue;
			}
			if ( $list ) {
				$out .= '<ul>' . $list . '</ul>';
				$list = '';
			}
			$out .= '<p>' . esc_html( $line ) . '</p>';
		}
		if ( $list ) {
			$out .= '<ul>' . $list . '</ul>';
		}
		$title = (string) ( $t['title'] ?? '' );
		$html .= '<section class="dcn-howto dcn-local" lang="' . esc_attr( $lang ) . '">'
			. ( '' !== $title ? '<h2 class="dcn-section-title">' . esc_html( $title ) . '</h2>' : '' )
			. $out . '</section>';
	}
	return $html;
}

add_filter( 'dcn_store_after_title', 'dcn_store_local_filter', 10, 3 );
function dcn_store_local_filter( $html, $store_id, $name ) {
	return $html . dcn_store_local_html( (int) $store_id );
}
