<?php
/**
 * 2.24.2: a lower cookie bar on phones (owner, 28/12). The WPConsent bar covered more than half of a phone screen, and
 * with it "Go to <Store>" in the Get Code window, until the shopper had chosen.
 *
 * Styles only, through the ::part() names WPConsent gives its bar: smaller text and the three buttons side by side.
 * The text, the buttons (Reject and Accept stay equally big), what they do and how the choice is stored are WPConsent's.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

function dcn_cookie_bar_css() {
	$bar = '#wpconsent-container::part(wpconsent-';
	return '@media (max-width: 767px) { '
		. $bar . 'banner) { padding: 8px 12px; gap: 6px; }'
		. $bar . 'banner-body) { --wpconsent-line-height: 1.35; margin: 0; padding: 0; font-size: 12.5px; line-height: 1.35; }'
		. $bar . 'banner-footer) { flex-direction: row; gap: 8px; }'
		. $bar . 'button-preferences), ' . $bar . 'button-cancel), ' . $bar . 'button-accept) { height: 44px; padding: 4px; font-size: 14px; }'
		. ' }';
}

add_action( 'wp_enqueue_scripts', 'dcn_cookie_bar_style', 30 );
function dcn_cookie_bar_style() {
	wp_add_inline_style( 'dcenova-coupons', dcn_cookie_bar_css() );
}
