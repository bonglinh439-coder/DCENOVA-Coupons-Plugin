<?php
/**
 * Coupons > Import CSV: bulk-create stores and offers from a spreadsheet.
 *
 * Columns (header row, any order; only store_name and title are required):
 * store_name, store_website, affiliate_link, store_ships_to, offer_type, title, coupon_code,
 * description, region, expiry_date, category, featured, offer_link, source_url, checked_date, note
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function dcn_csv_columns() {
	return array( 'store_name', 'store_website', 'store_logo_url', 'store_color', 'affiliate_link', 'store_ships_to', 'offer_type', 'title', 'coupon_code', 'description', 'region', 'expiry_date', 'category', 'featured', 'offer_link', 'source_url', 'checked_date', 'terms', 'event', 'note' );
}

add_action( 'admin_menu', 'dcn_import_menu' );
function dcn_import_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_coupon', 'Import coupons from CSV', 'Import CSV', 'manage_options', 'dcn-import', 'dcn_import_page' );
}

/* Sample file download. */
add_action( 'admin_post_dcn_sample_csv', 'dcn_sample_csv' );
function dcn_sample_csv() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'dcn_sample_csv' );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=dcenova-coupons-sample.csv' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, dcn_csv_columns() );
	fputcsv( $out, array( 'Example Store', 'example.com', '', '#e11d48', 'https://affiliate-network.com/your-link', 'Worldwide', 'code', '15% Off Your First Order', 'SAVE15', 'Take 15% off sitewide on your first order.', 'Worldwide', '2026-12-31', 'Fashion & Apparel', '1', '', 'https://example.com/sale', '2026-11-14', 'New customers only. Minimum order $30.', 'black-friday', '' ) );
	fputcsv( $out, array( 'Example Store', 'example.com', '', '', '', '', 'free_shipping', 'Free Shipping on Orders Over $50', '', 'Free standard shipping on orders over $50.', 'US', '', 'Fashion & Apparel', '', '', '', '2026-11-14', '', '', 'US orders only' ) );
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

