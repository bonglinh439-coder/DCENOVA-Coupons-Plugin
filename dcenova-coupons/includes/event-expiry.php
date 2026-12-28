<?php
/**
 * 2.15.5: when a shopping event is over (Black Friday, Christmas...), offers that still carry its name in the
 * title or text go to "recently expired" the next day, even when the store has not taken its banner down yet.
 * The owner's own offers from the Google Sheet (MÃ COUPON / OFFER) are never touched.
 * 2.24.0: neither is an offer of MÃ CLAUDE TÌM that was seen running on the store's site in the last 3 days, or that has
 * its own later HẾT HẠN (27/12: 24 offers still running were moved to expired because they said "Christmas").
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** Words that name each event in an offer (lower case). */
function dcn_event_phrases() {
	return apply_filters(
		'dcn_event_phrases',
		array(
			'new-year'       => array( 'boxing day', 'new year sale', "new year's sale", 'new years sale' ),
			'valentines-day' => array( 'valentine' ),
			'womens-day'     => array( "women's day", 'womens day' ),
			'easter'         => array( 'easter' ),
			'mothers-day'    => array( "mother's day", 'mothers day' ),
			'fathers-day'    => array( "father's day", 'fathers day' ),
			'summer-sale'    => array( 'summer sale' ),
			'back-to-school' => array( 'back to school', 'back-to-school' ),
			'labor-day'      => array( 'labor day', 'labour day' ),
			'halloween'      => array( 'halloween' ),
			'singles-day'    => array( 'singles day', "singles' day", '11.11', 'double 11' ),
			'black-friday'   => array( 'black friday', 'bfcm', 'cyber monday', 'cyber week' ),
			'christmas'      => array( 'christmas', 'xmas' ),
		)
	);
}

/**
 * Events that ended recently (in the last 45 days, before today in the site's time zone).
 *
 * @return array slug => array( 'name' => ..., 'end' => 'Y-m-d', 'phrases' => array )
 */
function dcn_recently_ended_events() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache   = array();
	$today   = dcn_today();
	$year    = (int) substr( $today, 0, 4 );
	$phrases = dcn_event_phrases();
	foreach ( dcn_event_defs() as $slug => $def ) {
		if ( empty( $phrases[ $slug ] ) || empty( $def['dates'] ) ) {
			continue;
		}
		foreach ( array( $year, $year - 1 ) as $y ) {
			list( , $end ) = call_user_func( $def['dates'], $y );
			if ( $end && $end < $today && $today <= dcn_add_days( $end, 45 ) ) {
				// An event that is live again (or about to start) is not "over".
				$occ = dcn_event_occurrence( $slug );
				if ( ! empty( $occ['start'] ) && $occ['start'] <= $today && $today <= $occ['end'] ) {
					break;
				}
				$cache[ $slug ] = array(
					'name'    => $def['name'],
					'end'     => $end,
					'phrases' => $phrases[ $slug ],
				);
				break;
			}
		}
	}
	return $cache;
}

/**
 * The ended event named in a text, or null.
 *
 * @return array|null array( 'name' => ..., 'end' => 'Y-m-d' )
 */
