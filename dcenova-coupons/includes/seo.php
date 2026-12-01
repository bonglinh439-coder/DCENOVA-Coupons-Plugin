<?php
/**
 * 2.13: SEO extras (skipped when an SEO plugin such as Yoast or Rank Math is active, except the noindex rules
 * for thin pages, which those plugins also handle).
 * - A description for every page (listing pages, event pages, guides, About / legal pages).
 * - Clearer titles for the listing pages ("Verified Coupon Codes - November 2026").
 * - Organization + WebSite data on the homepage, Article data on guides, breadcrumbs on category pages.
 * - Thin pages kept out of Google: author, tag, date and attachment pages; event pages that never had an offer
 *   while they are out of season.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Description for pages the main function does not cover. */
function dcn_extra_description() {
	$month = gmdate( 'F Y' );
	if ( function_exists( 'dcn_current_listing_page' ) && dcn_current_listing_page() ) {
		$map = array(
			'stores'     => 'Every store on %s from A to Z, with its coupon codes, deals and free shipping offers. Updated every day.',
			'categories' => 'Find coupon codes and deals by category - electronics, fashion, beauty, home, e-bikes and more. Updated for ' . $month . '.',
			'coupons'    => 'Coupon codes from global brands for ' . $month . ', with where each code works. Updated every day.',
			'deals'      => 'Today\'s sales, free shipping and sign-up offers from global brands - no code needed. Updated every day.',
			'guides'     => 'Buying guides that help you pick the right product and pay less, with the best coupon codes for each store.',
		);
		$slug = dcn_current_listing_page();
		return isset( $map[ $slug ] ) ? sprintf( $map[ $slug ], get_bloginfo( 'name' ) ) : '';
	}
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( ! $post ) {
			return '';
		}
		if ( 'page' === $post->post_type && function_exists( 'dcn_event_defs' ) && isset( dcn_event_defs()[ $post->post_name ] ) ) {
			$def = dcn_event_defs()[ $post->post_name ];
			$occ = dcn_event_occurrence( $post->post_name );
			$intro = ! empty( $def['intro'] ) ? $def['intro'] : '';
			return trim( $def['name'] . ' ' . $occ['year'] . ': ' . $intro );
		}
		if ( has_excerpt( $post ) ) {
			return get_the_excerpt( $post );
		}
		$text = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		return $text ? wp_trim_words( $text, 28, '...' ) : '';
	}
	return '';
}

add_action( 'wp_head', 'dcn_seo_head_extras', 2 );
function dcn_seo_head_extras() {
	if ( dcn_seo_plugin_active() ) {
		return;
	}
	$covered = is_singular( 'dcn_store' ) || is_tax( 'dcn_category' ) || is_front_page();
	if ( ! $covered && ! is_search() && ! is_404() ) {
		$desc = dcn_extra_description();
		if ( $desc ) {
			$desc = html_entity_decode( wp_strip_all_tags( $desc ), ENT_QUOTES, 'UTF-8' );
			if ( function_exists( 'mb_strlen' ) && mb_strlen( $desc ) > 160 ) {
				$desc = rtrim( mb_substr( $desc, 0, 157 ), " ,.-" ) . '...';
			}
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
	}
	$graph = array();
	if ( is_front_page() ) {
		$logo    = get_site_icon_url( 512 );
		$graph[] = array_filter(
			array(
				'@type' => 'Organization',
				'@id'   => home_url( '/#organization' ),
				'name'  => get_bloginfo( 'name' ),
				'url'   => home_url( '/' ),
				'logo'  => $logo ? $logo : null,
				'email' => function_exists( 'dcn_contact_email' ) ? dcn_contact_email() : null,
			)
		);
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => home_url( '/#website' ),
			'name'            => get_bloginfo( 'name' ),
			'url'             => home_url( '/' ),
			'publisher'       => array( '@id' => home_url( '/#organization' ) ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}&post_type=dcn_store' ),
				'query-input' => 'required name=search_term_string',
			),
		);
	}
	if ( is_singular( 'post' ) ) {
		$post    = get_queried_object();
		$img     = has_post_thumbnail( $post ) ? wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'large' ) : '';
		$graph[] = array_filter(
			array(
				'@type'            => 'Article',
				'headline'         => wp_strip_all_tags( get_the_title( $post ) ),
				'datePublished'    => get_the_date( 'c', $post ),
				'dateModified'     => get_the_modified_date( 'c', $post ),
				'image'            => $img ? array( $img ) : null,
				// The site writes the guides as a team: no made-up person as the author.
				'author'           => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
				'publisher'        => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
				'mainEntityOfPage' => get_permalink( $post ),
			)
		);
	}
	if ( is_tax( 'dcn_category' ) ) {
		$term  = get_queried_object();
		$items = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => home_url( '/' ) ) );
		$cats  = get_page_by_path( 'categories' );
		if ( $cats && 'publish' === $cats->post_status ) {
			$items[] = array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Categories', 'item' => get_permalink( $cats ) );
		}
		$items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => $term->name, 'item' => get_term_link( $term ) );
		$graph[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $items );
	}
	if ( $graph ) {
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}
}

