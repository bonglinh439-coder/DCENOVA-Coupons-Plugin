<?php
/**
 * Shopping Guides: posts in the "Guides" category, product boxes with an affiliate
 * button and the store's best code, and a guide grid for the Guides page and homepage.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Term ID of the "Guides" post category (0 if missing). */
function dcn_guides_term_id() {
	$term = get_term_by( 'slug', 'guides', 'category' );
	return $term ? (int) $term->term_id : 0;
}

function dcn_guides_count() {
	$term = dcn_guides_term_id() ? get_term( dcn_guides_term_id(), 'category' ) : null;
	return $term && ! is_wp_error( $term ) ? (int) $term->count : 0;
}

/** URL of the Guides page, if published. */
function dcn_guides_url() {
	$page = get_page_by_path( 'guides' );
	return $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
}

/** Header menu: "Guides" after Deals, once there is at least one guide. */
add_filter( 'dcn_header_items', 'dcn_guides_menu_item' );
function dcn_guides_menu_item( $items ) {
	$url = dcn_guides_url();
	if ( ! $url || ! dcn_guides_count() ) {
		return $items;
	}
	$out = array();
	foreach ( $items as $item ) {
		$out[] = $item;
		if ( 'Deals' === $item[0] ) {
			$out[] = array( 'Guides', $url, '', 'guides' );
		}
	}
	if ( count( $out ) === count( $items ) ) {
		$out[] = array( 'Guides', $url, '', 'guides' );
	}
	return $out;
}

/**
 * [dcenova_guides limit="12" title=""] - grid of guides. Prints nothing when there are no guides,
 * so the homepage section stays hidden until the first guide is published.
 */
add_shortcode( 'dcenova_guides', 'dcn_sc_guides' );
function dcn_sc_guides( $atts ) {
	$atts = shortcode_atts(
		array(
			'limit'   => 12,
			'title'   => '',
			'eyebrow' => '',
			'more'    => '',
		),
		$atts,
		'dcenova_guides'
	);
	$term = dcn_guides_term_id();
	if ( ! $term ) {
		return '';
	}
	$limit = max( 1, min( 60, (int) $atts['limit'] ) );
	// The season's guides first (posts tagged with the current event, e.g. "christmas"), with a red label.
	$event  = function_exists( 'dcn_next_event' ) ? dcn_next_event() : null;
	$pinned = array();
	if ( $event ) {
		$tag_ids = array();
		foreach ( array_unique( array_merge( array( $event['slug'] ), (array) $event['tags'] ) ) as $slug ) {
			$t = get_term_by( 'slug', $slug, 'post_tag' );
			if ( $t ) {
				$tag_ids[] = (int) $t->term_id;
			}
		}
		if ( $tag_ids ) {
			$pinned = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'cat'            => $term,
					'tag__in'        => $tag_ids,
					'posts_per_page' => $limit,
				)
			);
		}
	}
	$rest  = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'cat'            => $term,
			'posts_per_page' => $limit,
			'post__not_in'   => wp_list_pluck( $pinned, 'ID' ),
		)
	);
	$posts = array_slice( array_merge( $pinned, $rest ), 0, $limit );
	if ( ! $posts ) {
		return is_page( 'guides' ) ? '<div class="dcn"><p class="dcn-empty">Our first shopping guides are on the way. Check back soon!</p></div>' : '';
	}
	$pinned_ids = wp_list_pluck( $pinned, 'ID' );
	$html       = '<div class="dcn dcn-guides">';
	if ( $atts['title'] ) {
		$words = explode( ' ', esc_html( $atts['title'] ) );
		$last  = array_pop( $words );
		$more  = $atts['more'] && dcn_guides_url() ? '<a class="dcn-guides__more" href="' . esc_url( dcn_guides_url() ) . '">' . esc_html( $atts['more'] ) . ' &rarr;</a>' : '';
		$html .= '<div class="dcn-guides__head"><div>' . ( $atts['eyebrow'] ? '<p class="dcn-guides__eyebrow">' . esc_html( $atts['eyebrow'] ) . '</p>' : '' )
			. '<h2 class="wp-block-heading dcn-home-h dcn-guides__title">' . ( $words ? implode( ' ', $words ) . ' ' : '' ) . '<span class="dcn-hl">' . $last . '</span></h2></div>' . $more . '</div>';
	}
	$html .= '<div class="dcn-guide-grid">';
	foreach ( $posts as $post ) {
		$thumb  = dcn_guide_thumb( $post );
		$season = in_array( $post->ID, $pinned_ids, true ) && $event;
		$label  = $season ? '<span class="dcn-guide__tag dcn-guide__tag--season">' . esc_html( $event['menu'] ) . '</span>' : '<span class="dcn-guide__tag">Guide</span>';
		$html  .= '<a class="dcn-guide' . ( $season ? ' dcn-guide--season' : '' ) . '" href="' . esc_url( get_permalink( $post ) ) . '">'
			. '<span class="dcn-guide__img">' . $label . ( $thumb ? $thumb : '<span class="dcn-guide__ph" aria-hidden="true">' . dcn_category_icon( 'guides' ) . '</span>' ) . '</span>'
			. '<span class="dcn-guide__body"><span class="dcn-guide__title">' . esc_html( get_the_title( $post ) ) . '</span>'
			. '<span class="dcn-guide__excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $post ), 22 ) ) . '</span>'
			. '<span class="dcn-guide__foot"><span class="dcn-guide__date"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>' . esc_html( get_the_date( 'M j, Y', $post ) ) . '</span><span class="dcn-guide__read">Read more &rarr;</span></span></span></a>';
	}
	$html .= '</div>';
	if ( ! $atts['title'] && $atts['more'] && dcn_guides_url() && dcn_guides_count() > count( $posts ) ) {
		$html .= '<p><a href="' . esc_url( dcn_guides_url() ) . '">' . esc_html( $atts['more'] ) . ' &rarr;</a></p>';
	}
	return $html . '</div>';
}

