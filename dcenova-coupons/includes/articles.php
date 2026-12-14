<?php
/**
 * 2.13: articles from a Google Sheet tab ("BÀI VIẾT"), written there by the reviewer (Claude) on a schedule.
 * Columns (any order): SLUG, TIÊU ĐỀ, LOẠI (roundup / guide / event), SỰ KIỆN (e.g. black-friday), MÔ TẢ,
 * NỘI DUNG (HTML, may use [dcenova_product] boxes), CỬA HÀNG (names, separated with |), ĐĂNG (auto / draft).
 * - ĐĂNG = auto and the article has a "How we picked" part -> published by itself; otherwise saved as a Draft.
 * - Drafts are listed in the Google Sheet report with a one-click "publish" link (owner logged in).
 * - A changed row updates the same article (matched by SLUG). Rows are never deleted from the site.
 * - 2.15.9: a draft whose row becomes ĐĂNG = auto (with "How we picked") is published at the next sync.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The article that belongs to a sheet row: by its key, else by its address (slug) - any status but trash. */
function dcn_article_find( $slug ) {
	$found = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'   => 1,
			'meta_key'         => '_dcn_article_key', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
			'cache_results'    => false,
			'suppress_filters' => true,
		)
	);
	if ( $found ) {
		return $found[0];
	}
	$by_slug = get_page_by_path( $slug, OBJECT, 'post' );
	if ( $by_slug && 'trash' !== $by_slug->post_status ) {
		update_post_meta( $by_slug->ID, '_dcn_article_key', $slug ); // adopt it instead of making a copy.
		return $by_slug;
	}
	return null;
}

