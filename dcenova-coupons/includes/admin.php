<?php
/**
 * Admin screens: detail boxes for stores and coupons, list columns.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'add_meta_boxes', 'dcn_add_meta_boxes' );
function dcn_add_meta_boxes() {
	add_meta_box( 'dcn_store_details', 'Store details', 'dcn_store_box', 'dcn_store', 'normal', 'high' );
	add_meta_box( 'dcn_coupon_details', 'Offer details', 'dcn_coupon_box', 'dcn_coupon', 'normal', 'high' );
}

function dcn_field_row( $label, $input, $help = '' ) {
	echo '<tr><th scope="row" style="width:200px">' . $label . '</th><td>' . $input; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	if ( $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</td></tr>';
}

function dcn_region_datalist() {
	echo '<datalist id="dcn-regions">';
	foreach ( dcn_region_suggestions() as $region ) {
		echo '<option value="' . esc_attr( $region ) . '">';
	}
	echo '</datalist>';
}

function dcn_store_box( $post ) {
	wp_nonce_field( 'dcn_save_' . $post->ID, 'dcn_nonce' );
	$website   = get_post_meta( $post->ID, '_dcn_website', true );
	$affiliate = get_post_meta( $post->ID, '_dcn_affiliate_url', true );
	$ships_to  = get_post_meta( $post->ID, '_dcn_ships_to', true );
	$clicks    = (int) get_post_meta( $post->ID, '_dcn_clicks', true );
	$faq       = get_post_meta( $post->ID, '_dcn_faq', true );

	dcn_region_datalist();
	echo '<table class="form-table" role="presentation">';
	dcn_field_row(
		'Official website',
		'<input type="url" class="regular-text" name="dcn_website" value="' . esc_attr( $website ) . '" placeholder="https://store.com">',
		'The store\'s own website address.'
	);
	dcn_field_row(
		'Affiliate link',
		'<input type="url" class="large-text" name="dcn_affiliate_url" value="' . esc_attr( $affiliate ) . '" placeholder="https://...">',
		'Your tracking link from the affiliate network. Visitors are sent here (via a /go/ link) so you earn commission. Leave empty to use the official website.'
	);
	dcn_field_row(
		'Ships to',
		'<input type="text" class="regular-text" list="dcn-regions" name="dcn_ships_to" value="' . esc_attr( $ships_to ) . '" placeholder="Worldwide">',
		'Where this store delivers, e.g. Worldwide, US, UK, EU.'
	);
	if ( ! has_post_thumbnail( $post->ID ) ) {
		dcn_field_row(
			'Logo',
			'<label><input type="checkbox" name="dcn_fetch_logo" value="1" checked> Fetch the logo from the official website when I save</label>',
			'Or paste a direct image link here instead:'
		);
		dcn_field_row( '', '<input type="url" class="large-text" name="dcn_logo_url" placeholder="https://.../logo.png">' );
	}
	$brand  = (string) get_post_meta( $post->ID, '_dcn_brand_color', true );
	$manual = (string) get_post_meta( $post->ID, '_dcn_brand_color_manual', true );
	dcn_field_row(
		'Brand colour',
		'<input type="color" name="dcn_brand_color" value="' . esc_attr( $brand ? $brand : '#16a34a' ) . '" style="width:60px;height:34px;padding:2px;vertical-align:middle"> '
			. '<label style="margin-left:10px"><input type="checkbox" name="dcn_brand_auto" value="1"' . checked( ! $manual, true, false ) . '> Automatic (found from the store\'s website and logo)</label>'
			. ( $brand ? '' : ' <em>- not found yet</em>' ),
		'Used for the coloured edge and background behind this store\'s logo. Untick "Automatic" to choose the colour yourself.'
	);
	$hand = (string) get_post_meta( $post->ID, '_dcn_logo_bg_manual', true );
	dcn_field_row(
		'Logo background',
		'<select name="dcn_logo_bg_manual"><option value="">Automatic</option><option value="dark"' . selected( $hand, 'dark', false ) . '>Dark background (for a white / light logo)</option><option value="plain"' . selected( $hand, 'plain', false ) . '>Light background</option></select>',
		'Choose "Dark background" when the logo is white and cannot be seen on the site.'
	);
	dcn_field_row(
		'Extra FAQ',
		'<textarea class="large-text" rows="4" name="dcn_faq" placeholder="Can I combine two codes? | No, the store allows one code per order.">' . esc_textarea( $faq ) . '</textarea>',
		'Optional. One question per line: Question | Answer. Shown under the automatic FAQ (offer count, best offer, free shipping...).'
	);
	dcn_field_row( 'Clicks', '<strong>' . esc_html( number_format_i18n( $clicks ) ) . '</strong>', 'How many times visitors clicked through to this store (all its offers included).' );
	echo '</table>';
	echo '<p class="description">Store logo: use the <strong>Store logo</strong> box on the right. Short intro: use the <strong>Excerpt</strong> box. Longer "About this store" text: the main editor above.</p>';
}

function dcn_coupon_box( $post ) {
	wp_nonce_field( 'dcn_save_' . $post->ID, 'dcn_nonce' );
	$m = array();
	foreach ( array( 'store_id', 'type', 'code', 'affiliate_url', 'region', 'expiry', 'verified', 'source', 'note', 'featured', 'clicks', 'terms', 'event', 'votes_up', 'votes_down' ) as $key ) {
		$m[ $key ] = get_post_meta( $post->ID, '_dcn_' . $key, true );
	}
	if ( ! $m['type'] ) {
		$m['type'] = 'code';
	}

	$stores = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	$store_select = '<select name="dcn_store_id" required><option value="">- Choose a store -</option>';
	foreach ( $stores as $store ) {
		$store_select .= '<option value="' . esc_attr( $store->ID ) . '"' . selected( (int) $m['store_id'], $store->ID, false ) . '>' . esc_html( $store->post_title ) . '</option>';
	}
	$store_select .= '</select>';
	if ( ! $stores ) {
		$store_select .= ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=dcn_store' ) ) . '">Add a store first</a>';
	}

	$type_select = '<select name="dcn_type">';
	foreach ( dcn_offer_types() as $key => $label ) {
		$type_select .= '<option value="' . esc_attr( $key ) . '"' . selected( $m['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$type_select .= '</select>';

	dcn_region_datalist();
	echo '<table class="form-table" role="presentation">';
	dcn_field_row( 'Store', $store_select );
	dcn_field_row( 'Offer type', $type_select, 'Coupon Code shows a "Get Code" button; every other type links straight to the store.' );
	dcn_field_row( 'Coupon code', '<input type="text" class="regular-text" name="dcn_code" value="' . esc_attr( $m['code'] ) . '">', 'Only for the Coupon Code type. Type it exactly as the store gives it.' );
	dcn_field_row( 'Region', '<input type="text" class="regular-text" list="dcn-regions" name="dcn_region" value="' . esc_attr( $m['region'] ) . '" placeholder="Worldwide">', 'Where the offer works, e.g. Worldwide, US, UK, EU.' );
	dcn_field_row( 'Expiry date', '<input type="date" name="dcn_expiry" value="' . esc_attr( $m['expiry'] ) . '">', 'Leave empty if there is no end date. Expired offers disappear from the site automatically (uses the time zone in Settings > General).' );
	$src_names = array( 'manual' => 'checked by hand', 'store_site' => 'seen on the store\'s site', 'network' => 'listed by the network', 'import' => 'from CSV / Google Sheet' );
	$src       = dcn_verify_src( $post->ID );
	dcn_field_row(
		'Last verified',
		'<input type="date" name="dcn_verified" value="' . esc_attr( $m['verified'] ) . '">'
		. '<p class="description">Type a date here only after you tried the code (or saw the offer) yourself: only then the green "Verified" badge shows. '
		. ( $m['verified'] ? 'This date: ' . esc_html( $src_names[ $src ] ?? 'older data (shown as "Updated")' ) . '.' : '' ) . '</p>'
	);
	dcn_field_row( 'Offer link (optional)', '<input type="url" class="large-text" name="dcn_affiliate_url" value="' . esc_attr( $m['affiliate_url'] ) . '">', 'Only if this offer needs its own affiliate link. Empty = use the store\'s affiliate link.' );
	dcn_field_row( 'Terms & conditions', '<textarea class="large-text" rows="3" name="dcn_terms">' . esc_textarea( $m['terms'] ) . '</textarea>', 'Optional. E.g. "New customers only. Minimum order $50. Excludes sale items." Shown in a small "Terms & conditions" link on the offer.' );
	$events = '<datalist id="dcn-events">';
	foreach ( dcn_event_suggestions() as $ev ) {
		$events .= '<option value="' . esc_attr( $ev ) . '">';
	}
	$events .= '</datalist>';
	dcn_field_row( 'Event', $events . '<input type="text" class="regular-text" list="dcn-events" name="dcn_event" value="' . esc_attr( $m['event'] ) . '" placeholder="black-friday">', 'Optional. Put the offer on an event page, e.g. black-friday or cyber-monday (several: separate with commas).' );
	dcn_field_row( 'Featured', '<label><input type="checkbox" name="dcn_featured" value="1"' . checked( $m['featured'], '1', false ) . '> Show this offer first</label>' );
	dcn_field_row( 'Source', '<input type="url" class="large-text" name="dcn_source" value="' . esc_attr( $m['source'] ) . '">', 'Where the offer was found (not shown to visitors).' );
	dcn_field_row( 'Internal note', '<input type="text" class="large-text" name="dcn_note" value="' . esc_attr( $m['note'] ) . '">', 'Only you see this.' );
	dcn_field_row( 'Clicks', '<strong>' . esc_html( number_format_i18n( (int) $m['clicks'] ) ) . '</strong>' );
	dcn_field_row( 'Shopper votes', '&#128077; ' . (int) $m['votes_up'] . ' &nbsp; &#128078; ' . (int) $m['votes_down'], 'From the "Did this code work?" buttons. Many 👎 votes = check the code.' );
	echo '</table>';
	echo '<p class="description">Write the offer description in the editor above (1-2 short sentences).</p>';
}

add_action( 'save_post_dcn_store', 'dcn_save_store' );
function dcn_save_store( $post_id ) {
	if ( ! dcn_can_save( $post_id ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- checked in dcn_can_save().
	update_post_meta( $post_id, '_dcn_website', dcn_clean_url( wp_unslash( $_POST['dcn_website'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_affiliate_url', dcn_clean_url( wp_unslash( $_POST['dcn_affiliate_url'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_ships_to', sanitize_text_field( wp_unslash( $_POST['dcn_ships_to'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_faq', sanitize_textarea_field( wp_unslash( $_POST['dcn_faq'] ?? '' ) ) );
	$hand = sanitize_key( wp_unslash( $_POST['dcn_logo_bg_manual'] ?? '' ) );
	if ( in_array( $hand, array( 'dark', 'plain' ), true ) ) {
		update_post_meta( $post_id, '_dcn_logo_bg_manual', $hand );
	} else {
		delete_post_meta( $post_id, '_dcn_logo_bg_manual' );
	}
	dcn_bump_cache_version();
	if ( isset( $_POST['dcn_brand_color'] ) ) {
		if ( empty( $_POST['dcn_brand_auto'] ) ) {
			update_post_meta( $post_id, '_dcn_brand_color', sanitize_hex_color( wp_unslash( $_POST['dcn_brand_color'] ) ) );
			update_post_meta( $post_id, '_dcn_brand_color_manual', '1' );
		} elseif ( get_post_meta( $post_id, '_dcn_brand_color_manual', true ) ) {
			delete_post_meta( $post_id, '_dcn_brand_color_manual' );
			delete_post_meta( $post_id, '_dcn_brand_color' );
		}
	}
	$logo_url = dcn_clean_url( wp_unslash( $_POST['dcn_logo_url'] ?? '' ) );
	$wants    = ! empty( $_POST['dcn_fetch_logo'] ) || $logo_url;
	// phpcs:enable

	if ( $wants && ! has_post_thumbnail( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
		$result = dcn_fetch_store_logo( $post_id, $logo_url );
		if ( is_wp_error( $result ) ) {
			set_transient( 'dcn_logo_msg_' . get_current_user_id(), 'Logo: ' . $result->get_error_message() . ' Upload one in the Store logo box on the right.', 60 );
		}
	}
	// A logo uploaded by hand: read its colours once.
	if ( has_post_thumbnail( $post_id ) && ! get_post_meta( $post_id, '_dcn_brand_color_manual', true ) && (int) get_post_meta( $post_id, '_dcn_logo_checked', true ) !== (int) get_post_thumbnail_id( $post_id ) ) {
		update_post_meta( $post_id, '_dcn_logo_checked', (int) get_post_thumbnail_id( $post_id ) );
		dcn_detect_brand_color( $post_id );
	}
}

add_action( 'admin_notices', 'dcn_store_logo_notice' );
function dcn_store_logo_notice() {
	$key = 'dcn_logo_msg_' . get_current_user_id();
	$msg = get_transient( $key );
	if ( $msg ) {
		delete_transient( $key );
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}
}

add_action( 'save_post_dcn_coupon', 'dcn_save_coupon' );
function dcn_save_coupon( $post_id ) {
	if ( ! dcn_can_save( $post_id ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- checked in dcn_can_save().
	$type = sanitize_key( wp_unslash( $_POST['dcn_type'] ?? 'code' ) );
	if ( ! array_key_exists( $type, dcn_offer_types() ) ) {
		$type = 'deal';
	}
	$store_id = absint( $_POST['dcn_store_id'] ?? 0 );
	update_post_meta( $post_id, '_dcn_store_id', $store_id );
	$code = sanitize_text_field( wp_unslash( $_POST['dcn_code'] ?? '' ) );
	update_post_meta( $post_id, '_dcn_code', $code );
	update_post_meta( $post_id, '_dcn_type', dcn_normalise_type( $type, $code ) );
	update_post_meta( $post_id, '_dcn_region', sanitize_text_field( wp_unslash( $_POST['dcn_region'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_expiry', dcn_parse_date( wp_unslash( $_POST['dcn_expiry'] ?? '' ) ) );
	$verified_new = dcn_parse_date( wp_unslash( $_POST['dcn_verified'] ?? '' ) );
	if ( $verified_new !== (string) get_post_meta( $post_id, '_dcn_verified', true ) ) {
		// 2.14.0: a date typed (changed) on this screen = checked by hand -> the "Verified" badge may show.
		update_post_meta( $post_id, '_dcn_verify_src', '' === $verified_new ? '' : 'manual' );
	}
	update_post_meta( $post_id, '_dcn_verified', $verified_new );
	update_post_meta( $post_id, '_dcn_affiliate_url', dcn_clean_url( wp_unslash( $_POST['dcn_affiliate_url'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_source', dcn_clean_url( wp_unslash( $_POST['dcn_source'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_note', sanitize_text_field( wp_unslash( $_POST['dcn_note'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_terms', sanitize_textarea_field( wp_unslash( $_POST['dcn_terms'] ?? '' ) ) );
	update_post_meta( $post_id, '_dcn_event', implode( ', ', array_filter( array_map( 'sanitize_title', explode( ',', wp_unslash( $_POST['dcn_event'] ?? '' ) ) ) ) ) );
	update_post_meta( $post_id, '_dcn_featured', empty( $_POST['dcn_featured'] ) ? '' : '1' );
	// phpcs:enable

	// A coupon with no category picked inherits its store's categories.
	if ( $store_id && ! wp_get_object_terms( $post_id, 'dcn_category', array( 'fields' => 'ids' ) ) ) {
		$terms = wp_get_object_terms( $store_id, 'dcn_category', array( 'fields' => 'ids' ) );
		if ( $terms && ! is_wp_error( $terms ) ) {
			wp_set_object_terms( $post_id, $terms, 'dcn_category' );
		}
	}
}

function dcn_can_save( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return false;
	}
	if ( empty( $_POST['dcn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcn_nonce'] ) ), 'dcn_save_' . $post_id ) ) {
		return false;
	}
	return current_user_can( 'edit_post', $post_id );
}

/* ---------- List columns ---------- */

