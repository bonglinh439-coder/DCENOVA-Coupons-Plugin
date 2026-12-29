<?php
/**
 * Stores > Site Setup: one click to create the homepage, use wide pages,
 * set the top menu and replace the theme's sample footer. Plus the [dcenova_footer] shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'dcn_setup_menu' );
function dcn_setup_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_store', 'DCENOVA Site Setup', 'Site Setup', 'manage_options', 'dcn-setup', 'dcn_setup_page' );
}

/* Remind once until setup has been run. */
add_action( 'admin_notices', 'dcn_setup_notice' );
function dcn_setup_notice() {
	$fresh = get_option( 'dcn_setup_done' ) && version_compare( (string) get_option( 'dcn_setup_version', '1.0.0' ), '2.11.0', '>=' );
	if ( $fresh || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( $screen && 'dcn_store_page_dcn-setup' === $screen->id ) {
		return;
	}
	$text = get_option( 'dcn_setup_done' ) ? 'version 2.5 has a new homepage design, automatic yearly Black Friday and Christmas dates and a newsletter sign-up. Open Site Setup, tick "Also update the pages I already have" and run it once.' : 'finish your site in one click - homepage, header, menu, footer and pages.';
	echo '<div class="notice notice-info"><p><strong>DCENOVA:</strong> ' . esc_html( $text ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=dcn_store&page=dcn-setup' ) ) . '">Open Site Setup</a></p></div>';
}

function dcn_listing_pages() {
	return array( 'stores', 'coupons', 'deals', 'categories' );
}

function dcn_setup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$done = null;
	if ( isset( $_POST['dcn_setup_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcn_setup_nonce'] ) ), 'dcn_setup' ) ) {
		foreach ( array( 'dcn_contact_email', 'dcn_partners_email', 'dcn_privacy_email' ) as $key ) {
			$value = sanitize_email( wp_unslash( $_POST[ $key ] ?? '' ) );
			if ( $value ) {
				update_option( $key, $value );
			}
		}
		$business = sanitize_text_field( wp_unslash( $_POST['dcn_business_name'] ?? '' ) );
		if ( '' !== $business ) {
			update_option( 'dcn_business_name', $business );
		}
		$done = dcn_run_setup(
			array(
				'home'   => ! empty( $_POST['dcn_home'] ) || ! empty( $_POST['dcn_home_replace'] ),
				'home_replace' => ! empty( $_POST['dcn_home_replace'] ),
				'guides' => ! empty( $_POST['dcn_guides'] ),
				'pages_refresh' => ! empty( $_POST['dcn_pages_refresh'] ),
				'wide'   => ! empty( $_POST['dcn_wide'] ),
				'menu'   => ! empty( $_POST['dcn_menu'] ),
				'footer' => ! empty( $_POST['dcn_footer'] ),
				'header' => ! empty( $_POST['dcn_header'] ),
				'pages'  => ! empty( $_POST['dcn_pages'] ),
				'event'  => ! empty( $_POST['dcn_event_page'] ),
				'icon'   => ! empty( $_POST['dcn_icon'] ),
			)
		);
	}
	$block = wp_is_block_theme();
	?>
	<div class="wrap">
		<h1>DCENOVA Site Setup</h1>
		<?php if ( $done ) : ?>
			<div class="notice notice-success"><p><strong>Done.</strong></p><ul style="list-style:disc;margin-left:20px">
				<?php foreach ( $done as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
			</ul><p><a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank">View your site</a></p></div>
		<?php endif; ?>
		<p>Tick what you want and click <strong>Set up my site</strong>. You can run this again at any time.</p>
		<form method="post">
			<?php wp_nonce_field( 'dcn_setup', 'dcn_setup_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Homepage</th><td><label><input type="checkbox" name="dcn_home" value="1" checked> Create the DCENOVA homepage (search box, popular stores, latest codes, deals, categories, how it works) and show it as the front page</label>
					<p class="description">A homepage made by DCENOVA is updated to the newest layout. A homepage you edited yourself is kept, unless you tick the box below.</p>
					<label><input type="checkbox" name="dcn_home_replace" value="1"> Replace my homepage with the newest DCENOVA layout (the old version stays in the page's Revisions)</label></td></tr>
				<tr><th scope="row">Shopping Guides</th><td><label><input type="checkbox" name="dcn_guides" value="1" checked> Create the "Guides" post category and the Guides page</label>
					<p class="description">Write a guide: Posts &gt; Add New, tick the <strong>Guides</strong> category. "Guides" appears in the menu and on the homepage once the first guide is published.</p></td></tr>
				<tr><th scope="row">Wide pages</th><td><label><input type="checkbox" name="dcn_wide" value="1" checked> Use the wide DCENOVA layout on the Stores, Coupons, Deals and Categories pages</label></td></tr>
				<tr><th scope="row">Your details</th><td>
					<p><label>Business name<br><input type="text" class="regular-text" name="dcn_business_name" value="<?php echo esc_attr( dcn_business_name() ); ?>"></label></p>
					<p><label>Shoppers email<br><input type="email" class="regular-text" name="dcn_contact_email" value="<?php echo esc_attr( dcn_contact_email() ); ?>"></label></p>
					<p><label>Brands &amp; partners email<br><input type="email" class="regular-text" name="dcn_partners_email" value="<?php echo esc_attr( dcn_partners_email() ); ?>"></label></p>
					<p><label>Privacy email<br><input type="email" class="regular-text" name="dcn_privacy_email" value="<?php echo esc_attr( dcn_privacy_email() ); ?>"></label></p>
					<p class="description">Used on the About, Partner, Contact and legal pages, the footer and the "List your store" box.</p></td></tr>
				<tr><th scope="row">Site pages</th><td><label><input type="checkbox" name="dcn_pages" value="1" checked> Create About, Partner with us, Contact, Privacy Policy, Terms of Use, Affiliate Disclosure and Cookie Policy (only the ones you do not have yet)</label>
					<p><label><input type="checkbox" name="dcn_pages_refresh" value="1"> Also update the pages I already have to the newest DCENOVA text (the old text stays in each page's Revisions)</label></p>
					<p class="description">Ready-made English text. These are general templates, not legal advice - read them once and edit anything that does not fit your business.</p></td></tr>
				<tr><th scope="row">Shopping events</th><td><label><input type="checkbox" name="dcn_event_page" value="1" checked> Create the event pages that are missing: New Year, Valentine's Day, Easter, Mother's Day, Father's Day, Summer Sale, Back to School, Labor Day, Halloween, 11.11, Black Friday &amp; Cyber Monday, Christmas</label>
					<p class="description">Dates are worked out every year. The red menu button, red bar and homepage banner show the next event; between events they show Hot Deals. Tag offers with the event name (e.g. <code>black-friday</code>, <code>valentines-day</code>, <code>mothers-day</code>) to put them on its page. A page you delete stays deleted.</p></td></tr>
				<tr><th scope="row">Site icon</th><td><label><input type="checkbox" name="dcn_icon" value="1" checked> Use the DCENOVA icon in browser tabs (only if you have not chosen one)</label></td></tr>
				<?php if ( $block ) : ?>
					<tr><th scope="row">Header</th><td><label><input type="checkbox" name="dcn_header" value="1" checked> Black DCENOVA header with logo, menu and a store search box on every page</label>
						<p class="description">To undo: Appearance &gt; Editor &gt; Patterns &gt; Header &gt; Reset.</p></td></tr>
					<tr><th scope="row">Top menu</th><td><label><input type="checkbox" name="dcn_menu" value="1" checked> Menu: Stores, Categories, Coupons, Deals</label></td></tr>
					<tr><th scope="row">Footer</th><td><label><input type="checkbox" name="dcn_footer" value="1" checked> Replace the theme's sample footer (Blog, Events, Shop, Patterns...) with the DCENOVA footer</label>
						<p class="description">The footer shows links to About, Contact, Privacy Policy, Terms, Affiliate Disclosure and Cookie Policy as soon as those pages are published. To undo: Appearance &gt; Editor &gt; Patterns &gt; Footer &gt; Reset.</p></td></tr>
				<?php else : ?>
					<tr><th scope="row">Menu &amp; footer</th><td><p class="description">Your theme is a classic theme: set the menu in Appearance &gt; Menus, and add the <code>[dcenova_footer]</code> shortcode to a footer widget.</p></td></tr>
				<?php endif; ?>
			</table>
			<?php submit_button( 'Set up my site' ); ?>
		</form>
	</div>
	<?php
}

/**
 * @return string[] What was done.
 */
function dcn_run_setup( $what ) {
	$what = wp_parse_args(
		(array) $what,
		array_fill_keys( array( 'home', 'home_replace', 'wide', 'menu', 'footer', 'header', 'pages', 'pages_refresh', 'event', 'icon', 'guides' ), false )
	);
	$log  = array();

	if ( $what['wide'] ) {
		$n = 0;
		foreach ( dcn_listing_pages() as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && in_array( get_page_template_slug( $page ), array( '', 'default' ), true ) ) {
				update_post_meta( $page->ID, '_wp_page_template', 'dcenova-wide' );
				++$n;
			}
		}
		$log[] = sprintf( 'Wide layout set on %d listing pages.', $n );
	}

	if ( $what['home'] ) {
		$home = get_page_by_path( 'home' );
		if ( ! $home ) {
			$id   = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Home',
					'post_name'    => 'home',
					'post_content' => dcn_home_markup(),
				)
			);
			$home = $id && ! is_wp_error( $id ) ? get_post( $id ) : null;
			$log[] = 'Homepage created.';
		} elseif ( '' === trim( $home->post_content ) || dcn_home_is_ours( $home->post_content ) || ! empty( $what['home_replace'] ) ) {
			$was_empty = '' === trim( $home->post_content );
			wp_update_post(
				array(
					'ID'           => $home->ID,
					'post_content' => dcn_home_markup(),
					'post_status'  => 'publish',
				)
			);
			$log[] = $was_empty ? 'Homepage content added to your existing "Home" page.' : 'Homepage updated to the newest DCENOVA layout (the old version is saved in the page\'s Revisions).';
		} else {
			$log[] = 'Your edited "Home" page was kept as it is. To get the newest layout, tick "Replace my homepage" and run again.';
		}
		if ( $home ) {
			if ( in_array( get_page_template_slug( $home ), array( '', 'default', 'page-no-title' ), true ) ) {
				update_post_meta( $home->ID, '_wp_page_template', 'dcenova-wide-no-title' );
			}
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home->ID );
			$log[] = '"Home" is now the front page.';
		}
	}

	if ( wp_is_block_theme() && $what['menu'] ) {
		$log[] = dcn_setup_menu_links();
	}
	if ( wp_is_block_theme() && $what['footer'] ) {
		$log[] = dcn_setup_footer();
	}
	if ( wp_is_block_theme() && ! empty( $what['header'] ) ) {
		$log[] = dcn_setup_header();
	}
	if ( ! empty( $what['pages'] ) ) {
		$log = array_merge( $log, dcn_setup_site_pages( array( 'about', 'partners', 'contact', 'privacy-policy', 'terms', 'affiliate-disclosure', 'cookie-policy', 'how-we-verify-deals' ), ! empty( $what['pages_refresh'] ) ) );
	}
	if ( ! empty( $what['event'] ) ) {
		$log = array_merge( $log, dcn_setup_event_pages() );
	}
	if ( ! empty( $what['guides'] ) ) {
		$log[] = dcn_setup_guides();
	}
	if ( ! empty( $what['icon'] ) ) {
		$log[] = dcn_setup_site_icon();
	}
	update_option( 'dcn_brand_on', 1 );

	update_option( 'dcn_setup_done', time() );
	update_option( 'dcn_setup_version', DCN_VERSION );
	return $log;
}

