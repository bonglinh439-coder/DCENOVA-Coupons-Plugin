<?php
/**
 * 2.13.7: optional one-click updates. When an "update link" is saved (Stores > Google Sheet Sync), WordPress checks it
 * twice a day like any plugin; a newer version shows the normal "Update now" button in Plugins.
 * The link points to a small JSON file: {"version":"2.13.8","package":"https://.../dcenova-coupons.zip","notes":"..."}.
 * Nothing happens while the link is empty.
 *
 * @package DCENOVA_Coupons
 */

defined( 'ABSPATH' ) || exit;

/** The update file, read at most every 6 hours. @return array|null */
function dcn_update_manifest( $fresh = false ) {
	$url = (string) get_option( 'dcn_update_url', '' );
	if ( '' === $url ) {
		return null;
	}
	$data = $fresh ? false : get_transient( 'dcn_update_manifest' );
	if ( false === $data ) {
		$data = array();
		$res  = wp_remote_get( $url, array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $json ) && ! empty( $json['version'] ) && ! empty( $json['package'] ) && preg_match( '#^https://#i', (string) $json['package'] ) ) {
				$data = array(
					'version' => sanitize_text_field( (string) $json['version'] ),
					'package' => esc_url_raw( (string) $json['package'] ),
					'notes'   => sanitize_textarea_field( (string) ( $json['notes'] ?? '' ) ),
					// 2.14.0: optional "sha256" of the zip - when present, a download that does not match is refused.
					'sha256'  => preg_match( '/^[a-f0-9]{64}$/i', (string) ( $json['sha256'] ?? '' ) ) ? strtolower( (string) $json['sha256'] ) : '',
				);
			}
		}
		set_transient( 'dcn_update_manifest', $data, 6 * HOUR_IN_SECONDS );
	}
	return $data ? $data : null;
}

add_filter( 'pre_set_site_transient_update_plugins', 'dcn_updater_check' );
function dcn_updater_check( $transient ) {
	if ( ! is_object( $transient ) ) {
		return $transient;
	}
	// 2.14.4: "Check again" on Dashboard > Updates also reads the update link again (not the 6-hour copy).
	$m = dcn_update_manifest( is_admin() && ! empty( $_GET['force-check'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $m ) {
		return $transient;
	}
	$file = plugin_basename( DCN_FILE );
	$item = (object) array(
		'id'          => 'dcenova-coupons',
		'slug'        => 'dcenova-coupons',
		'plugin'      => $file,
		'new_version' => $m['version'],
		'package'     => $m['package'],
		'url'         => home_url( '/' ),
	);
	if ( version_compare( $m['version'], DCN_VERSION, '>' ) ) {
		$transient->response[ $file ] = $item;
	} else {
		$transient->no_update[ $file ] = $item;
	}
	return $transient;
}

add_filter( 'upgrader_pre_download', 'dcn_updater_verify_package', 10, 3 );
/** 2.14.0: when the update file gives a sha256, the downloaded zip must match it before WordPress installs it. */
function dcn_updater_verify_package( $reply, $package, $upgrader ) {
	if ( false !== $reply ) {
		return $reply;
	}
	$m = dcn_update_manifest();
	if ( ! $m || empty( $m['sha256'] ) || $package !== $m['package'] ) {
		return $reply;
	}
	if ( ! function_exists( 'download_url' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$file = download_url( $package, 300 );
	if ( is_wp_error( $file ) ) {
		return $file;
	}
	if ( ! hash_equals( $m['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
		wp_delete_file( $file );
		return new WP_Error( 'dcn_bad_package', 'DCENOVA Coupons: the downloaded file does not match the sha256 in the update file. Nothing was installed.' );
	}
	return $file;
}

add_filter( 'plugins_api', 'dcn_updater_details', 10, 3 );
function dcn_updater_details( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'dcenova-coupons' !== $args->slug ) {
		return $result;
	}
	$m = dcn_update_manifest();
	if ( ! $m ) {
		return $result;
	}
	return (object) array(
		'name'          => 'DCENOVA Coupons',
		'slug'          => 'dcenova-coupons',
		'version'       => $m['version'],
		'download_link' => $m['package'],
		'sections'      => array( 'changelog' => nl2br( esc_html( $m['notes'] ? $m['notes'] : 'New version ' . $m['version'] . '.' ) ) ),
	);
}