add_filter( 'manage_dcn_coupon_posts_columns', 'dcn_coupon_columns' );
function dcn_coupon_columns( $cols ) {
	$new = array();
	foreach ( $cols as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['dcn_store']  = 'Store';
			$new['dcn_type']   = 'Type';
			$new['dcn_code']   = 'Code';
			$new['dcn_region'] = 'Region';
			$new['dcn_expiry'] = 'Expires';
			$new['dcn_clicks'] = 'Clicks';
			$new['dcn_votes']  = 'Worked?';
		}
	}
	return $new;
}

add_action( 'manage_dcn_coupon_posts_custom_column', 'dcn_coupon_column_content', 10, 2 );
function dcn_coupon_column_content( $col, $post_id ) {
	switch ( $col ) {
		case 'dcn_store':
			$store_id = (int) get_post_meta( $post_id, '_dcn_store_id', true );
			$store = $store_id ? get_post( $store_id ) : null;
			if ( $store && 'dcn_store' === $store->post_type ) {
				echo '<a href="' . esc_url( (string) get_edit_post_link( $store_id ) ) . '">' . esc_html( $store->post_title ) . '</a>';
				if ( 'publish' !== $store->post_status ) {
					echo ' <span style="color:#b32d2e">(' . esc_html( $store->post_status ) . ' - hidden on site)</span>';
				}
			} else {
				echo '<span style="color:#b32d2e">' . ( $store_id ? 'Store deleted - hidden on site' : 'No store' ) . '</span>';
			}
			break;
		case 'dcn_type':
			$types = dcn_offer_types();
			$type  = dcn_coupon_type( $post_id );
			echo esc_html( $types[ $type ] ?? '' );
			break;
		case 'dcn_code':
			$code = get_post_meta( $post_id, '_dcn_code', true );
			echo $code ? '<code>' . esc_html( $code ) . '</code>' : '-';
			break;
		case 'dcn_region':
			echo esc_html( get_post_meta( $post_id, '_dcn_region', true ) );
			break;
		case 'dcn_expiry':
			$expiry = get_post_meta( $post_id, '_dcn_expiry', true );
			if ( ! $expiry ) {
				echo '-';
			} elseif ( dcn_coupon_is_active( $post_id ) ) {
				echo esc_html( dcn_format_date( $expiry ) );
			} else {
				echo '<span style="color:#b32d2e;font-weight:600">Expired ' . esc_html( dcn_format_date( $expiry ) ) . '</span>';
			}
			break;
		case 'dcn_clicks':
			echo esc_html( number_format_i18n( (int) get_post_meta( $post_id, '_dcn_clicks', true ) ) );
			break;
		case 'dcn_votes':
			$up   = (int) get_post_meta( $post_id, '_dcn_votes_up', true );
			$down = (int) get_post_meta( $post_id, '_dcn_votes_down', true );
			echo $up || $down ? '<span style="color:#008a20">&#128077; ' . (int) $up . '</span> <span style="color:#b32d2e">&#128078; ' . (int) $down . '</span>' : '-';
			break;
	}
}