/** Is this homepage content an unedited DCENOVA layout (any version)? */
function dcn_home_is_ours( $content ) {
	$hash  = md5( preg_replace( '/\s+/', '', (string) $content ) );
	$known = array(
		'2182a443f4232a726dc4aea77c3d90bc', // 1.1.0 - 1.2.0
		'4982d153665a689c4732c4b0978da057', // 1.3.x
		'fa9a889401f2cf29307dc1e0eac8da98', // 2.0 - 2.4.0
		'2f8d9d357be2071774716c41a365d506', // 2.4.1
		'355b0c2bdf01c18556075404d9bbe23d', // 2.5.0 - 2.8.1
		'0b190fb6c32c814a45f4e65bc3748623', // 2.9.0 - 2.10.5
		'4d687a320388199de683eca69d791e9d', // 2.11.0 - 2.12.5
		md5( preg_replace( '/\s+/', '', dcn_home_markup() ) ),
	);
	return in_array( $hash, $known, true );
}

/** "Guides" post category + Guides page. */
function dcn_setup_guides() {
	if ( ! term_exists( 'guides', 'category' ) ) {
		wp_insert_term(
			'Guides',
			'category',
			array(
				'slug'        => 'guides',
				'description' => 'Shopping guides and product picks.',
			)
		);
	}
	$page = get_page_by_path( 'guides' );
	if ( ! $page || 'trash' === $page->post_status ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Shopping Guides',
				'post_name'    => 'guides',
				'post_content' => '<!-- wp:paragraph {"fontSize":"large"} --><p class="has-large-font-size">Honest picks and buying tips to help you choose the right product - with the best coupon codes to pay less.</p><!-- /wp:paragraph --><!-- wp:shortcode -->[dcenova_guides limit="30"]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_wp_page_template', 'dcenova-wide' );
		}
		return 'Shopping Guides set up (category "Guides" + Guides page).';
	}
	return 'Shopping Guides: category and page already exist.';
}

