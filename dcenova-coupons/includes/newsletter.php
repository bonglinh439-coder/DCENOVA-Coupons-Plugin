<?php
/**
 * Newsletter sign-up: shoppers leave their email (with clear consent), you export the list
 * to an email service (Brevo, Mailchimp...). Every subscriber gets a private unsubscribe link.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'dcn_register_subscriber_type' );
function dcn_register_subscriber_type() {
	register_post_type(
		'dcn_subscriber',
		array(
			'label'           => 'Subscribers',
			'public'          => false,
			'show_ui'         => false,
			'show_in_rest'    => false,
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			'map_meta_cap'    => true,
		)
	);
}

function dcn_newsletter_confirm_on() {
	return (bool) get_option( 'dcn_newsletter_confirm', 0 );
}

function dcn_consent_text() {
	return apply_filters( 'dcn_consent_text', 'Yes, email me the best coupons and deals. I can unsubscribe at any time.' );
}

/** [dcenova_newsletter title="" text="" compact="0"] */
add_shortcode( 'dcenova_newsletter', 'dcn_sc_newsletter' );
function dcn_sc_newsletter( $atts ) {
	$atts    = shortcode_atts(
		array(
			'title'   => 'Never miss a deal',
			'text'    => 'Get the best new codes, flash sales and Black Friday deals in your inbox. One email a week, no spam.',
			'compact' => '0',
			'source'  => '',
		),
		$atts,
		'dcenova_newsletter'
	);
	$compact = '1' === (string) $atts['compact'];
	$uid     = 'dcn-nl-' . wp_rand( 1000, 9999 );
	$privacy = get_page_by_path( 'privacy-policy' );
	$form    = '<form class="dcn-nl__form" data-dcn-subscribe novalidate>'
		. '<div class="dcn-nl__row"><label class="screen-reader-text" for="' . $uid . '">Email address</label>'
		. '<input id="' . $uid . '" type="email" name="email" placeholder="Your email address" autocomplete="email" required>'
		. '<button type="submit" class="dcn-btn dcn-nl__btn">Subscribe</button></div>'
		. '<label class="dcn-nl__consent"><input type="checkbox" name="consent" value="1" required> <span>' . esc_html( dcn_consent_text() ) . ( $privacy && 'publish' === $privacy->post_status ? ' <a href="' . esc_url( get_permalink( $privacy ) ) . '">Privacy Policy</a>' : '' ) . '</span></label>'
		. '<label class="dcn-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
		. '<input type="hidden" name="source" value="' . esc_attr( $atts['source'] ) . '">'
		. '<p class="dcn-form-msg" role="status"></p></form>';
	if ( $compact ) {
		return '<div class="dcn dcn-nl dcn-nl--compact"><p class="dcn-nl__mini-title">' . esc_html( $atts['title'] ) . '</p>' . $form . '</div>';
	}
	return '<div class="dcn dcn-band dcn-band--green dcn-anim"><div class="dcn-band__inner dcn-nl">'
		. '<div class="dcn-nl__text"><span class="dcn-nl__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span>'
		. '<h2 class="dcn-nl__title">' . esc_html( $atts['title'] ) . '</h2><p>' . esc_html( $atts['text'] ) . '</p></div>'
		. $form . '</div></div>';
}

/* ---------- Save a sign-up ---------- */

add_action( 'rest_api_init', 'dcn_register_subscribe_route' );
function dcn_register_subscribe_route() {
	register_rest_route(
		'dcenova/v1',
		'/subscribe',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => 'dcn_handle_subscribe',
		)
	);
}

function dcn_find_subscriber( $email ) {
	$found = get_posts(
		array(
			'post_type'      => 'dcn_subscriber',
			'post_status'    => array( 'publish', 'pending' ),
			'title'          => $email,
			'posts_per_page' => 1,
		)
	);
	return $found ? $found[0] : null;
}