/** Store ID from a name or ID (0 if not found). */
function dcn_store_id_from( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	if ( is_numeric( $value ) ) {
		return 'dcn_store' === get_post_type( (int) $value ) ? (int) $value : 0;
	}
	$id = dcn_find_post_by_title( 'dcn_store', sanitize_text_field( $value ) );
	return $id && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * [dcenova_product name="" store="Store name" link="affiliate URL" image="URL or media ID" price="$49"
 *   badge="Best overall" pros="Soft|Warm" cons="Runs small"]Short description[/dcenova_product]
 * Button goes to `link`, or to the store's affiliate link. Shows the store's best active code under it.
 */
add_shortcode( 'dcenova_product', 'dcn_sc_product' );
function dcn_sc_product( $atts, $content = '' ) {
	$atts = shortcode_atts(
		array(
			'name'   => '',
			'store'  => '',
			'link'   => '',
			'image'  => '',
			'price'  => '',
			'badge'  => '',
			'pros'   => '',
			'cons'   => '',
			'button' => '',
		),
		$atts,
		'dcenova_product'
	);
	if ( '' === trim( $atts['name'] ) ) {
		return '';
	}
	$store_id   = dcn_store_id_from( $atts['store'] );
	$store_name = $store_id ? get_the_title( $store_id ) : sanitize_text_field( $atts['store'] );
	$link       = dcn_clean_url( $atts['link'] );
	if ( ! $link && $store_id ) {
		$link = dcn_go_url( 's', $store_id );
	}

	$image = '';
	if ( is_numeric( $atts['image'] ) && (int) $atts['image'] > 0 ) {
		$image = wp_get_attachment_image( (int) $atts['image'], 'medium', false, array( 'loading' => 'lazy', 'alt' => $atts['name'] ) );
	} elseif ( $atts['image'] ) {
		$image = '<img src="' . esc_url( $atts['image'] ) . '" alt="' . esc_attr( $atts['name'] ) . '" loading="lazy">';
	} elseif ( $store_id ) {
		// 2.11.2: a photo of this product (or another product) taken from the store's own website.
		$match = dcn_guide_product_match( $store_id, $atts['name'] );
		if ( $match ) {
			$image = wp_get_attachment_image( (int) $match['image'], 'medium', false, array( 'loading' => 'lazy', 'alt' => $atts['name'] ) );
			if ( ! $atts['link'] && ! empty( $match['exact'] ) ) {
				$deep = dcn_product_link( $store_id, $match['url'] );
				$link = $deep ? $deep : $link;
			}
		}
		if ( ! $image ) {
			$image = dcn_store_logo_html( $store_id, 'medium' );
		}
	}

	$list = function ( $text, $class, $label ) {
		$items = array_filter( array_map( 'trim', explode( '|', (string) $text ) ) );
		if ( ! $items ) {
			return '';
		}
		$out = '<div class="dcn-product__' . $class . '"><span class="dcn-product__list-title">' . esc_html( $label ) . '</span><ul>';
		foreach ( $items as $item ) {
			$out .= '<li>' . esc_html( $item ) . '</li>';
		}
		return $out . '</ul></div>';
	};

	$label = $atts['button'] ? $atts['button'] : ( $store_name ? 'Check price at ' . $store_name : 'Check price' );
	$html  = '<div class="dcn dcn-product">';
	if ( $atts['badge'] ) {
		$html .= '<span class="dcn-product__badge">' . esc_html( $atts['badge'] ) . '</span>';
	}
	$html .= '<div class="dcn-product__top">';
	$html .= '<div class="dcn-product__img">' . $image . '</div>';
	$html .= '<div class="dcn-product__info"><h3 class="dcn-product__name">' . esc_html( $atts['name'] ) . '</h3>';
	if ( $store_name || $atts['price'] ) {
		$html .= '<p class="dcn-product__meta">' . ( $atts['price'] ? '<strong>' . esc_html( $atts['price'] ) . '</strong>' : '' ) . ( $atts['price'] && $store_name ? ' &middot; ' : '' ) . ( $store_name ? 'at ' . ( $store_id ? '<a href="' . esc_url( get_permalink( $store_id ) ) . '">' . esc_html( $store_name ) . '</a>' : esc_html( $store_name ) ) : '' ) . '</p>';
	}
	$text = trim( wp_strip_all_tags( (string) $content ) );
	if ( $text ) {
		$html .= '<p class="dcn-product__desc">' . esc_html( $text ) . '</p>';
	}
	$html .= '</div></div>';
	$html .= '<div class="dcn-product__pc">' . $list( $atts['pros'], 'pros', 'Highlights' ) . $list( $atts['cons'], 'cons', 'Keep in mind' ) . '</div>';

	$html .= '<div class="dcn-product__actions">';
	if ( $link ) {
		$kind  = dcn_classify_product_link( $store_id, $link ); // 2.14.0: affiliate only when the link really is one.
		$html .= '<a class="dcn-btn" href="' . esc_url( $link ) . '" target="_blank" rel="nofollow sponsored noopener"' . dcn_action_attr( 'product' )
			. dcn_track_attr( 0, $store_id, $link, array( 'link_kind' => $kind[0], 'target_source' => $kind[1], 'destination_domain' => dcn_destination_domain( $store_id, $link ), 'label' => $label ) ) . '>' . esc_html( $label ) . '</a>';
	}
	if ( $store_id ) {
		$codes = dcn_get_coupons(
			array(
				'store' => $store_id,
				'type'  => 'code',
				'limit' => 1,
			)
		);
		if ( $codes && function_exists( 'dcn_code_not_typed' ) && dcn_code_not_typed( $codes[0]->ID ) ) {
			$codes = array(); // 2.16.1: nothing to type - the store page explains how to get it
		}
		if ( $codes ) {
			$code = $codes[0];
			$html .= '<div class="dcn-product__code"><span class="dcn-product__code-label">Extra savings: ' . esc_html( get_the_title( $code ) ) . '</span>'
				. '<button type="button" class="dcn-btn dcn-btn--outline dcn-reveal" data-go="' . esc_url( dcn_go_url( 'c', $code->ID ) ) . '" data-code="' . esc_attr( get_post_meta( $code->ID, '_dcn_code', true ) ) . '"' . dcn_reveal_data_attrs( $code->ID, $store_id ) . '><span class="dcn-reveal__label">Get Code</span><span class="dcn-reveal__peek" aria-hidden="true">' . esc_html( mb_substr( (string) get_post_meta( $code->ID, '_dcn_code', true ), -3 ) ) . '</span></button></div>';
		} elseif ( dcn_store_offer_count( $store_id ) ) {
			$html .= '<a class="dcn-product__more" href="' . esc_url( get_permalink( $store_id ) ) . '">See all ' . esc_html( $store_name ) . ' offers &rarr;</a>';
		}
	}
	return $html . '</div></div>';
}

/** Disclosure at the top of any guide that has product boxes. */
add_filter( 'the_content', 'dcn_guide_disclosure', 5 );
function dcn_guide_disclosure( $content ) {
	if ( is_singular( 'post' ) && in_the_loop() && is_main_query() && has_shortcode( $content, 'dcenova_product' ) ) {
		$content = '<div class="dcn">' . dcn_disclosure_html( true ) . '</div>' . $content;
	}
	return $content;
}

/* ---------- Clean template for guides: no comments box, wider column, more guides at the end ---------- */

add_filter( 'single_template_hierarchy', 'dcn_guide_template_hierarchy' );
function dcn_guide_template_hierarchy( $templates ) {
	if ( is_singular( 'post' ) && dcn_guides_term_id() && has_category( dcn_guides_term_id(), get_queried_object_id() ) ) {
		array_unshift( $templates, 'single-dcn-guide' );
	}
	return $templates;
}

add_action( 'init', 'dcn_register_guide_template', 20 );
function dcn_register_guide_template() {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'dcenova-coupons//single-dcn-guide',
		array(
			'title'       => 'Shopping Guide (DCENOVA)',
			'description' => 'Posts in the Guides category.',
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}}},"layout":{"type":"constrained","contentSize":"780px","wideSize":"' . dcn_wide_width() . '"}} -->'
				. '<main class="wp-block-group dcn-guide-page" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)">'
				. '<!-- wp:shortcode -->[dcenova_guide_header]<!-- /wp:shortcode -->'
				. '<!-- wp:post-title {"level":1} /-->'
				. '<!-- wp:shortcode -->[dcenova_guide_meta]<!-- /wp:shortcode -->'
				. '<!-- wp:post-featured-image {"aspectRatio":"16/9"} /-->'
				. '<!-- wp:post-content {"layout":{"type":"constrained","contentSize":"780px"}} /-->'
				. '<!-- wp:shortcode -->[dcenova_more_guides]<!-- /wp:shortcode -->'
				. '</main><!-- /wp:group -->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			'post_types'  => array( 'post' ),
		)
	);
}