function dcn_ended_event_in_text( $text ) {
	$text = strtolower( wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
	$text = str_replace( array( '’', '‘' ), "'", $text );
	if ( '' === trim( $text ) ) {
		return null;
	}
	foreach ( dcn_recently_ended_events() as $ev ) {
		foreach ( $ev['phrases'] as $p ) {
			if ( preg_match( '/(?<![a-z0-9])' . preg_quote( $p, '/' ) . '/', $text ) ) {
				return array( 'name' => $ev['name'], 'end' => $ev['end'] );
			}
		}
	}
	return null;
}

/**
 * 2.24.0: is this offer (from MÃ CLAUDE TÌM) known to run on after the event? Yes when its own end date is later, or
 * when it was checked on the store's site in the last 3 days. When nobody checks it any more, the event rule applies.
 */
function dcn_event_offer_still_runs( $coupon_id, $event_end ) {
	if ( ! get_post_meta( $coupon_id, '_dcn_claude', true ) || get_post_meta( $coupon_id, '_dcn_claude_ended', true ) ) {
		return false;
	}
	$exp = (string) get_post_meta( $coupon_id, '_dcn_expiry', true );
	if ( '' !== $exp ) {
		return $exp > $event_end;
	}
	return (string) get_post_meta( $coupon_id, '_dcn_verified', true ) >= dcn_add_days( dcn_today(), -3 );
}

/**
 * Moves one offer to "recently expired" when it names an event that is over. Returns true when it did.
 * The owner's Sheet offers are left alone.
 */
function dcn_event_expire_offer( $coupon_id ) {
	$coupon_id = (int) $coupon_id;
	if ( ! $coupon_id || get_post_meta( $coupon_id, '_dcn_sheet', true ) ) {
		return false;
	}
	$ev = dcn_ended_event_in_text( get_the_title( $coupon_id ) . ' ' . get_post_field( 'post_content', $coupon_id ) );
	if ( ! $ev || dcn_event_offer_still_runs( $coupon_id, $ev['end'] ) ) {
		return false;
	}
	// 2.15.7: a deal the site found by itself in a banner that still names the event (Trueseamoss "Early Black Friday
	// Sale" seen on Dec 13) goes offline instead: in "recently expired" it read "Expired Dec 1 · Seen on store site
	// Dec 13", and the sale that is really on is already shown from MÃ CLAUDE TÌM. Kept as a draft, never deleted.
	if ( get_post_meta( $coupon_id, '_dcn_auto', true ) && ! get_post_meta( $coupon_id, '_dcn_claude', true ) ) {
		if ( 'publish' !== get_post_status( $coupon_id ) ) {
			return false;
		}
		wp_update_post( array( 'ID' => $coupon_id, 'post_status' => 'draft' ) );
		update_post_meta( $coupon_id, '_dcn_event_off', dcn_today() );
		update_post_meta( $coupon_id, '_dcn_featured', '' );
		update_post_meta( $coupon_id, '_dcn_note', 'Taken offline on ' . dcn_today() . ': ' . $ev['name'] . ' ended on ' . $ev['end'] . ' (the store banner still names it).' );
		return true;
	}
	$exp = (string) get_post_meta( $coupon_id, '_dcn_expiry', true );
	if ( '' !== $exp && $exp <= $ev['end'] ) {
		return false; // already expired
	}
	update_post_meta( $coupon_id, '_dcn_expiry', $ev['end'] );
	update_post_meta( $coupon_id, '_dcn_featured', '' );
	update_post_meta( $coupon_id, '_dcn_note', 'Moved to expired on ' . dcn_today() . ': ' . $ev['name'] . ' ended on ' . $ev['end'] . '.' );
	return true;
}

/** Hourly (and after each sync): every live offer that names an event that is over goes to "recently expired". */
add_action( 'dcn_hourly_batch', 'dcn_event_expiry_sweep', 50 );
function dcn_event_expiry_sweep() {
	$events = dcn_recently_ended_events();
	if ( ! $events ) {
		return 0;
	}
	global $wpdb;
	$likes = array();
	$args  = array();
	foreach ( $events as $ev ) {
		foreach ( $ev['phrases'] as $p ) {
			$like    = '%' . $wpdb->esc_like( $p ) . '%';
			$likes[] = '( p.post_title LIKE %s OR p.post_content LIKE %s )';
			$args[]  = $like;
			$args[]  = $like;
		}
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'dcn_coupon' AND p.post_status = 'publish' AND ( " . implode( ' OR ', $likes ) . ' ) LIMIT 500', $args ) );
	$moved = 0;
	foreach ( $ids as $id ) {
		if ( dcn_event_expire_offer( (int) $id ) ) {
			++$moved;
		}
	}
	if ( $moved ) {
		update_option( 'dcn_event_expiry_last', array( 'time' => current_time( 'mysql' ), 'moved' => $moved ), false );
		if ( function_exists( 'dcn_note_content_change' ) ) {
			dcn_note_content_change(); // fresh pages for visitors
		}
		dcn_bump_cache_version();
	}
	return $moved;
}