add_filter( 'manage_dcn_store_posts_columns', 'dcn_store_columns' );
function dcn_store_columns( $cols ) {
	$new = array();
	foreach ( $cols as $key => $label ) {
		if ( 'title' === $key ) {
			$new['dcn_logo'] = 'Logo';
		}
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['dcn_offers']    = 'Active offers';
			$new['dcn_ships']     = 'Ships to';
			$new['dcn_affiliate'] = 'Affiliate link';
			$new['dcn_clicks']    = 'Clicks';
		}
	}
	return $new;
}

add_action( 'manage_dcn_store_posts_custom_column', 'dcn_store_column_content', 10, 2 );
function dcn_store_column_content( $col, $post_id ) {
	switch ( $col ) {
		case 'dcn_logo':
			if ( has_post_thumbnail( $post_id ) ) {
				$dark = 'dark' === get_post_meta( $post_id, '_dcn_logo_bg_manual', true ) || ( 'plain' !== get_post_meta( $post_id, '_dcn_logo_bg_manual', true ) && 'light' === get_post_meta( $post_id, '_dcn_logo_bg', true ) );
				echo '<span style="display:inline-block;line-height:0;border-radius:6px;' . ( $dark ? 'background:#0a0a0a;padding:6px 8px' : '' ) . '">' . get_the_post_thumbnail( $post_id, 'medium', array( 'style' => 'width:auto;height:auto;max-width:80px;max-height:40px;object-fit:contain' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- uncropped so wide logos stay whole.
			} elseif ( dcn_store_photo_id( $post_id ) ) {
				echo wp_get_attachment_image( dcn_store_photo_id( $post_id ), 'thumbnail', false, array( 'style' => 'width:40px;height:40px;object-fit:cover;border-radius:6px', 'title' => 'No logo found - showing a photo from the store website' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			break;
		case 'dcn_offers':
			$count = dcn_store_offer_count( $post_id );
			$url   = add_query_arg(
				array(
					'post_type'    => 'dcn_coupon',
					'dcn_store_id' => $post_id,
				),
				admin_url( 'edit.php' )
			);
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( $count ) . '</a>';
			break;
		case 'dcn_ships':
			echo esc_html( get_post_meta( $post_id, '_dcn_ships_to', true ) );
			break;
		case 'dcn_affiliate':
			echo get_post_meta( $post_id, '_dcn_affiliate_url', true ) ? '<span style="color:#008a20">Yes</span>' : '<span style="color:#b32d2e">Missing</span>';
			break;
		case 'dcn_clicks':
			echo esc_html( number_format_i18n( (int) get_post_meta( $post_id, '_dcn_clicks', true ) ) );
			break;
	}
}

/* Filter the coupon list by store (link from the Stores list). */
add_action( 'pre_get_posts', 'dcn_admin_filter_by_store' );
function dcn_admin_filter_by_store( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'dcn_coupon' !== $query->get( 'post_type' ) ) {
		return;
	}
	$store_id = absint( $_GET['dcn_store_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only filter.
	if ( $store_id ) {
		$query->set(
			'meta_query',
			array(
				array(
					'key'   => '_dcn_store_id',
					'value' => $store_id,
				),
			)
		);
	}
}

/* 2.12.1: a store in the Trash takes its codes with it (and brings them back when restored). */
add_action( 'wp_trash_post', 'dcn_trash_store_coupons' );
add_action( 'before_delete_post', 'dcn_trash_store_coupons' ); // "Delete permanently" / "Empty trash" too.
function dcn_trash_store_coupons( $post_id ) {
	if ( 'dcn_store' !== get_post_type( $post_id ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_dcn_store_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (int) $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		update_post_meta( $id, '_dcn_trashed_with_store', 1 );
		wp_trash_post( $id );
	}
	dcn_bump_cache_version();
}
add_action( 'untrashed_post', 'dcn_untrash_store_coupons' );
function dcn_untrash_store_coupons( $post_id ) {
	if ( 'dcn_store' !== get_post_type( $post_id ) ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_coupon',
			'post_status'    => 'trash',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array( 'key' => '_dcn_store_id', 'value' => (int) $post_id ),
				array( 'key' => '_dcn_trashed_with_store', 'compare' => 'EXISTS' ),
			),
		)
	);
	foreach ( $ids as $id ) {
		delete_post_meta( $id, '_dcn_trashed_with_store' );
		wp_untrash_post( $id );
	}
	dcn_bump_cache_version();
}

/* Codes whose store is already in the Trash (trashed before 2.12.1): tidy once. */
add_action( 'admin_init', 'dcn_tidy_orphan_coupons' );
function dcn_tidy_orphan_coupons() {
	if ( get_option( 'dcn_orphans_tidied' ) >= 2 || ! current_user_can( 'delete_posts' ) ) {
		return;
	}
	update_option( 'dcn_orphans_tidied', 2, false );
	foreach ( get_posts( array( 'post_type' => 'dcn_store', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $sid ) {
		dcn_trash_store_coupons( $sid );
	}
	// 2.12.5: offers whose store was deleted for good (Empty Trash) -> Trash.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$orphans = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_dcn_store_id'
		LEFT JOIN {$wpdb->posts} s ON s.ID = m.meta_value AND s.post_type = 'dcn_store'
		WHERE p.post_type = 'dcn_coupon' AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND s.ID IS NULL"
	);
	foreach ( $orphans as $id ) {
		wp_trash_post( (int) $id );
	}
	dcn_bump_cache_version();
}

/* Restored stores and codes go back live (WordPress would leave them as drafts). */
add_filter( 'wp_untrash_post_status', 'dcn_untrash_status', 10, 3 );
function dcn_untrash_status( $new_status, $post_id, $previous_status ) {
	return in_array( get_post_type( $post_id ), array( 'dcn_store', 'dcn_coupon' ), true ) && $previous_status ? $previous_status : $new_status;
}