/** Read the articles tab. @return array|WP_Error rows with keys slug, title, type, event, excerpt, content, stores, publish. */
function dcn_article_rows( $tab_url ) {
	$csv = dcn_sheet_csv_url( $tab_url );
	if ( ! $csv ) {
		return new WP_Error( 'articles', 'Not a Google Sheets tab link.' );
	}
	$res = wp_remote_get( $csv, array( 'timeout' => 25, 'redirection' => 5 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$body = (string) wp_remote_retrieve_body( $res );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || false !== stripos( $body, '<html' ) ) {
		return new WP_Error( 'articles', 'Could not read the articles tab (share the sheet: Anyone with the link - Viewer).' );
	}
	$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $fh, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $fh );
	// 2.15.7: note rows above the column names are skipped (the header is the row with a TIÊU ĐỀ / SLUG column).
	list( $header ) = dcn_csv_find_header( $fh, array( 'tieu de', 'title', 'slug', 'duong dan' ) );
	if ( ! $header ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array();
	}
	$keys = array_map( 'dcn_sheet_key', $header );
	$map  = array(
		'slug'    => array( 'slug', 'duong dan' ),
		'title'   => array( 'tieu de', 'title' ),
		'type'    => array( 'loai', 'type' ),
		'event'   => array( 'su kien', 'event' ),
		'excerpt' => array( 'mo ta', 'excerpt', 'description' ),
		'content' => array( 'noi dung', 'content' ),
		'stores'  => array( 'cua hang', 'stores', 'store' ),
		'publish' => array( 'dang', 'publish' ),
		'image'   => array( 'tu khoa anh', 'anh', 'image', 'image keyword' ), // 2.14.1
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
	if ( ! isset( $col['title'], $col['content'] ) ) {
		return new WP_Error( 'articles', 'The articles tab needs at least TIÊU ĐỀ and NỘI DUNG columns.' );
	}
	$rows = array();
	while ( ( $cells = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$row = array();
		foreach ( array_keys( $map ) as $f ) {
			$row[ $f ] = isset( $col[ $f ], $cells[ $col[ $f ] ] ) ? trim( (string) $cells[ $col[ $f ] ] ) : '';
		}
		if ( '' === $row['title'] || '' === $row['content'] ) {
			continue;
		}
		$row['slug'] = sanitize_title( '' !== $row['slug'] ? $row['slug'] : $row['title'] );
		$rows[]      = $row;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $rows;
}

/** Create / update the articles of the tab. @return array summary. */
function dcn_articles_sync() {
	$url = (string) get_option( 'dcn_articles_url', '' );
	$sum = array( 'new' => 0, 'updated' => 0, 'published' => 0, 'drafts' => 0, 'error' => '' );
	if ( '' === $url ) {
		return $sum;
	}
	if ( ! dcn_lock( 'articles' ) ) {
		$sum['error'] = 'Another sync is running - skipped.';
		return $sum;
	}
	$rows = dcn_article_rows( $url );
	if ( is_wp_error( $rows ) ) {
		dcn_unlock( 'articles' );
		$sum['error'] = $rows->get_error_message();
		update_option( 'dcn_articles_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
		return $sum;
	}
	foreach ( $rows as $row ) {
		$content = wp_kses_post( $row['content'] );
		$hash    = md5( $row['title'] . '|' . $row['excerpt'] . '|' . $content );
		$found   = dcn_article_find( $row['slug'] );
		$found   = $found ? array( $found ) : array();
		$auto    = in_array( dcn_sheet_key( $row['publish'] ), array( 'auto', 'tu dong', 'yes', 'publish', 'dang' ), true );
		// Never publish by itself an article without the "How we picked" part (honesty rule for guides).
		$ok_auto = $auto && false !== stripos( wp_strip_all_tags( $content ), 'how we picked' );
		if ( $found ) {
			$post = $found[0];
			// 2.15.9: a draft whose row was later switched to ĐĂNG = auto (Claude reviewed it) is published now.
			// Before, an existing post only had its text updated, so every reviewed draft stayed a draft.
			// Only draft / pending are promoted: a post the owner made private or scheduled is left alone,
			// and switching a row back to draft never takes a live article offline.
			$promote = $ok_auto && in_array( $post->post_status, array( 'draft', 'pending' ), true );
			$same    = get_post_meta( $post->ID, '_dcn_article_hash', true ) === $hash;
			if ( $same && ! $promote ) {
				continue;
			}
			$update = array( 'ID' => $post->ID );
			if ( ! $same ) {
				$update['post_title']   = $row['title'];
				$update['post_excerpt'] = $row['excerpt'];
				$update['post_content'] = $content;
			}
			if ( $promote ) {
				$update['post_status'] = 'publish';
				// Date of publishing = today (not the day the draft was first saved).
				$update['post_date']     = current_time( 'mysql' );
				$update['post_date_gmt'] = current_time( 'mysql', true );
				$update['edit_date']     = true;
			}
			wp_update_post( $update );
			update_post_meta( $post->ID, '_dcn_article_hash', $hash );
			if ( ! $same ) {
				++$sum['updated'];
			}
			if ( $promote ) {
				++$sum['published'];
			}
			$id = $post->ID;
		} else {
			$id = wp_insert_post(
				array(
					'post_type'     => 'post',
					'post_status'   => $ok_auto ? 'publish' : 'draft',
					'post_title'    => $row['title'],
					'post_name'     => $row['slug'],
					'post_excerpt'  => $row['excerpt'],
					'post_content'  => $content,
					'post_category' => function_exists( 'dcn_guides_term_id' ) && dcn_guides_term_id() ? array( dcn_guides_term_id() ) : array(),
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_dcn_article_key', $row['slug'] );
			update_post_meta( $id, '_dcn_article_hash', $hash );
			++$sum['new'];
			++$sum[ $ok_auto ? 'published' : 'drafts' ];
		}
		update_post_meta( $id, '_dcn_article_type', sanitize_key( $row['type'] ) );
		update_post_meta( $id, '_dcn_article_stores', sanitize_text_field( $row['stores'] ) );
		if ( '' !== $row['event'] ) {
			update_post_meta( $id, '_dcn_article_event', sanitize_title( $row['event'] ) );
		}
		update_post_meta( $id, '_dcn_image_query', sanitize_text_field( $row['image'] ) );
		// Picture: the brand's own picture (banner / product photo), else a drawn DCENOVA cover (2.14.1).
		if ( function_exists( 'dcn_article_picture' ) ) {
			dcn_article_picture( $id );
		}
	}
	dcn_unlock( 'articles' );
	update_option( 'dcn_articles_last', array( 'time' => current_time( 'mysql' ) ) + $sum, false );
	dcn_bump_cache_version();
	return $sum;
}
add_action( 'dcn_sheet_sync_event', 'dcn_articles_sync', 20 );

/* ---------- One-click publish from the Google Sheet report ---------- */

function dcn_quick_publish_url( $post_id ) {
	return add_query_arg(
		array(
			'action' => 'dcn_quick_publish',
			'id'     => (int) $post_id,
			'sig'    => hash_hmac( 'sha256', 'publish|' . (int) $post_id, dcn_report_token() ),
		),
		admin_url( 'admin-post.php' )
	);
}

add_action( 'admin_post_dcn_quick_publish', 'dcn_quick_publish' );
function dcn_quick_publish() {
	$id  = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$sig = sanitize_text_field( wp_unslash( $_GET['sig'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $id || ! hash_equals( hash_hmac( 'sha256', 'publish|' . $id, dcn_report_token() ), $sig ) || ! current_user_can( 'publish_post', $id ) ) {
		wp_die( 'This publish link is not valid.' );
	}
	if ( 'draft' === get_post_status( $id ) || 'pending' === get_post_status( $id ) ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	}
	wp_safe_redirect( get_permalink( $id ) );
	exit;
}
/* Not logged in yet: log in first, then the same link publishes. */
add_action( 'admin_post_nopriv_dcn_quick_publish', 'dcn_quick_publish_login' );
function dcn_quick_publish_login() {
	$back = add_query_arg( array_map( 'sanitize_text_field', wp_unslash( $_GET ) ), admin_url( 'admin-post.php' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	wp_safe_redirect( wp_login_url( $back ) );
	exit;
}

/* IndexNow (Bing) and sitemap dates are handled in seo.php. Drafts are listed in the owner's report (store-check.php). */