function dcn_import_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$report = null;
	if ( isset( $_POST['dcn_import_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcn_import_nonce'] ) ), 'dcn_import' ) ) {
		$report = dcn_run_import();
	}
	$sample = wp_nonce_url( admin_url( 'admin-post.php?action=dcn_sample_csv' ), 'dcn_sample_csv' );
	?>
	<div class="wrap">
		<h1>Import coupons from CSV</h1>
		<?php if ( $report ) : ?>
			<div class="notice <?php echo $report['errors'] ? 'notice-warning' : 'notice-success'; ?>">
				<p><strong>Import finished.</strong>
					New stores: <?php echo (int) $report['stores']; ?> &middot;
					New offers: <?php echo (int) $report['created']; ?> &middot;
					Updated offers: <?php echo (int) $report['updated']; ?> &middot;
					Skipped (already there): <?php echo (int) $report['skipped']; ?></p>
				<?php if ( $report['logos'] || $report['no_logo'] || $report['logo_later'] ) : ?>
					<p>Logos added: <?php echo (int) $report['logos']; ?>
						<?php if ( $report['no_logo'] ) : ?>
							&middot; No logo found for: <?php echo esc_html( implode( ', ', $report['no_logo'] ) ); ?> (add these by hand in Stores).
						<?php endif; ?>
						<?php if ( $report['logo_later'] ) : ?>
							&middot; <?php echo (int) $report['logo_later']; ?> more logos are being fetched now, then banners &amp; products - this continues by itself, keep the page open.
							<script>setTimeout(function(){location.href=<?php echo wp_json_encode( dcn_queue_run_url() ); ?>;},1500);</script>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<?php if ( ! $report['logo_later'] && get_transient( dcn_queue_key() ) ) : ?>
					<p>Now getting banners &amp; products from the store websites - this continues by itself, keep the page open.</p>
					<script>setTimeout(function(){location.href=<?php echo wp_json_encode( dcn_queue_run_url() ); ?>;},1500);</script>
				<?php endif; ?>
				<?php if ( $report['errors'] ) : ?>
					<ul style="list-style:disc;margin-left:20px">
						<?php foreach ( $report['errors'] as $error ) : ?>
							<li><?php echo esc_html( $error ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<p>Upload a CSV file (you can save one from Excel or Google Sheets with <em>File &gt; Save as &gt; CSV UTF-8</em>). New stores are created automatically; existing stores are matched by name.</p>
		<p><a class="button" href="<?php echo esc_url( $sample ); ?>">Download sample CSV</a></p>

		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'dcn_import', 'dcn_import_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="dcn_csv">CSV file</label></th>
					<td><input type="file" id="dcn_csv" name="dcn_csv" accept=".csv,text/csv" required></td>
				</tr>
				<tr>
					<th scope="row">If an offer already exists</th>
					<td>
						<label><input type="radio" name="dcn_mode" value="skip" checked> Skip it (keep what is on the site)</label><br>
						<label><input type="radio" name="dcn_mode" value="update"> Update it with the data in the file</label>
						<p class="description">An offer "already exists" when the same store has an offer with the same title.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Store logos</th>
					<td><label><input type="checkbox" name="dcn_logos" value="1" checked> Fetch missing store logos from the store's official website</label>
						<p class="description">Uses the store_logo_url column if filled, otherwise looks on the store_website. Takes a few seconds per store.</p></td>
				</tr>
				<tr>
					<th scope="row">Publish</th>
					<td><label><input type="checkbox" name="dcn_draft" value="1"> Import new offers as <strong>drafts</strong> so I can review them first</label></td>
				</tr>
			</table>
			<?php submit_button( 'Import' ); ?>
		</form>

		<h2>Columns</h2>
		<p>Only <code>store_name</code> and <code>title</code> are required. Others: <code><?php echo implode( '</code>, <code>', array_map( 'esc_html', array_diff( dcn_csv_columns(), array( 'store_name', 'title' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- each item escaped. ?></code></p>
		<p><code>store_logo_url</code>: a direct link to the store logo image (optional - if empty the logo is looked up on <code>store_website</code>).</p>
		<p><code>offer_type</code> is one of: <code><?php echo esc_html( implode( ', ', array_keys( dcn_offer_types() ) ) ); ?></code>. Dates: YYYY-MM-DD (also accepted: DD/MM/YYYY). <code>affiliate_link</code> is saved on the store; <code>offer_link</code> is a special link for that one offer.</p>
	</div>
	<?php
}

function dcn_run_import() {
	$report = array(
		'stores'  => 0,
		'created' => 0,
		'updated' => 0,
		'skipped' => 0,
		'errors'  => array(),
		'logos'      => 0,
		'no_logo'    => array(),
		'logo_later' => 0,
	);
	$file_stores = array(); // every store in the file
	$logo_rows = array(); // store_id => logo url from the file ('' = look on the website)

	// phpcs:disable WordPress.Security.NonceVerification -- verified by the caller.
	$fetch_logos = ! empty( $_POST['dcn_logos'] );
	if ( empty( $_FILES['dcn_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['dcn_csv']['tmp_name'] ) ) {
		$report['errors'][] = 'No file was uploaded.';
		return $report;
	}
	$update = isset( $_POST['dcn_mode'] ) && 'update' === $_POST['dcn_mode'];
	$status = empty( $_POST['dcn_draft'] ) ? 'publish' : 'draft';
	$handle = fopen( $_FILES['dcn_csv']['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	// phpcs:enable
	if ( ! $handle ) {
		$report['errors'][] = 'Could not read the file.';
		return $report;
	}

	$header = fgetcsv( $handle, 0, ',', '"', '\\' );
	if ( ! $header ) {
		$report['errors'][] = 'The file is empty.';
		return $report;
	}
	// Excel sometimes saves with semicolons.
	if ( 1 === count( $header ) && str_contains( $header[0], ';' ) ) {
		rewind( $handle );
		$delimiter = ';';
		$header    = fgetcsv( $handle, 0, $delimiter, '"', '\\' );
	} else {
		$delimiter = ',';
	}
	$header    = array_map(
		function ( $h ) {
			return strtolower( trim( str_replace( "\xEF\xBB\xBF", '', (string) $h ) ) );
		},
		$header
	);
	if ( ! in_array( 'store_name', $header, true ) || ! in_array( 'title', $header, true ) ) {
		$report['errors'][] = 'The header row must contain at least "store_name" and "title". Download the sample CSV to see the format.';
		return $report;
	}

	$line = 1;
	while ( ( $cells = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		++$line;
		if ( ! array_filter( $cells, 'strlen' ) ) {
			continue; // blank line
		}
		$row = array();
		foreach ( $header as $i => $col ) {
			$row[ $col ] = isset( $cells[ $i ] ) ? trim( dcn_to_utf8( $cells[ $i ] ) ) : '';
		}
		$result = dcn_import_row( $row, $update, $status );
		if ( is_wp_error( $result ) ) {
			$report['errors'][] = 'Row ' . $line . ': ' . $result->get_error_message();
			continue;
		}
		foreach ( array( 'stores', 'created', 'updated', 'skipped' ) as $key ) {
			$report[ $key ] += $result[ $key ];
		}
		$file_stores[ $result['store_id'] ] = true;
		if ( $fetch_logos && ! has_post_thumbnail( $result['store_id'] ) ) {
			$url = $row['store_logo_url'] ?? '';
			if ( ! isset( $logo_rows[ $result['store_id'] ] ) || ( '' === $logo_rows[ $result['store_id'] ] && '' !== $url ) ) {
				$logo_rows[ $result['store_id'] ] = $url;
			}
		}
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	// Logos last, once per store, a few per run so the page does not time out.
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 120 );
	}
	$per_run              = (int) apply_filters( 'dcn_logos_per_run', 8 );
	$report['logo_later'] = max( 0, count( $logo_rows ) - $per_run );
	// 2.11.1: the rest (and then banners & products) carry on by themselves.
	$new_ids = array_keys( $logo_rows );
	$media   = array();
	foreach ( array_keys( $file_stores ) as $sid ) {
		if ( ! get_post_meta( $sid, '_dcn_media_checked', true ) || ! dcn_store_photo_id( $sid ) ) {
			$media[] = $sid;
		}
	}
	if ( $report['logo_later'] ) {
		dcn_queue_start( 'logo', array_slice( $new_ids, $per_run ), array_slice( $logo_rows, $per_run, null, true ), true, $media );
	} elseif ( $media ) {
		dcn_queue_start( 'media', $media );
	}
	foreach ( array_slice( $logo_rows, 0, $per_run, true ) as $store_id => $url ) {
		if ( true === dcn_fetch_store_logo( $store_id, $url ) ) {
			++$report['logos'];
		} else {
			$report['no_logo'][] = get_the_title( $store_id );
		}
	}
	return $report;
}

/** Text from Excel's plain "CSV" option is Windows-1252, not UTF-8: convert it. */
function dcn_to_utf8( $value ) {
	$value = (string) $value;
	if ( '' === $value || ! function_exists( 'mb_check_encoding' ) || mb_check_encoding( $value, 'UTF-8' ) ) {
		return $value;
	}
	return mb_convert_encoding( $value, 'UTF-8', 'Windows-1252' );
}

/** Find a store (or, with $store_id, an offer of that store) by exact title. Returns ID or 0. */
function dcn_find_post_by_title( $post_type, $title, $store_id = 0 ) {
	$variants = array_unique( array( $title, str_replace( '&', '&amp;', $title ), wp_specialchars_decode( $title ) ) );
	foreach ( $variants as $variant ) {
		$args = array(
			'post_type'      => $post_type,
			'title'          => $variant,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
		);
		if ( $store_id ) {
			$args['meta_key']   = '_dcn_store_id'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['meta_value'] = $store_id; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$found = get_posts( $args );
		if ( $found ) {
			return (int) $found[0];
		}
	}
	return 0;
}

/**
 * @return array|WP_Error Counts for this row.
 */
function dcn_import_row( $row, $update, $status ) {
	$counts = array(
		'stores'   => 0,
		'created'  => 0,
		'updated'  => 0,
		'skipped'  => 0,
		'store_id' => 0,
	);
	$store_name = sanitize_text_field( $row['store_name'] ?? '' );
	$title      = sanitize_text_field( $row['title'] ?? '' );
	if ( '' === $store_name || '' === $title ) {
		return new WP_Error( 'missing', 'store_name and title are required.' );
	}
	// 2.13: the rows of the sample file ("Example Store", example.com) are never imported.
	if ( dcn_is_sample_store( $store_name, (string) ( $row['website'] ?? '' ) ) ) {
		return new WP_Error( 'sample', 'Sample row from the example file - skipped.' );
	}

	// Category (created if new).
	$term_ids = array();
	if ( ! empty( $row['category'] ) ) {
		foreach ( array_map( 'trim', explode( '|', $row['category'] ) ) as $cat ) {
			if ( '' === $cat ) {
				continue;
			}
			$term = term_exists( $cat, 'dcn_category' );
			if ( ! $term ) {
				$term = wp_insert_term( $cat, 'dcn_category' );
			}
			if ( ! is_wp_error( $term ) ) {
				$term_ids[] = (int) $term['term_id'];
			}
		}
	}

	// Dates: a filled-in date that can't be read is an error, not "no expiry".
	$dates = array();
	foreach ( array( 'expiry_date', 'checked_date' ) as $col ) {
		if ( ! array_key_exists( $col, $row ) ) {
			continue;
		}
		$parsed = dcn_parse_date_strict( $row[ $col ] );
		if ( false === $parsed ) {
			return new WP_Error( 'bad_date', sprintf( '%1$s "%2$s" is not a valid date. Use YYYY-MM-DD, e.g. 2026-12-31.', $col, $row[ $col ] ) );
		}
		$dates[ $col ] = $parsed;
	}

	// Store: find by exact name (also as WordPress may have stored "&" as "&amp;") or create.
	$store_id = dcn_find_post_by_title( 'dcn_store', $store_name );
	if ( ! $store_id ) {
		$store_id = wp_insert_post(
			array(
				'post_type'   => 'dcn_store',
				'post_status' => 'publish',
				'post_title'  => $store_name,
			),
			true
		);
		if ( is_wp_error( $store_id ) ) {
			return $store_id;
		}
		$counts['stores'] = 1;
	}
	$counts['store_id'] = $store_id;
	$website = dcn_clean_url( $row['store_website'] ?? '' );
	if ( $website ) {
		update_post_meta( $store_id, '_dcn_website', $website );
	}
	$affiliate = dcn_clean_url( $row['affiliate_link'] ?? '' );
	if ( $affiliate ) {
		update_post_meta( $store_id, '_dcn_affiliate_url', $affiliate );
	}
	if ( ! empty( $row['store_ships_to'] ) ) {
		update_post_meta( $store_id, '_dcn_ships_to', sanitize_text_field( $row['store_ships_to'] ) );
	}
	$colour = sanitize_hex_color( trim( (string) ( $row['store_color'] ?? '' ) ) );
	if ( $colour ) {
		update_post_meta( $store_id, '_dcn_brand_color', $colour );
		update_post_meta( $store_id, '_dcn_brand_color_manual', '1' );
	}
	if ( $term_ids ) {
		wp_set_object_terms( $store_id, $term_ids, 'dcn_category', empty( $row['category_replace'] ) );
	}

	// Offer: same store + same title = same offer.
	$coupon_id = dcn_find_post_by_title( 'dcn_coupon', $title, $store_id );
	// 2.13: same store + same code = same offer too, so a changed OFFER cell (or the old "Exclusive Discount Code"
	// title) updates the offer instead of adding a second copy of the same code.
	$code_in = trim( sanitize_text_field( $row['coupon_code'] ?? '' ) );
	if ( ! $coupon_id && '' !== $code_in ) {
		$coupon_id = dcn_find_coupon_by_code( $store_id, $code_in );
	}
	// A saving found later on the store's own website is kept while the sheet's OFFER cell is still empty.
	if ( $coupon_id && ! empty( $row['title_unknown'] ) && get_post_meta( $coupon_id, '_dcn_value_found', true ) ) {
		$title = get_the_title( $coupon_id );
	}

	if ( $coupon_id && ! $update ) {
		$counts['skipped'] = 1;
		return $counts;
	}

	$is_new = ! $coupon_id;
	// When updating, only touch the columns that are in the file.
	$has = function ( $col ) use ( $row, $is_new ) {
		return $is_new || array_key_exists( $col, $row );
	};

	$postarr = array(
		'post_type'  => 'dcn_coupon',
		'post_title' => $title,
	);
	if ( $has( 'description' ) ) {
		$postarr['post_content'] = sanitize_textarea_field( $row['description'] ?? '' );
	}
	if ( $is_new ) {
		$postarr['post_status'] = $status;
		$result                 = wp_insert_post( $postarr, true );
		$counts['created']      = 1;
	} else {
		$postarr['ID']     = $coupon_id;
		$result            = wp_update_post( $postarr, true );
		$counts['updated'] = 1;
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$coupon_id = (int) $result;
	$counts['coupon_id'] = $coupon_id;

	update_post_meta( $coupon_id, '_dcn_store_id', $store_id );

	if ( $has( 'coupon_code' ) ) {
		update_post_meta( $coupon_id, '_dcn_code', sanitize_text_field( $row['coupon_code'] ?? '' ) );
	}
	if ( $has( 'offer_type' ) || $has( 'coupon_code' ) ) {
		$code = (string) get_post_meta( $coupon_id, '_dcn_code', true );
		$type = sanitize_key( $row['offer_type'] ?? '' );
		if ( ! array_key_exists( $type, dcn_offer_types() ) ) {
			$type = $has( 'offer_type' ) || $is_new ? ( '' !== $code ? 'code' : 'deal' ) : (string) get_post_meta( $coupon_id, '_dcn_type', true );
		}
		update_post_meta( $coupon_id, '_dcn_type', dcn_normalise_type( $type, $code ) );
	}
	if ( $has( 'region' ) ) {
		update_post_meta( $coupon_id, '_dcn_region', sanitize_text_field( $row['region'] ?? '' ) );
	}
	if ( $has( 'expiry_date' ) ) {
		update_post_meta( $coupon_id, '_dcn_expiry', $dates['expiry_date'] ?? '' );
	}
	if ( $has( 'checked_date' ) ) {
		update_post_meta( $coupon_id, '_dcn_verified', $dates['checked_date'] ?? '' );
		update_post_meta( $coupon_id, '_dcn_verify_src', 'import' ); // 2.14.0: shown as "Updated <date>", not "Verified".
	}
	if ( $has( 'offer_link' ) ) {
		update_post_meta( $coupon_id, '_dcn_affiliate_url', dcn_clean_url( $row['offer_link'] ?? '' ) );
	}
	if ( $has( 'source_url' ) ) {
		update_post_meta( $coupon_id, '_dcn_source', dcn_clean_url( $row['source_url'] ?? '' ) );
	}
	if ( $has( 'note' ) ) {
		update_post_meta( $coupon_id, '_dcn_note', sanitize_text_field( $row['note'] ?? '' ) );
	}
	if ( $has( 'event' ) ) {
		update_post_meta( $coupon_id, '_dcn_event', implode( ', ', array_filter( array_map( 'sanitize_title', explode( ',', (string) ( $row['event'] ?? '' ) ) ) ) ) );
	}
	if ( $has( 'terms' ) ) {
		update_post_meta( $coupon_id, '_dcn_terms', sanitize_textarea_field( $row['terms'] ?? '' ) );
	}
	if ( $has( 'featured' ) ) {
		update_post_meta( $coupon_id, '_dcn_featured', in_array( strtolower( $row['featured'] ?? '' ), array( '1', 'yes', 'true', 'x' ), true ) ? '1' : '' );
	}

	if ( $term_ids ) {
		wp_set_object_terms( $coupon_id, $term_ids, 'dcn_category' );
	} elseif ( $is_new ) {
		$store_terms = wp_get_object_terms( $store_id, 'dcn_category', array( 'fields' => 'ids' ) );
		if ( $store_terms && ! is_wp_error( $store_terms ) ) {
			wp_set_object_terms( $coupon_id, $store_terms, 'dcn_category' );
		}
	}

	return $counts;
}


/** The offer of a store with this code (any status), 0 if none. */
function dcn_find_coupon_by_code( $store_id, $code ) {
	$found = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $store_id ),
				array( 'key' => '_dcn_code', 'value' => $code ),
			),
		)
	);
	return $found ? (int) $found[0] : 0;
}