/* Clearer titles for the listing pages. */
add_filter( 'document_title_parts', 'dcn_listing_titles', 20 );
function dcn_listing_titles( $parts ) {
	if ( dcn_seo_plugin_active() || ! function_exists( 'dcn_current_listing_page' ) ) {
		return $parts;
	}
	$month = gmdate( 'F Y' );
	$map   = array(
		'stores'     => 'All Stores A-Z: Coupons & Deals',
		'categories' => 'Coupons & Deals by Category',
		'coupons'    => 'Coupon Codes & Promo Codes - ' . $month,
		'deals'      => 'Today\'s Deals & Free Shipping - ' . $month,
		'guides'     => 'Shopping Guides & Buying Tips',
	);
	$slug = dcn_current_listing_page();
	if ( isset( $map[ $slug ] ) ) {
		$parts['title'] = $map[ $slug ];
	}
	return $parts;
}

/* Thin pages out of Google (also out of the sitemap). */
add_filter( 'wp_robots', 'dcn_thin_page_robots', 20 );
function dcn_thin_page_robots( $robots ) {
	if ( ! did_action( 'wp' ) || is_admin() ) {
		return $robots; // error screens and the admin run before the page query
	}
	$thin = is_author() || is_tag() || is_date() || is_attachment() || ( is_paged() && ! is_tax( 'dcn_category' ) && ! is_category() );
	if ( ! $thin && is_page() && function_exists( 'dcn_event_defs' ) ) {
		$post = get_queried_object();
		if ( $post && isset( dcn_event_defs()[ $post->post_name ] ) && ! dcn_event_page_has_content( $post->post_name ) ) {
			$thin = true;
		}
	}
	if ( $thin ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['max-image-preview'] );
	}
	return $robots;
}

/** An event page is worth indexing when it is in season, or when this site ever had an offer for that event. */
function dcn_event_page_has_content( $slug ) {
	foreach ( dcn_active_events() as $ev ) {
		if ( $ev['slug'] === $slug ) {
			return true;
		}
	}
	$def = dcn_event_defs()[ $slug ];
	return (bool) dcn_get_coupons(
		array(
			'event'           => implode( ',', $def['tags'] ),
			'include_expired' => true,
			'limit'           => 1,
		)
	);
}

/* No author pages in the sitemap (they are noindex). */
add_filter( 'wp_sitemaps_add_provider', 'dcn_sitemap_providers', 10, 2 );
function dcn_sitemap_providers( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}
add_filter( 'wp_sitemaps_taxonomies', 'dcn_sitemap_taxonomies' );
function dcn_sitemap_taxonomies( $taxonomies ) {
	unset( $taxonomies['post_tag'], $taxonomies['post_format'] );
	return $taxonomies;
}
/* Empty store categories stay out of the sitemap. */
add_filter( 'wp_sitemaps_taxonomies_query_args', 'dcn_sitemap_tax_args', 10, 2 );
function dcn_sitemap_tax_args( $args, $taxonomy ) {
	if ( 'dcn_category' === $taxonomy ) {
		$args['hide_empty'] = true;
	}
	return $args;
}

/* ---------- 2.13.2: telling search engines about new and changed pages ----------
 * Google no longer accepts "pings": it reads the sitemap. So every sitemap entry carries an exact "last changed" date,
 * which Google uses to re-crawl. Bing (and other IndexNow engines) are told right away when a page is published or changed.
 */
add_filter( 'wp_sitemaps_posts_entry', 'dcn_sitemap_lastmod', 10, 2 );
function dcn_sitemap_lastmod( $entry, $post ) {
	$entry['lastmod'] = get_post_modified_time( 'c', true, $post );
	return $entry;
}

/** IndexNow key (made once), served at /{key}.txt so search engines can confirm the site. */
function dcn_indexnow_key() {
	$k = (string) get_option( 'dcn_indexnow_key' );
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) ) {
		$k = md5( wp_generate_password( 40, true, true ) );
		update_option( 'dcn_indexnow_key', $k, false );
	}
	return $k;
}
add_action( 'template_redirect', 'dcn_indexnow_key_file', 0 );
function dcn_indexnow_key_file() {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( $path === dcn_indexnow_key() . '.txt' ) {
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo dcn_indexnow_key(); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}

/* A guide, page or store goes live or changes: tell IndexNow (Bing, Yandex, Seznam...). Not on a test site. */
add_action( 'transition_post_status', 'dcn_indexnow_on_publish', 20, 3 );
function dcn_indexnow_on_publish( $new, $old, $post ) {
	if ( 'publish' !== $new || ! in_array( $post->post_type, array( 'post', 'page', 'dcn_store' ), true ) || wp_is_post_revision( $post ) ) {
		return;
	}
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( 'production' !== wp_get_environment_type() && ! apply_filters( 'dcn_indexnow_always', false ) || preg_match( '/(^localhost$|\.local$|\.test$)/', $host ) ) {
		return;
	}
	$sent = (array) get_transient( 'dcn_indexnow_sent' );
	if ( isset( $sent[ $post->ID ] ) ) {
		return; // once a day per page is enough
	}
	$sent[ $post->ID ] = 1;
	set_transient( 'dcn_indexnow_sent', $sent, DAY_IN_SECONDS );
	wp_remote_post(
		'https://api.indexnow.org/indexnow',
		array(
			'timeout'  => 5,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode(
				array(
					'host'        => $host,
					'key'         => dcn_indexnow_key(),
					'keyLocation' => home_url( '/' . dcn_indexnow_key() . '.txt' ),
					'urlList'     => array( get_permalink( $post ) ),
				)
			),
		)
	);
}