function dcn_home_markup() {
	$file = DCN_DIR . 'assets/home.html';
	return file_exists( $file ) ? (string) file_get_contents( $file ) : '<!-- wp:shortcode -->[dcenova_search]<!-- /wp:shortcode --><!-- wp:shortcode -->[dcenova_featured_stores]<!-- /wp:shortcode --><!-- wp:shortcode -->[dcenova_coupons limit="10"]<!-- /wp:shortcode -->'; // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/** Navigation menu used by the theme header (block themes use the newest menu when the header has none chosen). */
function dcn_setup_menu_links() {
	$items = '';
	foreach ( array(
		'stores'     => 'Stores',
		'categories' => 'Categories',
		'coupons'    => 'Coupons',
		'deals'      => 'Deals',
	) as $slug => $label ) {
		$page = get_page_by_path( $slug );
		if ( ! $page || 'publish' !== $page->post_status ) {
			continue;
		}
		$items .= '<!-- wp:navigation-link {"label":"' . esc_attr( $label ) . '","type":"page","id":' . (int) $page->ID . ',"url":"' . esc_url( get_permalink( $page ) ) . '","kind":"post-type"} /-->';
	}
	$existing = get_posts(
		array(
			'post_type'      => 'wp_navigation',
			'title'          => 'DCENOVA Menu',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
		)
	);
	$args = array(
		'post_type'    => 'wp_navigation',
		'post_status'  => 'publish',
		'post_title'   => 'DCENOVA Menu',
		'post_content' => $items,
		'post_date'    => current_time( 'mysql' ),
	);
	if ( $existing ) {
		$args['ID'] = $existing[0]->ID;
		wp_update_post( $args );
	} else {
		wp_insert_post( $args );
	}
	return 'Top menu set: Stores, Categories, Coupons, Deals.';
}

/** Save a customised "footer" template part for the active theme (same as editing it in the Site Editor). */
function dcn_setup_footer() {
	$content = '<!-- wp:group {"align":"full","className":"dcn-site-footer","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"' . dcn_wide_width() . '"}} -->'
		. '<div class="wp-block-group alignfull dcn-site-footer" style="padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--40)">'
		. '<!-- wp:shortcode -->[dcenova_footer]<!-- /wp:shortcode --></div><!-- /wp:group -->';
	return dcn_save_template_part( 'footer', 'Footer', $content, '[dcenova_footer]' ) ? 'DCENOVA footer set.' : 'The footer could not be changed.';
}

/** Black header: wordmark, menu, store search. */
function dcn_setup_header() {
	$content = '<!-- wp:group {"align":"full","className":"dcn-site-header","style":{"spacing":{"padding":{"top":"14px","bottom":"14px","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"' . dcn_wide_width() . '"}} -->'
		. '<div class="wp-block-group alignfull dcn-site-header" style="padding-top:14px;padding-right:var(--wp--preset--spacing--40);padding-bottom:14px;padding-left:var(--wp--preset--spacing--40)">'
		. '<!-- wp:html -->[dcenova_header]<!-- /wp:html --></div><!-- /wp:group -->'
		. '<!-- wp:html -->[dcenova_event_bar]<!-- /wp:html -->';
	return dcn_save_template_part( 'header', 'Header', $content, '[dcenova_header]' ) ? 'DCENOVA header set (logo, menu, search).' : 'The header could not be changed.';
}

/**
 * Create or update a theme template part in the database. The theme's own version is backed up once.
 */
function dcn_save_template_part( $slug, $title, $content, $marker ) {
	$theme    = get_stylesheet();
	$existing = get_posts(
		array(
			'post_type'      => 'wp_template_part',
			'name'           => $slug,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 1,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => $theme,
				),
			),
		)
	);
	if ( $existing ) {
		if ( ! str_contains( $existing[0]->post_content, $marker ) ) {
			update_option( 'dcn_' . $slug . '_backup', $existing[0]->post_content, false );
		}
		wp_update_post(
			array(
				'ID'           => $existing[0]->ID,
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
		return true;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'wp_template_part',
			'post_status'  => 'publish',
			'post_name'    => $slug,
			'post_title'   => $title,
			'post_content' => $content,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return false;
	}
	wp_set_object_terms( $id, $theme, 'wp_theme' );
	wp_set_object_terms( $id, $slug, 'wp_template_part_area' );
	return true;
}

function dcn_contact_email() {
	return apply_filters( 'dcn_contact_email', get_option( 'dcn_contact_email', 'Contact@dcenova.com' ) );
}
function dcn_partners_email() {
	return apply_filters( 'dcn_partners_email', get_option( 'dcn_partners_email', 'Partners@dcenova.com' ) );
}
function dcn_privacy_email() {
	return apply_filters( 'dcn_privacy_email', get_option( 'dcn_privacy_email', 'Privacy@dcenova.com' ) );
}
function dcn_business_name() {
	return apply_filters( 'dcn_business_name', get_option( 'dcn_business_name', 'DCE' ) );
}

/** Titles of the ready-made pages, by slug. */
function dcn_site_page_titles() {
	return array(
		'about'                => 'About Us',
		'partners'             => 'Partner with ' . get_bloginfo( 'name' ),
		'contact'              => 'Contact Us',
		'privacy-policy'       => 'Privacy Policy',
		'terms'                => 'Terms of Use',
		'affiliate-disclosure' => 'Affiliate Disclosure',
		'cookie-policy'        => 'Cookie Policy',
		'how-we-verify-deals'  => 'How We Verify Deals',
		'black-friday'         => dcn_event_page_title( 'black-friday' ),
		'christmas'            => dcn_event_page_title( 'christmas' ),
	);
}

/**
 * Create the ready-made pages that are missing. A published page with content is never touched.
 * WordPress's own draft "Privacy Policy" sample is replaced.
 *
 * @return string[]
 */
function dcn_setup_site_pages( $slugs, $refresh = false ) {
	$titles  = dcn_site_page_titles();
	$created = array();
	$kept    = array();
	foreach ( $slugs as $slug ) {
		$file = DCN_DIR . 'assets/pages/' . $slug . '.html';
		if ( ! isset( $titles[ $slug ] ) || ! file_exists( $file ) ) {
			continue;
		}
		$content = strtr(
			(string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			array(
				' {{site}} is run by {{business}}.' => '', // 2.24.3: the site goes by its own name only
				'{{site}}'  => esc_html( get_bloginfo( 'name' ) ),
				'{{url}}'   => esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'{{email}}'          => esc_html( dcn_contact_email() ),
				'{{partners_email}}' => esc_html( dcn_partners_email() ),
				'{{privacy_email}}'  => esc_html( dcn_privacy_email() ),
				'{{business}}'       => esc_html( dcn_business_name() ),
				'{{date}}'  => esc_html( gmdate( 'F j, Y', time() + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ),
			)
		);
		$content = preg_replace_callback(
			'#href="/([a-z-]+)/"#',
			function ( $m ) {
				return 'href="' . esc_url( home_url( '/' . $m[1] . '/' ) ) . '"';
			},
			$content
		);

		$page = get_page_by_path( $slug );
		if ( ! $refresh && $page && 'trash' !== $page->post_status && ( 'publish' === $page->post_status && '' !== trim( $page->post_content ) ) ) {
			$kept[] = $page->post_title;
			continue;
		}
		$args = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $titles[ $slug ],
			'post_name'    => $slug,
			'post_content' => $content,
		);
		if ( $page && 'trash' !== $page->post_status ) {
			$args['ID'] = $page->ID;
			$id         = wp_update_post( $args );
		} else {
			$id = wp_insert_post( $args );
		}
		if ( $id && ! is_wp_error( $id ) ) {
			$created[] = $titles[ $slug ] . ( $page && 'trash' !== $page->post_status && $refresh ? ' (updated)' : '' );
			if ( in_array( $slug, array( 'black-friday', 'christmas' ), true ) ) {
				update_post_meta( $id, '_wp_page_template', 'dcenova-wide' );
			}
			if ( 'privacy-policy' === $slug ) {
				update_option( 'wp_page_for_privacy_policy', $id );
			}
		}
	}
	$log = array();
	if ( $created ) {
		$log[] = 'Pages ready: ' . implode( ', ', $created ) . '.';
	}
	if ( $kept ) {
		$log[] = 'Kept your existing pages: ' . implode( ', ', $kept ) . '.';
	}
	return $log;
}

/** Use the bundled DCENOVA icon as the site icon, unless one is set. */
function dcn_setup_site_icon() {
	if ( get_option( 'site_icon' ) && wp_get_attachment_url( (int) get_option( 'site_icon' ) ) ) {
		return 'Site icon: kept the one you already have.';
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'dcenova-icon.png' );
	if ( ! $tmp || ! copy( DCN_DIR . 'assets/dcenova-icon.png', $tmp ) ) {
		return 'Site icon could not be added.';
	}
	$id = media_handle_sideload(
		array(
			'name'     => 'dcenova-icon.png',
			'tmp_name' => $tmp,
		),
		0,
		'DCENOVA icon'
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 'Site icon could not be added.';
	}
	update_option( 'site_icon', $id );
	return 'Site icon set.';
}

/** [dcenova_footer] - links to the site's pages that exist, disclosure and copyright. */
add_shortcode( 'dcenova_footer', 'dcn_sc_footer' );
function dcn_sc_footer() {
	$columns = array(
		'Shop'    => array(
			'stores'     => 'All Stores',
			'categories' => 'Categories',
			'coupons'    => 'Coupon Codes',
			'deals'      => 'Deals',
		),
		'Company' => array(
			'about'    => 'About Us',
			'partners' => 'For Brands',
			'contact'  => 'Contact',
			'guides'  => 'Shopping Guides',
			'how-we-verify-deals' => 'How We Verify Deals',
		),
		'Legal'   => array(
			'privacy-policy'       => 'Privacy Policy',
			'terms'                => 'Terms of Use',
			'affiliate-disclosure' => 'Affiliate Disclosure',
			'cookie-policy'        => 'Cookie Policy',
		),
	);
	// Popular stores column (most offers first) - helps shoppers and search engines.
	$top = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	usort(
		$top,
		function ( $a, $b ) {
			return dcn_store_offer_count( $b ) <=> dcn_store_offer_count( $a );
		}
	);
	$top = array_slice( $top, 0, 6 );
	$html  = '<div class="dcn dcn-footer"><div class="dcn-footer__grid' . ( $top ? ' dcn-footer__grid--5' : '' ) . '">';
	$html .= '<div class="dcn-footer__brand">' . ( function_exists( 'dcn_logo_html' ) ? dcn_logo_html( 'dcn-footer__name' ) : '<a class="dcn-footer__name" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>' )
		. '<p>' . esc_html( get_bloginfo( 'description' ) ) . '</p>'
		. dcn_disclosure_html( true ) . apply_filters( 'dcn_footer_brand_extra', '' ) . '</div>';
	foreach ( $columns as $title => $links ) {
		$items = '';
		foreach ( $links as $slug => $label ) {
			$page = get_page_by_path( $slug );
			if ( 'guides' === $slug && ! dcn_guides_count() ) {
				continue;
			}
			if ( $page && 'publish' === $page->post_status ) {
				$items .= '<li><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( $label ) . '</a></li>';
			}
		}
		if ( $items ) {
			$html .= '<nav class="dcn-footer__col" aria-label="' . esc_attr( $title ) . '"><h2>' . esc_html( $title ) . '</h2><ul>' . $items . '</ul></nav>';
		}
	}
	if ( $top ) {
		$items = '';
		foreach ( $top as $id ) {
			$items .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
		}
		$html .= '<nav class="dcn-footer__col" aria-label="Popular stores"><h2>Popular Stores</h2><ul>' . $items . '</ul></nav>';
	}
	$html .= '</div><p class="dcn-footer__copy">&copy; ' . esc_html( gmdate( 'Y' ) ) . ' ' . esc_html( get_bloginfo( 'name' ) ) . '. All rights reserved. &middot; <a href="mailto:' . esc_attr( dcn_contact_email() ) . '">' . esc_html( dcn_contact_email() ) . '</a></p></div>';
	return $html;
}

/**
 * 2.13: after an update, a homepage that still has an unedited DCENOVA layout gets the newest one by itself
 * (the old version stays in the page's Revisions). An edited homepage is never touched.
 */
add_action( 'admin_init', 'dcn_auto_update_home' );
function dcn_auto_update_home() {
	if ( get_option( 'dcn_home_layout_version' ) === DCN_VERSION || ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	update_option( 'dcn_home_layout_version', DCN_VERSION, false );
	// 2.16.5: purge now too (before headers are sent), not only at shutdown, so visitors get the new version's pages at once.
	do_action( 'litespeed_purge_all' );
	add_action(
		'shutdown',
		function () {
			dcn_bump_cache_version();
			do_action( 'litespeed_purge_all' ); // new version: visitors get fresh pages (LiteSpeed Cache)
		}
	);
	// 2.15.5: the site's tagline follows the Shopping Guide direction (only when it is still the old default).
	if ( 'Coupons & Deals from Top Global Stores' === html_entity_decode( (string) get_option( 'blogdescription' ), ENT_QUOTES, 'UTF-8' ) ) {
		update_option( 'blogdescription', 'Shopping Guides, Coupons & Deals' );
	}
	// Old placeholder title -> honest one ("Exclusive" was not always true).
	foreach ( get_posts( array( 'post_type' => 'dcn_coupon', 'post_status' => 'any', 'title' => 'Exclusive Discount Code', 'posts_per_page' => 200, 'fields' => 'ids' ) ) as $cid ) {
		wp_update_post( array( 'ID' => $cid, 'post_title' => dcn_placeholder_title( get_the_title( (int) get_post_meta( $cid, '_dcn_store_id', true ) ) ) ) );
	}
	// 2.22.0: offers without a code that still say "Promo Code" (ULANZI and ~130 stores) get an honest title now.
	if ( function_exists( 'dcn_no_code_offers_fix' ) ) {
		dcn_no_code_offers_fix();
	}
	// 2.23.0: name every store page by what it has ("Promo Codes" or "Deals").
	if ( function_exists( 'dcn_title_mode_refresh' ) ) {
		dcn_title_mode_refresh();
	}
	// New ready-made page (only created when missing - an existing page is never touched).
	if ( get_option( 'dcn_setup_done' ) && ! get_page_by_path( 'how-we-verify-deals' ) ) {
		dcn_setup_site_pages( array( 'how-we-verify-deals' ) );
	}
	// 2.16.0: the page still has the old DCENOVA text (it promised that reported codes are hidden, which the site has
	// not done since 2.14.2) -> the new text about cart tests. A page the owner rewrote is never touched.
	$verify = get_page_by_path( 'how-we-verify-deals' );
	if ( $verify && 'publish' === $verify->post_status && false !== strpos( $verify->post_content, 'it is hidden and checked again before it comes back' ) ) {
		dcn_setup_site_pages( array( 'how-we-verify-deals' ), true );
	}
	$home_id = (int) get_option( 'page_on_front' );
	$home    = $home_id ? get_post( $home_id ) : null;
	if ( ! $home || 'page' !== $home->post_type || ! dcn_home_is_ours( $home->post_content ) ) {
		return;
	}
	$new = dcn_home_markup();
	if ( preg_replace( '/\s+/', '', $home->post_content ) === preg_replace( '/\s+/', '', $new ) ) {
		return;
	}
	wp_update_post(
		array(
			'ID'           => $home->ID,
			'post_content' => $new,
		)
	);
	if ( function_exists( 'dcn_bump_cache_version' ) ) {
		dcn_bump_cache_version();
	}
	do_action( 'litespeed_purge_all' );
}


/** Link to the "How We Verify Deals" page, when it is published. */
function dcn_verify_page_url() {
	$page = get_page_by_path( 'how-we-verify-deals' );
	return $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
}

/**
 * 2.24.0, once: the ready-made legal pages were created while the admin screens were in Vietnamese, so their text says
 * "Last updated: Tháng 11 16, 2026". Rewritten in English, same date. Only that line changes; the page's own "modified"
 * date stays, because the policy itself did not change.
 */
add_action( 'init', 'dcn_fix_page_dates', 30 );
function dcn_fix_page_dates() {
	if ( get_option( 'dcn_2240_page_dates' ) ) {
		return;
	}
	update_option( 'dcn_2240_page_dates', 1, true );
	global $wpdb;
	$fixed = 0;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_content LIKE '%Last updated: Th%'" );
	foreach ( $rows as $row ) {
		$new = dcn_english_page_date( $row->post_content );
		if ( $new !== $row->post_content ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => (int) $row->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $row->ID );
			++$fixed;
		}
	}
	if ( $fixed && function_exists( 'dcn_note_content_change' ) ) {
		dcn_note_content_change(); // fresh pages for visitors
	}
}

/** "Last updated: Tháng 11 16, 2026" -> "Last updated: November 16, 2026" (nothing else in the text is touched). */
function dcn_english_page_date( $text ) {
	return (string) preg_replace_callback(
		'/(Last updated: )Tháng (\d{1,2}) (\d{1,2}), (\d{4})/u',
		function ( $m ) {
			if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[4] ) ) {
				return $m[0];
			}
			return $m[1] . gmdate( 'F j, Y', gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[4] ) );
		},
		(string) $text
	);
}

/**
 * 2.24.3, once: the Partners page still said "DCENOVA is run by DCE." while every other page says DCENOVA. That sentence
 * goes (owner, 29/12: the site goes by the name DCENOVA). Nothing else in the page changes.
 */
add_action( 'init', 'dcn_fix_run_by', 31 );
function dcn_fix_run_by() {
	if ( get_option( 'dcn_2243_run_by' ) ) {
		return;
	}
	update_option( 'dcn_2243_run_by', 1, true );
	$page = get_page_by_path( 'partners' );
	if ( ! $page ) {
		return;
	}
	$new = str_replace( ' DCENOVA is run by DCE.', '', $page->post_content );
	if ( $new === $page->post_content ) {
		return;
	}
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => (int) $page->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	clean_post_cache( (int) $page->ID );
	if ( function_exists( 'dcn_note_content_change' ) ) {
		dcn_note_content_change(); // fresh pages for visitors
	}
}
