<?php
/**
 * Content types: Stores (public pages), Coupons (listed inside pages) and Categories.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function dcn_register_content_types() {
	register_post_type(
		'dcn_store',
		array(
			'labels'        => array(
				'name'               => 'Stores',
				'singular_name'      => 'Store',
				'add_new'            => 'Add Store',
				'add_new_item'       => 'Add New Store',
				'edit_item'          => 'Edit Store',
				'new_item'           => 'New Store',
				'view_item'          => 'View Store',
				'search_items'       => 'Search Stores',
				'not_found'          => 'No stores found',
				'all_items'          => 'All Stores',
				'menu_name'          => 'Stores',
				'featured_image'     => 'Store logo',
				'set_featured_image' => 'Set store logo',
			),
			'public'        => true,
			'has_archive'   => false,
			'rewrite'       => array(
				'slug'       => 'store',
				'with_front' => false,
			),
			'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
			'menu_icon'     => 'dashicons-store',
			'menu_position' => 25,
			'show_in_rest'  => false,
		)
	);

	register_post_type(
		'dcn_coupon',
		array(
			'labels'              => array(
				'name'          => 'Coupons',
				'singular_name' => 'Coupon',
				'add_new'       => 'Add Coupon',
				'add_new_item'  => 'Add New Coupon / Deal',
				'edit_item'     => 'Edit Coupon',
				'new_item'      => 'New Coupon',
				'search_items'  => 'Search Coupons',
				'not_found'     => 'No coupons found',
				'all_items'     => 'All Coupons',
				'menu_name'     => 'Coupons',
			),
			'public'              => false,
			'show_ui'             => true,
			'exclude_from_search' => true,
			'supports'            => array( 'title', 'editor' ),
			'menu_icon'           => 'dashicons-tickets-alt',
			'menu_position'       => 26,
			'show_in_rest'        => false,
		)
	);

	register_taxonomy(
		'dcn_category',
		array( 'dcn_store', 'dcn_coupon' ),
		array(
			'labels'            => array(
				'name'          => 'Store Categories',
				'singular_name' => 'Store Category',
				'menu_name'     => 'Categories',
				'all_items'     => 'All Categories',
				'edit_item'     => 'Edit Category',
				'add_new_item'  => 'Add New Category',
				'search_items'  => 'Search Categories',
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_admin_column' => true,
			'show_in_rest'      => false,
			'rewrite'           => array(
				'slug'       => 'category',
				'with_front' => false,
			),
		)
	);
}
add_action( 'init', 'dcn_register_content_types' );
