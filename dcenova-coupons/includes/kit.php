<?php
/**
 * 2.18.0: send newsletter sign-ups to Kit (kit.com, formerly ConvertKit), where the owner writes and sends the weekly email.
 *
 * - The owner pastes a Kit v4 API key (and optionally a Kit form ID) on Stores > Subscribers. The key is never shown again.
 * - A subscriber who is confirmed on the site (status "Subscribed") is created in Kit right away, then added to the form.
 * - Anything that could not be sent (Kit down, key missing at the time) is retried every hour, 50 at a time.
 * - Unsubscribing on the site (or a privacy erase, or a delete in the admin) also unsubscribes the email in Kit.
 * Kit handles sending, the unsubscribe link in every email and spam rules. No tracking code is added to the site.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

function dcn_kit_key() {
	return trim( (string) get_option( 'dcn_kit_api_key', '' ) );
}

function dcn_kit_form_id() {
	return absint( get_option( 'dcn_kit_form_id', 0 ) );
}

/** One call to the Kit v4 API. @return array( int status, array body ) - status 0 when the request failed. */
function dcn_kit_request( $method, $path, $body = null ) {
	$key = dcn_kit_key();
	if ( '' === $key ) {
		return array( 0, array( 'errors' => array( 'No Kit API key saved.' ) ) );
	}
	$args = array(
		'method'  => $method,
		'timeout' => 6,
		'headers' => array(
			'X-Kit-Api-Key' => $key,
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( 'https://api.kit.com/v4/' . ltrim( $path, '/' ), $args );
	if ( is_wp_error( $res ) ) {
		return array( 0, array( 'errors' => array( $res->get_error_message() ) ) );
	}
	$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return array( (int) wp_remote_retrieve_response_code( $res ), is_array( $json ) ? $json : array() );
}

/** Short readable error from a Kit answer. */
function dcn_kit_error( $code, $body ) {
	$msg = isset( $body['errors'] ) ? implode( ' ', array_map( 'strval', (array) $body['errors'] ) ) : '';
	if ( 401 === $code ) {
		$msg = 'Kit did not accept the API key. ' . $msg;
	}
	return trim( ( $code ? 'HTTP ' . $code . ': ' : '' ) . ( '' !== $msg ? $msg : 'no answer from Kit' ) );
}

/** Send one site subscriber to Kit. @return true|string true when done, else the error. */
function dcn_kit_push( $sub_id ) {
	$sub = get_post( $sub_id );
	if ( ! $sub || 'dcn_subscriber' !== $sub->post_type || 'publish' !== $sub->post_status || '' === dcn_kit_key() ) {
		return 'not ready';
	}
	$email           = (string) $sub->post_title;
	list( $c, $b )   = dcn_kit_request( 'POST', 'subscribers', array( 'email_address' => $email ) );
	$ok              = in_array( $c, array( 200, 201, 202 ), true );
	$form            = dcn_kit_form_id();
	if ( $ok && $form ) {
		list( $c, $b ) = dcn_kit_request( 'POST', 'forms/' . $form . '/subscribers', array( 'email_address' => $email, 'referrer' => home_url( (string) get_post_meta( $sub->ID, '_dcn_sub_source', true ) ) ) );
		$ok            = in_array( $c, array( 200, 201 ), true );
	}
	if ( $ok ) {
		update_post_meta( $sub->ID, '_dcn_kit', 'ok' );
		delete_post_meta( $sub->ID, '_dcn_kit_error' );
		return true;
	}
	$err = dcn_kit_error( $c, $b );
	update_post_meta( $sub->ID, '_dcn_kit', 'error' );
	update_post_meta( $sub->ID, '_dcn_kit_error', mb_substr( sanitize_text_field( $err ), 0, 200 ) );
	update_option( 'dcn_kit_last_error', array( 'time' => current_time( 'mysql' ), 'error' => $err ), false );
	return $err;
}

/* A subscriber becomes "Subscribed" (right away, or after the confirmation link): send to Kit. */
add_action( 'transition_post_status', 'dcn_kit_on_subscribe', 20, 3 );
function dcn_kit_on_subscribe( $new, $old, $post ) {
	if ( 'publish' === $new && 'publish' !== $old && 'dcn_subscriber' === $post->post_type && '' !== dcn_kit_key() ) {
		dcn_kit_push( $post->ID );
	}
}

/** Subscribers not yet in Kit (oldest first). */
function dcn_kit_unsent( $limit ) {
	return get_posts(
		array(
			'post_type'      => 'dcn_subscriber',
			'post_status'    => 'publish',
			'posts_per_page' => (int) $limit,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => '_dcn_kit', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_dcn_kit', 'value' => 'ok', 'compare' => '!=' ),
			),
		)
	);
}

/** Send the ones still waiting. @return array( sent, failed ). */
function dcn_kit_sync( $limit = 50 ) {
	$sent = 0;
	$fail = 0;
	if ( '' === dcn_kit_key() || ! dcn_lock( 'kit', 300 ) ) {
		return array( 0, 0 );
	}
	foreach ( dcn_kit_unsent( $limit ) as $id ) {
		true === dcn_kit_push( $id ) ? ++$sent : ++$fail;
		if ( $fail >= 3 && ! $sent ) {
			break; // Kit is down or the key is wrong: try again next hour.
		}
	}
	dcn_unlock( 'kit' );
	return array( $sent, $fail );
}
add_action( 'dcn_hourly_batch', 'dcn_kit_hourly', 45 );
function dcn_kit_hourly() {
	dcn_kit_sync( 50 );
}

/* Unsubscribed or deleted on the site: unsubscribe in Kit too (best effort). */
add_action( 'before_delete_post', 'dcn_kit_on_delete', 10, 2 );
function dcn_kit_on_delete( $post_id, $post = null ) {
	$post = $post ? $post : get_post( $post_id );
	if ( ! $post || 'dcn_subscriber' !== $post->post_type || 'ok' !== get_post_meta( $post->ID, '_dcn_kit', true ) || '' === dcn_kit_key() ) {
		return;
	}
	list( $c, $b ) = dcn_kit_request( 'GET', 'subscribers?email_address=' . rawurlencode( (string) $post->post_title ) );
	$kit_id        = 200 === $c && ! empty( $b['subscribers'][0]['id'] ) ? (int) $b['subscribers'][0]['id'] : 0;
	if ( $kit_id ) {
		dcn_kit_request( 'POST', 'subscribers/' . $kit_id . '/unsubscribe', array() );
	}
}

/* ---------- Settings on Stores > Subscribers ---------- */

/** Save the Kit fields. Returns a notice. */
function dcn_kit_save_settings() {
	// phpcs:disable WordPress.Security.NonceVerification -- called from dcn_subscribers_page() after its nonce check.
	$notice = '';
	if ( ! empty( $_POST['dcn_kit_remove'] ) ) {
		delete_option( 'dcn_kit_api_key' );
		delete_option( 'dcn_kit_account' );
		return 'Kit API key removed.';
	}
	$key = trim( sanitize_text_field( wp_unslash( $_POST['dcn_kit_key'] ?? '' ) ) );
	update_option( 'dcn_kit_form_id', absint( $_POST['dcn_kit_form'] ?? 0 ), false );
	if ( '' !== $key ) {
		update_option( 'dcn_kit_api_key', $key, false );
	}
	if ( '' !== dcn_kit_key() ) {
		list( $c, $b ) = dcn_kit_request( 'GET', 'account' );
		if ( 200 === $c ) {
			$name = (string) ( $b['account']['name'] ?? '' );
			update_option( 'dcn_kit_account', array( 'name' => $name, 'time' => current_time( 'mysql' ) ), false );
			list( $sent, $fail ) = dcn_kit_sync( 200 );
			$notice              = sprintf( 'Kit connected%s. %d subscriber(s) sent to Kit%s.', '' !== $name ? ' (' . $name . ')' : '', $sent, $fail ? ', ' . $fail . ' failed - see the list' : '' );
		} else {
			delete_option( 'dcn_kit_account' );
			$notice = 'Kit: ' . dcn_kit_error( $c, $b );
		}
	}
	// phpcs:enable
	return $notice;
}

/** The Kit box (inside the Subscribers form). */
function dcn_kit_settings_html() {
	$key  = dcn_kit_key();
	$acct = get_option( 'dcn_kit_account' );
	$last = get_option( 'dcn_kit_last_error' );
	$wait = $key ? count( dcn_kit_unsent( 1000 ) ) : 0;
	$html = '<h2>Kit (send the weekly email)</h2><table class="form-table" role="presentation" style="max-width:900px">';
	$html .= '<tr><th scope="row"><label for="dcn_kit_key">Kit API key</label><br><small>Khoá API Kit (bạn tự dán)</small></th><td>';
	$html .= '<input type="password" class="regular-text" id="dcn_kit_key" name="dcn_kit_key" value="" autocomplete="off" placeholder="' . esc_attr( $key ? 'Saved (ends ' . substr( $key, -4 ) . ') - paste a new one to change' : 'Kit > Settings > Developer > API keys (v4)' ) . '">';
	if ( $key ) {
		$html .= ' <label><input type="checkbox" name="dcn_kit_remove" value="1"> Remove key</label>';
	}
	$html .= '</td></tr>';
	$html .= '<tr><th scope="row"><label for="dcn_kit_form">Kit form ID (optional)</label></th><td><input type="number" min="0" id="dcn_kit_form" name="dcn_kit_form" value="' . esc_attr( (string) ( dcn_kit_form_id() ? dcn_kit_form_id() : '' ) ) . '" class="small-text"> <span class="description">The number in the form\'s link in Kit. New subscribers are added to this form, so Kit can tag them and send a welcome email.</span></td></tr>';
	$status = ! $key ? 'Not connected. Sign-ups stay on this site only.'
		: ( $acct ? 'Connected' . ( ! empty( $acct['name'] ) ? ' to ' . $acct['name'] : '' ) . '. ' : 'Key saved, not checked yet. ' ) . ( $wait ? $wait . ' subscriber(s) waiting to be sent (retried every hour).' : 'Every subscriber is in Kit.' );
	if ( $key && $last && $wait ) {
		$status .= ' Last error (' . $last['time'] . '): ' . $last['error'];
	}
	$html .= '<tr><th scope="row">Status</th><td>' . esc_html( $status ) . '</td></tr></table>';
	return $html;
}