/** Breadcrumbs above the guide title. */
add_shortcode( 'dcenova_guide_header', 'dcn_sc_guide_header' );
function dcn_sc_guide_header() {
	$crumbs = array( array( 'Home', home_url( '/' ) ) );
	if ( dcn_guides_url() ) {
		$crumbs[] = array( 'Shopping Guides', dcn_guides_url() );
	}
	$crumbs[] = array( html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ), get_permalink() );
	return '<div class="dcn">' . dcn_breadcrumbs_html( $crumbs ) . '</div>' . dcn_json_ld( dcn_breadcrumb_schema( $crumbs ) );
}

/** "Updated Nov 16, 2026 · 4 min read" */
add_shortcode( 'dcenova_guide_meta', 'dcn_sc_guide_meta' );
function dcn_sc_guide_meta() {
	$post    = get_post();
	$words   = str_word_count( wp_strip_all_tags( preg_replace( '/\[\/?[a-z_]+[^\]]*\]/i', ' ', (string) $post->post_content ) ) ); // product-box text counts too
	$minutes = max( 1, (int) round( $words / 220 ) );
	$date    = get_the_modified_date( 'M j, Y', $post );
	return '<div class="dcn"><p class="dcn-guide-meta">Updated ' . esc_html( $date ) . ' &middot; ' . (int) $minutes . ' min read</p></div>';
}

