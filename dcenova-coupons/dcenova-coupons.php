<?php
/**
 * Plugin Name:       DCENOVA Coupons
 * Description:       Stores, coupons and deals for DCENOVA: store pages, categories, regions, copy-code buttons, tracked affiliate redirects and CSV import.
 * Version:           2.25.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            DCENOVA
 * License:           GPL-2.0-or-later
 * Text Domain:       dcenova-coupons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DCN_VERSION', '2.25.0' );
define( 'DCN_FILE', __FILE__ );
define( 'DCN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DCN_URL', plugin_dir_url( __FILE__ ) );

require_once DCN_DIR . 'includes/helpers.php';
require_once DCN_DIR . 'includes/tracking.php'; // 2.14.0
require_once DCN_DIR . 'includes/settings.php'; // 2.14.0
require_once DCN_DIR . 'includes/post-types.php';
require_once DCN_DIR . 'includes/admin.php';
require_once DCN_DIR . 'includes/frontend.php';
require_once DCN_DIR . 'includes/redirect.php';
require_once DCN_DIR . 'includes/logo.php';
require_once DCN_DIR . 'includes/branding.php';
require_once DCN_DIR . 'includes/guides.php';
require_once DCN_DIR . 'includes/home.php';
require_once DCN_DIR . 'includes/events.php';
require_once DCN_DIR . 'includes/brand.php';
require_once DCN_DIR . 'includes/store-media.php';
require_once DCN_DIR . 'includes/queue.php';
require_once DCN_DIR . 'includes/sheet-sync.php';
require_once DCN_DIR . 'includes/sheet-hold.php'; // 2.19.0
require_once DCN_DIR . 'includes/pages.php';
require_once DCN_DIR . 'includes/extras.php';
require_once DCN_DIR . 'includes/networks.php';
require_once DCN_DIR . 'includes/newsletter.php';
require_once DCN_DIR . 'includes/kit.php';
require_once DCN_DIR . 'includes/import.php';
require_once DCN_DIR . 'includes/setup.php';
require_once DCN_DIR . 'includes/daily.php';
require_once DCN_DIR . 'includes/store-check.php';
require_once DCN_DIR . 'includes/seo.php';
require_once DCN_DIR . 'includes/auto-deals.php';
require_once DCN_DIR . 'includes/links.php';
require_once DCN_DIR . 'includes/articles.php';
require_once DCN_DIR . 'includes/verification.php'; // 2.16.0: cart-test log (before claude-offers)
require_once DCN_DIR . 'includes/claude-offers.php'; // 2.14.1
require_once DCN_DIR . 'includes/title-mode.php'; // 2.23.0
require_once DCN_DIR . 'includes/tips.php'; // 2.15.7
require_once DCN_DIR . 'includes/local-text.php'; // 2.21.0
require_once DCN_DIR . 'includes/cover-image.php'; // 2.14.1
require_once DCN_DIR . 'includes/background.php';
require_once DCN_DIR . 'includes/redirects.php';
require_once DCN_DIR . 'includes/updater.php';
require_once DCN_DIR . 'includes/category-page.php';
require_once DCN_DIR . 'includes/event-expiry.php'; // 2.15.5
require_once DCN_DIR . 'includes/social.php'; // 2.15.5
require_once DCN_DIR . 'includes/go-button.php'; // 2.24.0
require_once DCN_DIR . 'includes/cookie-bar.php'; // 2.24.2
require_once DCN_DIR . 'includes/store-notice.php'; // 2.24.3
require_once DCN_DIR . 'includes/shown-name.php'; // 2.24.3
require_once DCN_DIR . 'includes/speed.php'; // 2.25.0

/**
 * Activation: register content types, create the 8 categories and the
 * listing pages, then refresh permalinks.
 */
function dcn_activate() {
	dcn_register_content_types();
	dcn_register_redirect_rule();

	// Blog categories also use /category/ by default; move them aside so the
	// coupon categories can own /category/<name>/.
	if ( in_array( (string) get_option( 'category_base' ), array( '', 'category' ), true ) ) {
		update_option( 'category_base', 'blog-category' );
	}

	foreach ( dcn_default_categories() as $name ) {
		if ( ! term_exists( $name, 'dcn_category' ) ) {
			wp_insert_term( $name, 'dcn_category' );
		}
	}

	$pages = array(
		'stores'     => array( 'Stores', 'Browse every store on DCENOVA from A to Z.', '[dcenova_stores]' ),
		'coupons'    => array( 'Coupons', 'The latest coupon codes from our partner stores.', '[dcenova_coupons type="code"]' ),
		'deals'      => array( 'Deals', 'Sales, free shipping, sign-up offers and free trials - no code needed.', '[dcenova_coupons type="deal"]' ),
		'categories' => array( 'Categories', 'Find stores and offers by category.', '[dcenova_categories]' ),
	);
	foreach ( $pages as $slug => $page ) {
		if ( get_page_by_path( $slug ) ) {
			continue;
		}
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $page[0],
				'post_content' => "<!-- wp:paragraph -->\n<p>{$page[1]}</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n{$page[2]}\n<!-- /wp:shortcode -->",
			)
		);
	}

	update_option( 'dcn_version', DCN_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'dcn_activate' );

/* Deactivation: forget our /store/, /category/ and /go/ rules (they are rebuilt without the plugin). */
function dcn_deactivate() {
	wp_clear_scheduled_hook( 'dcn_network_sync' );
	wp_clear_scheduled_hook( 'dcn_net_logos' );
	wp_clear_scheduled_hook( 'dcn_hourly_checks' );
	delete_option( 'rewrite_rules' );
}
register_deactivation_hook( __FILE__, 'dcn_deactivate' );
