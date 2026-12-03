<?php
/**
 * 2.14.0: Stores > Settings - how coupon buttons behave and the tracking mode Google Tag Manager reads.
 *
 * Only administrators (manage_options) can change it; the form has a nonce; every value is checked against a short list.
 * Saving empties the LiteSpeed page cache so every visitor gets pages with the same mode at once.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'dcn_settings_menu', 30 );
function dcn_settings_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_store', 'DCENOVA Coupons Settings', 'Settings', 'manage_options', 'dcn-settings', 'dcn_settings_page' );
}

add_action( 'admin_post_dcn_save_coupon_settings', 'dcn_save_coupon_settings' );
function dcn_save_coupon_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, you are not allowed to change these settings.', 403 );
	}
	check_admin_referer( 'dcn_coupon_settings' );
	$before = dcn_coupon_settings();
	// phpcs:disable WordPress.Security.NonceVerification -- checked above.
	$mode   = sanitize_key( wp_unslash( $_POST['tracking_mode'] ?? 'legacy' ) );
	$reveal = sanitize_key( wp_unslash( $_POST['reveal'] ?? 'popup' ) );
	$new    = array(
		'tracking_mode' => in_array( $mode, array( 'legacy', 'data_layer' ), true ) ? $mode : 'legacy',
		'reveal'        => in_array( $reveal, array( 'popup', 'inline' ), true ) ? $reveal : 'popup',
		'new_tab'       => empty( $_POST['new_tab'] ) ? 0 : 1,
	);
	// 2.14.1: Pixabay key for article photos. Empty field = keep the saved key; the key is never shown again.
	$pix = sanitize_text_field( wp_unslash( $_POST['dcn_pixabay_key'] ?? '' ) );
	if ( ! empty( $_POST['dcn_pixabay_clear'] ) ) {
		delete_option( 'dcn_pixabay_key' );
	} elseif ( '' !== $pix && preg_match( '/^[A-Za-z0-9-]{10,80}$/', $pix ) ) {
		update_option( 'dcn_pixabay_key', $pix, false );
	}
	// phpcs:enable
	do_action( 'dcn_settings_save' ); // 2.15.5: extra settings (social links)
	update_option( 'dcn_coupon_behavior', $new, true );
	if ( $new['tracking_mode'] !== $before['tracking_mode'] ) {
		// A dated note, so reports can be split "before / after" the switch.
		$log   = (array) get_option( 'dcn_tracking_mode_log', array() );
		$log[] = array(
			'time' => current_time( 'mysql' ),
			'from' => $before['tracking_mode'],
			'to'   => $new['tracking_mode'],
			'ver'  => DCN_VERSION,
		);
		update_option( 'dcn_tracking_mode_log', array_slice( $log, -20 ), false );
	}
	dcn_bump_cache_version();
	do_action( 'litespeed_purge_all' ); // LiteSpeed Cache: fresh pages for everyone.
	wp_safe_redirect( admin_url( 'edit.php?post_type=dcn_store&page=dcn-settings&saved=1' ) );
	exit;
}

function dcn_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s   = dcn_coupon_settings();
	$log = array_reverse( (array) get_option( 'dcn_tracking_mode_log', array() ) );
	?>
	<div class="wrap">
		<h1>DCENOVA Coupons &ndash; Settings</h1>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p>Saved. The LiteSpeed page cache was emptied. If Cloudflare also keeps whole pages, purge it too (Cloudflare &rarr; Caching &rarr; Purge Everything).</p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="dcn_save_coupon_settings">
			<?php wp_nonce_field( 'dcn_coupon_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Coupon Reveal Behavior<br><small>Cách hiện mã</small></th>
					<td>
						<label><input type="radio" name="reveal" value="popup" <?php checked( $s['reveal'], 'popup' ); ?>> Show the code in a window and in the card (recommended)</label><br>
						<label><input type="radio" name="reveal" value="inline" <?php checked( $s['reveal'], 'inline' ); ?>> Show the code in the card only (no window)</label>
						<p class="description">"Get Code" always shows the code first. It never copies by itself and never opens the store by itself: the shopper clicks Copy, then "Go to store".</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Open Store in New Tab<br><small>Mở cửa hàng ở tab mới</small></th>
					<td><label><input type="checkbox" name="new_tab" value="1" <?php checked( $s['new_tab'], 1 ); ?>> Open the store in a new tab when the shopper clicks "Go to store", "Get Deal" or "Visit" (recommended)</label></td>
				</tr>
				<tr>
					<th scope="row">Tracking Mode<br><small>Chế độ đo</small></th>
					<td>
						<label><input type="radio" name="tracking_mode" value="legacy" <?php checked( $s['tracking_mode'], 'legacy' ); ?>> <strong>legacy</strong> &ndash; send nothing to the dataLayer. Google Tag Manager measures clicks by CSS, as in GTM version 5. (default)</label><br>
						<label><input type="radio" name="tracking_mode" value="data_layer" <?php checked( $s['tracking_mode'], 'data_layer' ); ?>> <strong>data_layer</strong> &ndash; send <code>dcn_*</code> events to the dataLayer.</label>
						<p class="description">Switch to <strong>data_layer</strong> only after the GTM container with the "mode" checks is published, otherwise events may be counted twice or not at all. Switch back to <strong>legacy</strong> to undo. The page tells GTM the mode in <code>window.dcnTrackingMode</code>.</p>
						<?php if ( $log ) : ?>
							<p class="description"><strong>Changes:</strong>
							<?php
							foreach ( array_slice( $log, 0, 5 ) as $row ) {
								echo '<br>' . esc_html( $row['time'] . ' - ' . $row['from'] . ' → ' . $row['to'] . ' (plugin ' . $row['ver'] . ')' );
							}
							?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dcn_pixabay_key">Pixabay API key</label><br><small>Khoá ảnh Pixabay</small></th>
					<td>
						<?php $has_pix = '' !== (string) get_option( 'dcn_pixabay_key', '' ); ?>
						<input type="password" class="regular-text" id="dcn_pixabay_key" name="dcn_pixabay_key" value="" autocomplete="off" placeholder="<?php echo $has_pix ? esc_attr__( 'Saved - leave empty to keep it', 'dcenova-coupons' ) : esc_attr__( 'Paste your key here', 'dcenova-coupons' ); ?>">
						<?php if ( $has_pix ) : ?>
							<label style="margin-left:8px"><input type="checkbox" name="dcn_pixabay_clear" value="1"> Remove the saved key</label>
						<?php endif; ?>
						<p class="description">Optional. Articles with no picture from the brand get a free photo of their topic (a Christmas article gets a Christmas photo). With this key the photo comes from <a href="https://pixabay.com/api/docs/" target="_blank" rel="noopener">Pixabay</a> (free account &rarr; API docs page shows your key); without it, only from Openverse (public-domain photos). The photographer is credited under the article. Status: <strong><?php echo $has_pix ? 'key saved' : 'no key'; ?></strong>.</p>
					</td>
				</tr>
				<?php do_action( 'dcn_settings_rows' ); // 2.15.5 ?>
			</table>
			<?php submit_button( 'Save settings' ); ?>
		</form>
	</div>
	<?php
}