/** Three more guides at the end of a guide. */
add_shortcode( 'dcenova_more_guides', 'dcn_sc_more_guides' );
function dcn_sc_more_guides() {
	$term = dcn_guides_term_id();
	if ( ! $term ) {
		return '';
	}
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'cat'            => $term,
			'posts_per_page' => 3,
			'post__not_in'   => array( get_the_ID() ),
		)
	);
	if ( ! $posts ) {
		return '';
	}
	return '<div class="dcn dcn-guides dcn-guides--more"><h2 class="wp-block-heading dcn-guides__title">More shopping guides</h2>' . dcn_guide_cards_html( $posts ) . '</div>';
}

/** 2.17.0: small guide cards (picture, title, date), shared by "More shopping guides" and the category page. */
function dcn_guide_cards_html( $posts ) {
	$html = '<div class="dcn-guide-grid">';
	foreach ( $posts as $post ) {
		$thumb = dcn_guide_thumb( $post );
		$html .= '<a class="dcn-guide" href="' . esc_url( get_permalink( $post ) ) . '"><span class="dcn-guide__img">' . ( $thumb ? $thumb : '<span class="dcn-guide__ph" aria-hidden="true">' . dcn_category_icon( 'guides' ) . '</span>' ) . '</span><span class="dcn-guide__body"><span class="dcn-guide__title">' . esc_html( get_the_title( $post ) ) . '</span><span class="dcn-guide__date">' . esc_html( get_the_date( 'M j, Y', $post ) ) . '</span></span></a>';
	}
	return $html . '</div>';
}

