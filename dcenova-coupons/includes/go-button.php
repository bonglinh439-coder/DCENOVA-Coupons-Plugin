<?php
/**
 * 2.24.0: once the shopper has copied the code, "Go to <Store>" is the next step, so it becomes the main button of
 * the window (owner, 28/12). The shopper still clicks it: nothing opens by itself (see 2.14.0 in readme.txt: opening the
 * store from "Get Code" set affiliate cookies without a click on a store link).
 *
 * Styles only, kept out of assets/ on purpose: the script, the button's class, text and link, and so the tracking
 * (GTM/GA4), are exactly as before. The note under the code gets "is-ok" only after a copy that really worked.
 * A browser without :has() keeps the window as it was.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

function dcn_go_button_css() {
	$copied = '.dcn .dcn-modal:has(.dcn-modal__note.is-ok)';
	return $copied . ' { display: flex; flex-direction: column; }'
		// Right under "Code copied!", above the steps and the vote (on a phone it was below the fold).
		// Never squeezed: on a phone the window is taller than the screen, and the code box (overflow hidden) gave way first (2.24.1).
		. $copied . ' > * { order: 3; flex-shrink: 0; }'
		. $copied . ' > .dcn-modal__close, ' . $copied . ' > .dcn-modal__head, ' . $copied . ' > .dcn-modal__title, ' . $copied . ' > .dcn-modal__code, ' . $copied . ' > .dcn-modal__note { order: 0; }'
		. $copied . ' > .dcn-modal__go { order: 1; margin: 0; padding: 17px 20px; font-size: 18px; font-weight: 800; animation: dcn-go-next 1.1s ease-out 2; }'
		. $copied . ' > .dcn-modal__support { order: 2; margin: 8px 0 16px; }'
		. $copied . ' .dcn-modal__copy { background: #dcfce7; color: #166534; }'
		. '@keyframes dcn-go-next { 0% { box-shadow: 0 0 0 0 rgba(22,163,74,.55); } 100% { box-shadow: 0 0 0 16px rgba(22,163,74,0); } }'
		. '@media (prefers-reduced-motion: reduce) { ' . $copied . ' > .dcn-modal__go { animation: none; } }';
}

add_action( 'wp_enqueue_scripts', 'dcn_go_button_style', 30 );
function dcn_go_button_style() {
	wp_add_inline_style( 'dcenova-coupons', dcn_go_button_css() );
}