function dcn_handle_subscribe( WP_REST_Request $request ) {
	$email = strtolower( sanitize_email( (string) $request['email'] ) );
	if ( ! $email || ! is_email( $email ) ) {
		return new WP_Error( 'dcn_bad', 'Please enter a valid email address.', array( 'status' => 400 ) );
	}
	if ( empty( $request['consent'] ) ) {
		return new WP_Error( 'dcn_bad', 'Please tick the box to agree to receive our emails.', array( 'status' => 400 ) );
	}
	if ( '' !== trim( (string) $request['website'] ) || dcn_is_bot() ) {
		return array( 'ok' => true, 'message' => 'Thank you for subscribing!' );
	}
	if ( dcn_rate_limited( 'subscribe', 5 ) ) {
		return new WP_Error( 'dcn_limit', 'Too many tries today. Please try again tomorrow.', array( 'status' => 429 ) );
	}
	$existing = dcn_find_subscriber( $email );
	if ( $existing ) {
		return array(
			'ok'      => true,
			'message' => 'pending' === $existing->post_status ? 'Please check your inbox to confirm your email.' : 'You are already subscribed - thank you!',
		);
	}
	$confirm = dcn_newsletter_confirm_on();
	$id      = wp_insert_post(
		array(
			'post_type'   => 'dcn_subscriber',
			'post_status' => $confirm ? 'pending' : 'publish',
			'post_title'  => $email,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return new WP_Error( 'dcn_fail', 'Sorry, something went wrong. Please try again.', array( 'status' => 500 ) );
	}
	$token  = wp_generate_password( 32, false, false );
	$source = sanitize_text_field( mb_substr( (string) $request['source'], 0, 80 ) );
	if ( '' === $source ) {
		$ref    = wp_get_referer();
		$source = $ref ? (string) wp_parse_url( $ref, PHP_URL_PATH ) : '';
	}
	update_post_meta( $id, '_dcn_sub_token', $token );
	update_post_meta( $id, '_dcn_sub_source', $source );
	update_post_meta( $id, '_dcn_sub_consent', dcn_consent_text() );
	update_post_meta( $id, '_dcn_sub_date', gmdate( 'c' ) );
	if ( $confirm ) {
		$link = add_query_arg( 'dcn_sub_confirm', $token, home_url( '/' ) );
		wp_mail(
			$email,
			'Please confirm your subscription to ' . get_bloginfo( 'name' ),
			"Hi!\n\nPlease confirm that you want to get the best coupons and deals from " . get_bloginfo( 'name' ) . ":\n\n" . $link . "\n\nIf you did not sign up, just ignore this email.\n\n" . get_bloginfo( 'name' ) . ' (run by ' . dcn_business_name() . ')'
		);
		return array(
			'ok'      => true,
			'message' => 'Almost done! Check your inbox and click the link to confirm.',
		);
	}
	return array(
		'ok'      => true,
		'message' => 'Thank you for subscribing! The best deals are on their way.',
	);
}

/* ---------- Confirm / unsubscribe links ---------- */

function dcn_subscriber_by_token( $token ) {
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( strlen( $token ) < 20 ) {
		return null;
	}
	$found = get_posts(
		array(
			'post_type'      => 'dcn_subscriber',
			'post_status'    => array( 'publish', 'pending' ),
			'posts_per_page' => 1,
			'meta_key'       => '_dcn_sub_token', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $token, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	return $found ? $found[0] : null;
}

function dcn_unsubscribe_url( $subscriber_id ) {
	return add_query_arg( 'dcn_unsub', get_post_meta( $subscriber_id, '_dcn_sub_token', true ), home_url( '/' ) );
}

add_action( 'template_redirect', 'dcn_handle_subscriber_links', 2 );
function dcn_handle_subscriber_links() {
	// phpcs:disable WordPress.Security.NonceVerification -- links in emails, protected by a long random token.
	$message = '';
	if ( isset( $_GET['dcn_sub_confirm'] ) ) {
		$sub = dcn_subscriber_by_token( sanitize_text_field( wp_unslash( $_GET['dcn_sub_confirm'] ) ) );
		if ( $sub ) {
			wp_update_post(
				array(
					'ID'          => $sub->ID,
					'post_status' => 'publish',
				)
			);
			update_post_meta( $sub->ID, '_dcn_sub_confirmed', gmdate( 'c' ) );
			$message = 'Thank you - your subscription is confirmed!';
		} else {
			$message = 'This confirmation link is not valid any more.';
		}
	} elseif ( isset( $_GET['dcn_unsub'] ) ) {
		$sub = dcn_subscriber_by_token( sanitize_text_field( wp_unslash( $_GET['dcn_unsub'] ) ) );
		if ( $sub ) {
			wp_delete_post( $sub->ID, true );
		}
		$message = 'You have been unsubscribed. We are sorry to see you go.';
	}
	// phpcs:enable
	if ( ! $message ) {
		return;
	}
	nocache_headers();
	wp_die(
		'<h1 style="margin-top:0">' . esc_html( get_bloginfo( 'name' ) ) . '</h1><p style="font-size:18px">' . esc_html( $message ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">Back to ' . esc_html( get_bloginfo( 'name' ) ) . ' &rarr;</a></p>',
		esc_html( get_bloginfo( 'name' ) ),
		array( 'response' => 200 )
	);
}

/* ---------- Admin: list, settings, export ---------- */

add_action( 'admin_menu', 'dcn_subscribers_menu' );
function dcn_subscribers_menu() {
	$count = (int) wp_count_posts( 'dcn_subscriber' )->publish;
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Subscribers', 'Subscribers' . ( $count ? ' (' . $count . ')' : '' ), 'manage_options', 'dcn-subscribers', 'dcn_subscribers_page' );
}

add_action( 'admin_init', 'dcn_subscribers_export' );
function dcn_subscribers_export() {
	if ( empty( $_GET['dcn_export_subscribers'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'dcn_export_subscribers' );
	$subs = get_posts(
		array(
			'post_type'      => 'dcn_subscriber',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'ASC',
		)
	);
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=dcenova-subscribers-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Excel reads UTF-8 correctly.
	fputcsv( $out, array( 'email', 'subscribed_at', 'source', 'consent', 'unsubscribe_link' ) );
	foreach ( $subs as $sub ) {
		fputcsv( $out, array( $sub->post_title, get_post_meta( $sub->ID, '_dcn_sub_date', true ), get_post_meta( $sub->ID, '_dcn_sub_source', true ), get_post_meta( $sub->ID, '_dcn_sub_consent', true ), dcn_unsubscribe_url( $sub->ID ) ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

function dcn_subscribers_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = '';
	if ( isset( $_POST['dcn_subs_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcn_subs_nonce'] ) ), 'dcn_subs' ) ) {
		update_option( 'dcn_newsletter_confirm', empty( $_POST['dcn_confirm'] ) ? 0 : 1 );
		$ids = array_map( 'absint', (array) ( $_POST['dcn_delete'] ?? array() ) );
		foreach ( $ids as $id ) {
			if ( 'dcn_subscriber' === get_post_type( $id ) ) {
				wp_delete_post( $id, true );
			}
		}
		$notice = $ids ? sprintf( 'Settings saved. %d subscriber(s) deleted.', count( $ids ) ) : 'Settings saved.';
		if ( function_exists( 'dcn_kit_save_settings' ) ) {
			$kit    = dcn_kit_save_settings(); // 2.18.0
			$notice = trim( $notice . ' ' . $kit );
		}
	}
	$paged = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$query = new WP_Query(
		array(
			'post_type'      => 'dcn_subscriber',
			'post_status'    => array( 'publish', 'pending' ),
			'posts_per_page' => 100,
			'paged'          => $paged,
		)
	);
	$counts = wp_count_posts( 'dcn_subscriber' );
	?>
	<div class="wrap">
		<h1>Subscribers</h1>
		<?php if ( $notice ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>
		<p><strong><?php echo (int) $counts->publish; ?></strong> subscribed<?php echo $counts->pending ? ' &middot; <strong>' . (int) $counts->pending . '</strong> waiting for email confirmation' : ''; ?>.
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'edit.php?post_type=dcn_store&page=dcn-subscribers&dcn_export_subscribers=1' ), 'dcn_export_subscribers' ) ); ?>">Download list (CSV / Excel)</a></p>
		<p class="description">To send newsletters, connect Kit below (new subscribers go there by themselves), or import this file into another email service. Kit handles sending, unsubscribe links and spam rules. Only email people who are on this list.</p>
		<form method="post">
			<?php wp_nonce_field( 'dcn_subs', 'dcn_subs_nonce' ); ?>
			<?php echo function_exists( 'dcn_kit_settings_html' ) ? dcn_kit_settings_html() : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			<p><label><input type="checkbox" name="dcn_confirm" value="1" <?php checked( dcn_newsletter_confirm_on() ); ?>> Ask new subscribers to confirm by email (double opt-in, recommended once your site can send email - for example after installing WP Mail SMTP on your hosting)</label></p>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><td class="check-column"></td><th>Email</th><th>Status</th><th>Date</th><th>Signed up on</th><th>Kit</th></tr></thead>
				<tbody>
				<?php if ( ! $query->posts ) : ?>
					<tr><td colspan="6">No subscribers yet. The sign-up box is on your homepage and in the footer.</td></tr>
				<?php endif; ?>
				<?php foreach ( $query->posts as $sub ) : ?>
					<tr>
						<th class="check-column"><input type="checkbox" name="dcn_delete[]" value="<?php echo (int) $sub->ID; ?>"></th>
						<td><?php echo esc_html( $sub->post_title ); ?></td>
						<td><?php echo 'pending' === $sub->post_status ? 'Waiting for confirmation' : 'Subscribed'; ?></td>
						<td><?php echo esc_html( get_the_date( 'M j, Y H:i', $sub ) ); ?></td>
						<td><?php echo esc_html( get_post_meta( $sub->ID, '_dcn_sub_source', true ) ); ?></td>
						<td><?php $kit = (string) get_post_meta( $sub->ID, '_dcn_kit', true ); echo esc_html( 'ok' === $kit ? 'Sent' : ( 'error' === $kit ? 'Not sent: ' . get_post_meta( $sub->ID, '_dcn_kit_error', true ) : '-' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			if ( $query->max_num_pages > 1 ) {
				echo '<p>' . paginate_links( // phpcs:ignore WordPress.Security.EscapeOutput
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'current' => $paged,
						'total'   => $query->max_num_pages,
					)
				) . '</p>';
			}
			?>
			<p><?php submit_button( 'Save settings / delete ticked', 'primary', 'submit', false ); ?></p>
		</form>
	</div>
	<?php
}

/* Footer: small sign-up box under the brand text. */
add_filter( 'dcn_footer_brand_extra', 'dcn_footer_newsletter' );
function dcn_footer_newsletter( $html ) {
	// 2.13: the homepage already ends with its own "Never miss a deal" box - no second box right under it.
	if ( is_front_page() && function_exists( 'dcn_front_has' ) && dcn_front_has( 'dcenova_newsletter' ) ) {
		return $html;
	}
	return $html . dcn_sc_newsletter(
		array(
			'title'   => 'Get deals by email',
			'compact' => '1',
			'source'  => 'footer',
		)
	);
}

/* GDPR / privacy tools: include subscribers in WordPress's personal data export and erase. */
add_filter( 'wp_privacy_personal_data_erasers', 'dcn_register_subscriber_eraser' );
function dcn_register_subscriber_eraser( $erasers ) {
	$erasers['dcenova-subscribers'] = array(
		'eraser_friendly_name' => 'DCENOVA newsletter',
		'callback'             => function ( $email ) {
			$sub = dcn_find_subscriber( strtolower( $email ) );
			if ( $sub ) {
				wp_delete_post( $sub->ID, true );
			}
			return array(
				'items_removed'  => (bool) $sub,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		},
	);
	return $erasers;
}