/* Guides have no comment box: comments on guides are closed. */
add_filter( 'comments_open', 'dcn_guide_comments_closed', 10, 2 );
function dcn_guide_comments_closed( $open, $post_id ) {
	return dcn_guides_term_id() && 'post' === get_post_type( $post_id ) && has_category( dcn_guides_term_id(), $post_id ) ? false : $open;
}

/** Best matching saved product of a store for a product name: exact-ish title match first, else the first product. */
function dcn_guide_product_match( $store_id, $name ) {
	$items = get_post_meta( $store_id, '_dcn_products', true );
	if ( ! is_array( $items ) || ! $items ) {
		return null;
	}
	$words = array_filter( preg_split( '/[^a-z0-9]+/', strtolower( (string) $name ) ), function ( $w ) {
		return strlen( $w ) > 2;
	} );
	$best  = null;
	$score = 0;
	foreach ( $items as $it ) {
		if ( empty( $it['image'] ) ) {
			continue;
		}
		$title = strtolower( (string) $it['title'] );
		$hit   = 0;
		foreach ( $words as $w ) {
			if ( str_contains( $title, $w ) ) {
				++$hit;
			}
		}
		if ( $hit > $score ) {
			$score = $hit;
			$best  = $it;
		}
	}
	if ( $best && $words && $score >= max( 2, (int) ceil( count( $words ) / 2 ) ) ) {
		$best['exact'] = true;
		return $best;
	}
	// 2.13: no photo of another product - a wrong photo misleads the shopper. The box shows the store logo instead.
	return null;
}


/**
 * 2.13: picture for a guide card. The featured image, else the banner (or first product photo) of the first store
 * the guide features, so no card is a black box.
 */
function dcn_guide_thumb( $post ) {
	$thumb = get_the_post_thumbnail( $post, 'medium_large', array( 'loading' => 'lazy' ) );
	if ( $thumb ) {
		return $thumb;
	}
	$id = dcn_guide_fallback_image_id( $post );
	return $id ? wp_get_attachment_image( $id, 'medium_large', false, array( 'loading' => 'lazy', 'alt' => get_the_title( $post ) ) ) : '';
}

/** Attachment ID of the first featured store's banner / product photo (0 if none). */
function dcn_guide_fallback_image_id( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return 0;
	}
	preg_match_all( '/\[dcenova_(?:product|coupons|store_card)[^\]]*\bstore=["\']([^"\']+)["\']/', (string) $post->post_content, $m );
	foreach ( array_unique( $m[1] ) as $ref ) {
		$sid = dcn_store_id_from( $ref );
		if ( ! $sid ) {
			continue;
		}
		$banner = (int) get_post_meta( $sid, '_dcn_banner_id', true );
		if ( $banner && wp_attachment_is_image( $banner ) ) {
			return $banner;
		}
		$items = array_filter( (array) get_post_meta( $sid, '_dcn_products', true ), 'is_array' );
		foreach ( $items as $it ) {
			if ( ! empty( $it['image'] ) && wp_attachment_is_image( (int) $it['image'] ) ) {
				return (int) $it['image'];
			}
		}
	}
	return 0;
}
