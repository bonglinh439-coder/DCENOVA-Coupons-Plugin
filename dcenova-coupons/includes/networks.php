<?php
/**
 * Network Sync: pull authorised codes and deals from Awin, Impact and CJ every day.
 *
 * Every offer comes from the brand's own affiliate programme, with the network's tracking link,
 * dates, regions and terms. Offers the network stops listing are taken off the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Settings ---------- */

function dcn_net_settings() {
	return wp_parse_args(
		(array) get_option( 'dcn_networks', array() ),
		array(
			'awin_on'        => '',
			'awin_publisher' => '',
			'awin_token'     => '',
			'impact_on'      => '',
			'impact_sid'     => '',
			'impact_token'   => '',
			'cj_on'          => '',
			'cj_token'       => '',
			'cj_website'     => '',
			'publish'        => 'publish', // publish | pending
			'remove'         => '1',
		)
	);
}

/** API base URLs (a filter lets tests point them elsewhere). */
function dcn_net_base( $network ) {
	$bases = array(
		'awin'   => 'https://api.awin.com',
		'impact' => 'https://api.impact.com',
		'cj'     => 'https://link-search.api.cj.com',
	);
	return apply_filters( 'dcn_network_api_base', $bases[ $network ], $network );
}

add_action( 'admin_menu', 'dcn_net_menu' );
function dcn_net_menu() {
	add_submenu_page( 'edit.php?post_type=dcn_store', 'Network Sync', 'Network Sync', 'manage_options', 'dcn-networks', 'dcn_net_page' );
}

/** Show only the last 4 characters of a saved secret. */
function dcn_mask( $value ) {
	$value = (string) $value;
	return '' === $value ? '' : str_repeat( '•', 8 ) . substr( $value, -4 );
}

function dcn_net_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s       = dcn_net_settings();
	$message = '';
	if ( isset( $_POST['dcn_net_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcn_net_nonce'] ) ), 'dcn_net' ) ) {
		foreach ( array( 'awin_on', 'impact_on', 'cj_on', 'remove' ) as $key ) {
			$s[ $key ] = empty( $_POST[ $key ] ) ? '' : '1';
		}
		foreach ( array( 'awin_publisher', 'impact_sid', 'cj_website' ) as $key ) {
			$s[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) );
		}
		// Secrets: an empty box keeps the saved value.
		foreach ( array( 'awin_token', 'impact_token', 'cj_token' ) as $key ) {
			$value = trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ?? '' ) ) );
			if ( '' !== $value ) {
				$s[ $key ] = $value;
			}
		}
		$s['publish'] = 'pending' === ( $_POST['publish'] ?? '' ) ? 'pending' : 'publish';
		update_option( 'dcn_networks', $s, false );
		$message = 'Settings saved.';
		if ( ! empty( $_POST['dcn_sync_now'] ) ) {
			$log     = dcn_net_sync_all();
			$message = 'Sync finished. See the results below.';
			unset( $log );
		}
	}
	$log = (array) get_option( 'dcn_net_log', array() );
	$next = wp_next_scheduled( 'dcn_network_sync' );
	?>
	<div class="wrap">
		<h1>Network Sync</h1>
		<p>Get coupon codes and deals <strong>automatically</strong> from the brands you work with on your affiliate networks. Only offers the brands made available to you are used, with your tracking links, dates, regions and terms. The sync runs twice a day; offers the network stops listing are taken off your site.</p>
		<?php if ( $message ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $message ); ?></p></div>
		<?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'dcn_net', 'dcn_net_nonce' ); ?>
			<h2>Awin</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Use Awin</th><td><label><input type="checkbox" name="awin_on" value="1" <?php checked( $s['awin_on'], '1' ); ?>> Get offers from my joined Awin programmes</label></td></tr>
				<tr><th scope="row">Publisher ID</th><td><input type="text" name="awin_publisher" value="<?php echo esc_attr( $s['awin_publisher'] ); ?>" class="regular-text" placeholder="e.g. 1234567"><p class="description">Shown at the top of your Awin account, next to your name.</p></td></tr>
				<tr><th scope="row">API token</th><td><input type="password" name="awin_token" value="" class="regular-text" placeholder="<?php echo esc_attr( $s['awin_token'] ? dcn_mask( $s['awin_token'] ) . ' (saved)' : 'Paste your token' ); ?>" autocomplete="off"><p class="description">Awin: your name (top right) &gt; <strong>API Credentials</strong> &gt; show / create token.</p></td></tr>
			</table>
			<h2>Impact</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Use Impact</th><td><label><input type="checkbox" name="impact_on" value="1" <?php checked( $s['impact_on'], '1' ); ?>> Get promo codes and deals from my Impact brands</label></td></tr>
				<tr><th scope="row">Account SID</th><td><input type="text" name="impact_sid" value="<?php echo esc_attr( $s['impact_sid'] ); ?>" class="regular-text" placeholder="e.g. IRabc123..."></td></tr>
				<tr><th scope="row">Auth Token</th><td><input type="password" name="impact_token" value="" class="regular-text" placeholder="<?php echo esc_attr( $s['impact_token'] ? dcn_mask( $s['impact_token'] ) . ' (saved)' : 'Paste your token' ); ?>" autocomplete="off"><p class="description">Impact: Settings (gear) &gt; <strong>API</strong>. Copy the Account SID and Auth Token. Read-only access is enough.</p></td></tr>
			</table>
			<h2>CJ</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Use CJ</th><td><label><input type="checkbox" name="cj_on" value="1" <?php checked( $s['cj_on'], '1' ); ?>> Get coupons, sales and free shipping links from my joined CJ advertisers</label></td></tr>
				<tr><th scope="row">Website ID (PID)</th><td><input type="text" name="cj_website" value="<?php echo esc_attr( $s['cj_website'] ); ?>" class="regular-text" placeholder="e.g. 9876543"><p class="description">CJ: Account &gt; Websites (the ID of your website / property).</p></td></tr>
				<tr><th scope="row">Personal Access Token</th><td><input type="password" name="cj_token" value="" class="regular-text" placeholder="<?php echo esc_attr( $s['cj_token'] ? dcn_mask( $s['cj_token'] ) . ' (saved)' : 'Paste your token' ); ?>" autocomplete="off"><p class="description">Create it at developers.cj.com &gt; Authentication &gt; Personal Access Tokens.</p></td></tr>
			</table>
			<h2>Options</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">New offers</th><td>
					<label><input type="radio" name="publish" value="publish" <?php checked( $s['publish'], 'publish' ); ?>> Publish at once (they come from the brand, so they are allowed)</label><br>
					<label><input type="radio" name="publish" value="pending" <?php checked( $s['publish'], 'pending' ); ?>> Keep as <em>Pending</em> so I can check them first</label></td></tr>
				<tr><th scope="row">Ended offers</th><td><label><input type="checkbox" name="remove" value="1" <?php checked( $s['remove'], '1' ); ?>> Take offers off the site when the network no longer lists them</label></td></tr>
			</table>
			<p>
				<?php submit_button( 'Save settings', 'secondary', 'dcn_save', false ); ?>
				<button type="submit" name="dcn_sync_now" value="1" class="button button-primary">Save &amp; sync now</button>
			</p>
		</form>
		<h2>Last sync</h2>
		<?php if ( $next ) : ?>
			<p>Next automatic sync: <?php echo esc_html( wp_date( 'M j, Y H:i', $next ) ); ?>.</p>
		<?php endif; ?>
		<?php if ( ! $log ) : ?>
			<p>Not run yet.</p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:900px"><thead><tr><th>Network</th><th>When</th><th>Offers found</th><th>New</th><th>Updated</th><th>Taken off</th><th>New stores</th><th>Problems</th></tr></thead><tbody>
			<?php foreach ( $log as $net => $row ) : ?>
				<tr><td><?php echo esc_html( dcn_net_label( $net ) ); ?></td><td><?php echo esc_html( wp_date( 'M j, H:i', (int) $row['time'] ) ); ?></td><td><?php echo (int) $row['found']; ?></td><td><?php echo (int) $row['new']; ?></td><td><?php echo (int) $row['updated']; ?></td><td><?php echo (int) $row['removed']; ?></td><td><?php echo (int) $row['stores']; ?></td><td><?php echo esc_html( $row['error'] ? $row['error'] : '-' ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

/* ---------- Schedule ---------- */

add_action( 'init', 'dcn_net_schedule' );
function dcn_net_schedule() {
	$s  = dcn_net_settings();
	$on = $s['awin_on'] || $s['impact_on'] || $s['cj_on'];
	$at = wp_next_scheduled( 'dcn_network_sync' );
	if ( $on && ! $at ) {
		wp_schedule_event( time() + 300, 'twicedaily', 'dcn_network_sync' );
	} elseif ( ! $on && $at ) {
		wp_clear_scheduled_hook( 'dcn_network_sync' );
	}
}
add_action( 'dcn_network_sync', 'dcn_net_sync_all' );

/** Run every enabled network. */
function dcn_net_sync_all() {
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 );
	}
	$s   = dcn_net_settings();
	$log = (array) get_option( 'dcn_net_log', array() );
	foreach ( array( 'awin', 'impact', 'cj' ) as $net ) {
		if ( empty( $s[ $net . '_on' ] ) ) {
			continue;
		}
		$fetch  = 'dcn_net_fetch_' . $net;
		$offers = call_user_func( $fetch, $s );
		if ( is_wp_error( $offers ) ) {
			$log[ $net ] = array_merge( dcn_net_empty_log(), array( 'error' => $offers->get_error_message() ) );
			continue;
		}
		$log[ $net ] = dcn_net_apply( $net, $offers, $s );
	}
	update_option( 'dcn_net_log', $log, false );
	dcn_net_queue_logos();
	return $log;
}

function dcn_net_label( $net ) {
	$names = array(
		'awin'   => 'Awin',
		'impact' => 'Impact',
		'cj'     => 'CJ',
	);
	return $names[ $net ] ?? ucfirst( $net );
}

function dcn_net_empty_log() {
	return array(
		'time'    => time(),
		'found'   => 0,
		'new'     => 0,
		'updated' => 0,
		'removed' => 0,
		'stores'  => 0,
		'error'   => '',
	);
}

/** GET/POST JSON or XML with a clear error. */
function dcn_net_request( $url, $args ) {
	$args     = wp_parse_args(
		$args,
		array(
			'timeout' => 30,
			'headers' => array(),
		)
	);
	$response = isset( $args['body'] ) ? wp_remote_post( $url, $args ) : wp_remote_get( $url, $args );
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'dcn_net', 'Could not reach the network: ' . $response->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 401 === $code || 403 === $code ) {
		return new WP_Error( 'dcn_net', 'The network refused the login (' . $code . '). Check the ID and token.' );
	}
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'dcn_net', 'The network answered with error ' . $code . '.' );
	}
	return (string) wp_remote_retrieve_body( $response );
}

/* ---------- Network readers: each returns a list of offers in one shape ---------- */

/**
 * Offer shape: id, store, store_id (network advertiser id), store_url, store_link, type (code|deal|free_shipping),
 * title, code, description, terms, start, end (Y-m-d or ''), region, link.
 */
function dcn_net_offer( $fields ) {
	return wp_parse_args(
		$fields,
		array(
			'id'          => '',
			'store'       => '',
			'store_id'    => '',
			'store_url'   => '',
			'store_link'  => '',
			'type'        => 'deal',
			'title'       => '',
			'code'        => '',
			'description' => '',
			'terms'       => '',
			'start'       => '',
			'end'         => '',
			'region'      => '',
			'link'        => '',
		)
	);
}

function dcn_net_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	// Keep the calendar day the network gives (no time-zone shift).
	if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $m ) ) {
		return $m[1];
	}
	$ts = strtotime( $value );
	return $ts ? gmdate( 'Y-m-d', $ts ) : '';
}

function dcn_net_site_root( $url ) {
	$parts = wp_parse_url( (string) $url );
	return empty( $parts['host'] ) ? '' : ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'];
}

/** Awin Offers API: POST /publisher/{id}/promotions, joined programmes, active offers. */
function dcn_net_fetch_awin( $s ) {
	if ( ! $s['awin_publisher'] || ! $s['awin_token'] ) {
		return new WP_Error( 'dcn_net', 'Add your Awin Publisher ID and API token.' );
	}
	$offers = array();
	for ( $page = 1; $page <= 25; $page++ ) {
		$url  = dcn_net_base( 'awin' ) . '/publisher/' . rawurlencode( $s['awin_publisher'] ) . '/promotions?accessToken=' . rawurlencode( $s['awin_token'] );
		$body = dcn_net_request(
			$url,
			array(
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $s['awin_token'],
				),
				'body'    => wp_json_encode(
					array(
						'filters'    => array(
							'membership' => 'joined',
							'status'     => 'active',
							'type'       => 'all',
						),
						'pagination' => array(
							'page'     => $page,
							'pageSize' => 200,
						),
					)
				),
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body; // Never use half a list: offers missing from it would be taken off the site.
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'dcn_net', 'Awin sent an answer we could not read.' );
		}
		$rows = isset( $json['data'] ) ? $json['data'] : ( isset( $json['promotions'] ) ? $json['promotions'] : ( is_array( $json ) && isset( $json[0] ) ? $json : array() ) );
		foreach ( (array) $rows as $row ) {
			$adv = (array) ( $row['advertiser'] ?? array() );
			if ( isset( $adv['joined'] ) && ! $adv['joined'] ) {
				continue;
			}
			$code    = (string) ( $row['voucher']['code'] ?? '' );
			$regions = (array) ( $row['regions'] ?? array() );
			$region  = ! empty( $regions['all'] ) ? 'Worldwide' : implode( ', ', array_filter( wp_list_pluck( (array) ( $regions['list'] ?? array() ), 'countryCode' ) ) );
			$adv_id  = (string) ( $adv['id'] ?? '' );
			$offers[] = dcn_net_offer(
				array(
					'id'          => 'awin:' . ( $row['promotionId'] ?? md5( wp_json_encode( $row ) ) ),
					'store'       => (string) ( $adv['name'] ?? '' ),
					'store_id'    => $adv_id,
					'store_url'   => dcn_net_site_root( $row['url'] ?? '' ),
					'store_link'  => $adv_id ? 'https://www.awin1.com/cread.php?awinmid=' . rawurlencode( $adv_id ) . '&awinaffid=' . rawurlencode( $s['awin_publisher'] ) : '',
					'type'        => '' !== $code ? 'code' : 'deal',
					'title'       => (string) ( $row['title'] ?? '' ),
					'code'        => $code,
					'description' => (string) ( $row['description'] ?? '' ),
					'terms'       => (string) ( $row['terms'] ?? '' ),
					'start'       => dcn_net_date( $row['startDate'] ?? '' ),
					'end'         => dcn_net_date( $row['endDate'] ?? '' ),
					'region'      => $region,
					'link'        => (string) ( $row['urlTracking'] ?? '' ),
				)
			);
		}
		$total = (int) ( $json['pagination']['total'] ?? 0 );
		if ( count( (array) $rows ) < 200 || ( $total && $page * 200 >= $total ) ) {
			break;
		}
	}
	return $offers;
}

/** Impact: joined programmes (tracking links), promo codes and deals. */
function dcn_net_fetch_impact( $s ) {
	if ( ! $s['impact_sid'] || ! $s['impact_token'] ) {
		return new WP_Error( 'dcn_net', 'Add your Impact Account SID and Auth Token.' );
	}
	$base = dcn_net_base( 'impact' ) . '/Mediapartners/' . rawurlencode( $s['impact_sid'] );
	$args = array(
		'headers' => array(
			'Accept'        => 'application/json',
			'Authorization' => 'Basic ' . base64_encode( $s['impact_sid'] . ':' . $s['impact_token'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		),
	);
	$campaigns = dcn_net_impact_list( $base . '/Campaigns?PageSize=500', 'Campaigns', $args );
	if ( is_wp_error( $campaigns ) ) {
		return $campaigns;
	}
	$programs = array();
	foreach ( $campaigns as $c ) {
		if ( isset( $c['ContractStatus'] ) && 'active' !== strtolower( (string) $c['ContractStatus'] ) ) {
			continue;
		}
		$programs[ (string) ( $c['CampaignId'] ?? $c['Id'] ?? '' ) ] = array(
			'name' => (string) ( $c['AdvertiserName'] ?? $c['CampaignName'] ?? '' ),
			'url'  => (string) ( $c['CampaignUrl'] ?? $c['AdvertiserUrl'] ?? '' ),
			'link' => (string) ( $c['TrackingLink'] ?? '' ),
		);
	}
	$offers = array();
	$codes  = dcn_net_impact_list( $base . '/PromoCodes?PageSize=500&State=ACTIVE', 'PromoCodes', $args );
	if ( is_wp_error( $codes ) ) {
		return $codes;
	}
	foreach ( $codes as $row ) {
		$pid = (string) ( $row['CampaignId'] ?? '' );
		if ( ! isset( $programs[ $pid ] ) || ( isset( $row['State'] ) && 'ACTIVE' !== strtoupper( (string) $row['State'] ) ) ) {
			continue;
		}
		$title    = (string) ( $row['DealName'] ?? '' );
		$desc     = (string) ( $row['DealDescription'] ?? $row['Description'] ?? '' );
		$offers[] = dcn_net_offer(
			array(
				'id'          => 'impact:code:' . ( $row['Id'] ?? $row['Code'] ?? '' ),
				'store'       => $programs[ $pid ]['name'] ? $programs[ $pid ]['name'] : (string) ( $row['CampaignName'] ?? '' ),
				'store_id'    => $pid,
				'store_url'   => dcn_net_site_root( $programs[ $pid ]['url'] ),
				'store_link'  => $programs[ $pid ]['link'],
				'type'        => 'code',
				'title'       => $title ? $title : ( $desc ? $desc : 'Promo code ' . ( $row['Code'] ?? '' ) ),
				'code'        => (string) ( $row['Code'] ?? '' ),
				'description' => $desc,
				'start'       => dcn_net_date( $row['StartDate'] ?? '' ),
				'end'         => dcn_net_date( $row['EndDate'] ?? '' ),
				'region'      => '',
				'link'        => $programs[ $pid ]['link'],
			)
		);
	}
	$deals = dcn_net_impact_list( $base . '/Deals?PageSize=500&State=ACTIVE', 'Deals', $args );
	if ( is_wp_error( $deals ) ) {
		return $deals;
	}
	foreach ( $deals as $row ) {
		$pid = (string) ( $row['CampaignId'] ?? '' );
		if ( ! isset( $programs[ $pid ] ) || ( isset( $row['State'] ) && 'ACTIVE' !== strtoupper( (string) $row['State'] ) ) ) {
			continue;
		}
		$code = (string) ( $row['DefaultPromoCode'] ?? '' );
		if ( '' !== $code ) {
			continue; // Already listed as a promo code.
		}
		$title = (string) ( $row['Name'] ?? '' );
		if ( ! empty( $row['DiscountPercent'] ) && ! preg_match( '/\d\s?%/', $title ) ) {
			$title = (int) $row['DiscountPercent'] . '% Off - ' . $title;
		}
		$type     = 'FREE_SHIPPING' === strtoupper( (string) ( $row['Type'] ?? '' ) ) || preg_match( '/free (shipping|delivery)/i', $title ) ? 'free_shipping' : 'deal';
		$offers[] = dcn_net_offer(
			array(
				'id'          => 'impact:deal:' . ( $row['Id'] ?? md5( wp_json_encode( $row ) ) ),
				'store'       => $programs[ $pid ]['name'] ? $programs[ $pid ]['name'] : (string) ( $row['CampaignName'] ?? '' ),
				'store_id'    => $pid,
				'store_url'   => dcn_net_site_root( $programs[ $pid ]['url'] ),
				'store_link'  => $programs[ $pid ]['link'],
				'type'        => $type,
				'title'       => $title,
				'description' => (string) ( $row['Description'] ?? '' ),
				'start'       => dcn_net_date( $row['StartDate'] ?? '' ),
				'end'         => dcn_net_date( $row['EndDate'] ?? '' ),
				'link'        => $programs[ $pid ]['link'],
			)
		);
	}
	return $offers;
}

/** Follow Impact's @nextpageuri pages. */
function dcn_net_impact_list( $url, $key, $args ) {
	$all = array();
	for ( $i = 0; $i < 20 && $url; $i++ ) {
		$body = dcn_net_request( $url, $args );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'dcn_net', 'Impact sent an answer we could not read.' );
		}
		$all  = array_merge( $all, (array) ( $json[ $key ] ?? array() ) );
		$next = (string) ( $json['@nextpageuri'] ?? '' );
		$url  = $next ? dcn_net_base( 'impact' ) . $next : '';
	}
	return $all;
}

/** CJ Link Search (XML): coupons, sales and free shipping from joined advertisers. */
function dcn_net_fetch_cj( $s ) {
	if ( ! $s['cj_token'] || ! $s['cj_website'] ) {
		return new WP_Error( 'dcn_net', 'Add your CJ Website ID and Personal Access Token.' );
	}
	if ( ! function_exists( 'simplexml_load_string' ) ) {
		return new WP_Error( 'dcn_net', 'This server cannot read XML (SimpleXML is missing). Ask your host to enable it.' );
	}
	$offers = array();
	$seen   = array();
	foreach ( array( 'coupon', 'sale/discount', 'free shipping' ) as $promo ) {
		for ( $page = 1; $page <= 10; $page++ ) {
			$url  = add_query_arg(
				array(
					'website-id'       => rawurlencode( $s['cj_website'] ),
					'advertiser-ids'   => 'joined',
					'promotion-type'   => rawurlencode( $promo ),
					'records-per-page' => 100,
					'page-number'      => $page,
				),
				dcn_net_base( 'cj' ) . '/v2/link-search'
			);
			$body = dcn_net_request( $url, array( 'headers' => array( 'Authorization' => 'Bearer ' . $s['cj_token'] ) ) );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			$prev = libxml_use_internal_errors( true );
			$xml  = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
			libxml_use_internal_errors( $prev );
			if ( ! $xml ) {
				return new WP_Error( 'dcn_net', 'CJ sent an answer we could not read.' );
			}
			if ( isset( $xml->{'error-message'} ) ) {
				return new WP_Error( 'dcn_net', 'CJ: ' . (string) $xml->{'error-message'} );
			}
			if ( ! isset( $xml->links ) ) {
				break;
			}
			$count = 0;
			foreach ( $xml->links->link as $link ) {
				++$count;
				$get = function ( $name ) use ( $link ) {
					foreach ( array( $name, strtolower( $name ) ) as $n ) {
						if ( isset( $link->{$n} ) ) {
							return trim( (string) $link->{$n} );
						}
					}
					return '';
				};
				$id = $get( 'link-id' );
				if ( '' === $id || isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				$code        = $get( 'coupon-code' );
				$click       = $get( 'clickUrl' ) ? $get( 'clickUrl' ) : $get( 'clickURL' );
				$title       = $get( 'link-name' );
				$desc        = $get( 'description' );
				$type        = '' !== $code ? 'code' : ( 'free shipping' === $promo || preg_match( '/free (shipping|delivery)/i', $title ) ? 'free_shipping' : 'deal' );
				$countries   = $get( 'targeted-countries' );
				$offers[]    = dcn_net_offer(
					array(
						'id'          => 'cj:' . $id,
						'store'       => $get( 'advertiser-name' ),
						'store_id'    => $get( 'advertiser-id' ),
						'store_url'   => dcn_net_site_root( $get( 'destination' ) ),
						'store_link'  => $click,
						'type'        => $type,
						'title'       => $title,
						'code'        => $code,
						'description' => $desc !== $title ? $desc : '',
						'start'       => dcn_net_date( $get( 'promotion-start-date' ) ),
						'end'         => dcn_net_date( $get( 'promotion-end-date' ) ),
						'region'      => $countries ? str_replace( ',', ', ', $countries ) : '',
						'link'        => $click,
					)
				);
			}
			if ( $count < 100 ) {
				break;
			}
		}
	}
	return $offers;
}

/* ---------- Save the offers into the site ---------- */

/** Events from words in the offer ("Black Friday", "Cyber Monday", "Christmas"). */
function dcn_net_events( $text ) {
	$events = array();
	if ( preg_match( '/black\s*friday|\bbfcm\b/i', $text ) ) {
		$events[] = 'black-friday';
	}
	if ( preg_match( '/cyber\s*(monday|week)|\bbfcm\b/i', $text ) ) {
		$events[] = 'cyber-monday';
	}
	if ( preg_match( '/christmas|xmas|holiday gift/i', $text ) ) {
		$events[] = 'christmas';
	}
	return implode( ', ', $events );
}

/** The store for a network advertiser: by saved network ID, then by name; created if new. */
function dcn_net_store( $net, $offer, &$created ) {
	$key   = '_dcn_net_' . $net;
	$found = $offer['store_id'] ? get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => (string) $offer['store_id'], // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	) : array();
	$id    = $found ? (int) $found[0] : dcn_find_post_by_title( 'dcn_store', sanitize_text_field( $offer['store'] ) );
	if ( ! $id ) {
		if ( '' === trim( $offer['store'] ) ) {
			return 0;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => 'dcn_store',
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $offer['store'] ),
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		++$created;
		update_post_meta( $id, '_dcn_needs_logo', '1' );
	}
	if ( $offer['store_id'] ) {
		update_post_meta( $id, $key, (string) $offer['store_id'] );
	}
	if ( $offer['store_url'] && ! get_post_meta( $id, '_dcn_website', true ) ) {
		update_post_meta( $id, '_dcn_website', esc_url_raw( $offer['store_url'] ) );
	}
	if ( $offer['store_link'] && ! get_post_meta( $id, '_dcn_affiliate_url', true ) ) {
		update_post_meta( $id, '_dcn_affiliate_url', esc_url_raw( $offer['store_link'] ) );
	}
	return (int) $id;
}

/** Create / update offers, then take off the ones this network no longer lists. */
function dcn_net_apply( $net, $offers, $s ) {
	$log   = dcn_net_empty_log();
	$today = dcn_today();
	$seen  = array();
	$stores_cache = array();
	foreach ( $offers as $offer ) {
		if ( '' === $offer['id'] || '' === trim( $offer['title'] ) ) {
			continue;
		}
		if ( $offer['end'] && $offer['end'] < $today ) {
			continue; // Already ended.
		}
		++$log['found'];
		$ckey = $offer['store_id'] ? $offer['store_id'] : strtolower( $offer['store'] );
		if ( ! isset( $stores_cache[ $ckey ] ) ) {
			$stores_cache[ $ckey ] = dcn_net_store( $net, $offer, $log['stores'] );
		}
		$store_id = $stores_cache[ $ckey ];
		if ( ! $store_id ) {
			continue;
		}
		$seen[ $offer['id'] ] = true;
		$existing = get_posts(
			array(
				'post_type'      => 'dcn_coupon',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_dcn_ext_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $offer['id'], // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$title = wp_strip_all_tags( html_entity_decode( $offer['title'], ENT_QUOTES, 'UTF-8' ) );
		$post  = array(
			'post_type'    => 'dcn_coupon',
			'post_title'   => mb_substr( $title, 0, 160 ),
			'post_content' => wp_kses_post( wp_trim_words( wp_strip_all_tags( $offer['description'] ), 60 ) ),
		);
		if ( $existing ) {
			$post['ID'] = (int) $existing[0];
			// A future start date or an earlier removal: bring it back.
			if ( in_array( get_post_status( $post['ID'] ), array( 'draft' ), true ) && get_post_meta( $post['ID'], '_dcn_net_removed', true ) ) {
				$post['post_status'] = 'publish';
				delete_post_meta( $post['ID'], '_dcn_net_removed' );
			}
			$id = wp_update_post( $post );
			++$log['updated'];
		} else {
			$post['post_status'] = 'pending' === $s['publish'] ? 'pending' : 'publish';
			$id                  = wp_insert_post( $post );
			++$log['new'];
		}
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, '_dcn_ext_id', $offer['id'] );
		update_post_meta( $id, '_dcn_net', $net );
		update_post_meta( $id, '_dcn_store_id', $store_id );
		$type = $offer['type'];
		if ( 'deal' === $type && preg_match( '/free (standard |express )?(shipping|delivery)/i', $title ) ) {
			$type = 'free_shipping';
		}
		update_post_meta( $id, '_dcn_type', dcn_normalise_type( $type, $offer['code'] ) );
		update_post_meta( $id, '_dcn_code', sanitize_text_field( $offer['code'] ) );
		update_post_meta( $id, '_dcn_expiry', $offer['end'] );
		update_post_meta( $id, '_dcn_region', sanitize_text_field( $offer['region'] ) );
		update_post_meta( $id, '_dcn_terms', sanitize_textarea_field( wp_strip_all_tags( $offer['terms'] ) ) );
		update_post_meta( $id, '_dcn_verified', $today );
		update_post_meta( $id, '_dcn_verify_src', 'network' ); // 2.14.0: shown as "Updated <date>"
		update_post_meta( $id, '_dcn_source', dcn_net_label( $net ) . ' API' );
		if ( $offer['link'] ) {
			update_post_meta( $id, '_dcn_affiliate_url', esc_url_raw( $offer['link'] ) );
		}
		$events = dcn_net_events( $offer['title'] . ' ' . $offer['description'] );
		if ( $events && ! get_post_meta( $id, '_dcn_event', true ) ) {
			update_post_meta( $id, '_dcn_event', $events );
		}
	}

	// Offers from this network that it no longer lists: take them off the site (kept as drafts).
	if ( $s['remove'] && ! is_wp_error( $offers ) ) {
		$old = get_posts(
			array(
				'post_type'      => 'dcn_coupon',
				'post_status'    => array( 'publish', 'pending' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_dcn_net', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $net, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $old as $old_id ) {
			if ( empty( $seen[ get_post_meta( $old_id, '_dcn_ext_id', true ) ] ) ) {
				wp_update_post(
					array(
						'ID'          => $old_id,
						'post_status' => 'draft',
					)
				);
				update_post_meta( $old_id, '_dcn_net_removed', '1' );
				++$log['removed'];
			}
		}
	}
	return $log;
}

/* ---------- Logos for new stores: a few at a time, in the background ---------- */

function dcn_net_queue_logos() {
	if ( ! wp_next_scheduled( 'dcn_net_logos' ) ) {
		wp_schedule_single_event( time() + 60, 'dcn_net_logos' );
	}
}

add_action( 'dcn_net_logos', 'dcn_net_fetch_logos' );
function dcn_net_fetch_logos() {
	$ids = get_posts(
		array(
			'post_type'      => 'dcn_store',
			'post_status'    => 'publish',
			'posts_per_page' => (int) apply_filters( 'dcn_logos_per_run', 8 ),
			'fields'         => 'ids',
			'meta_key'       => '_dcn_needs_logo', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	foreach ( $ids as $id ) {
		delete_post_meta( $id, '_dcn_needs_logo' );
		if ( ! has_post_thumbnail( $id ) && get_post_meta( $id, '_dcn_website', true ) ) {
			dcn_fetch_store_logo( $id );
		}
	}
	if ( count( $ids ) >= (int) apply_filters( 'dcn_logos_per_run', 8 ) ) {
		wp_schedule_single_event( time() + 120, 'dcn_net_logos' );
	}
}

/* ---------- Admin: show where an offer comes from ---------- */

add_filter( 'display_post_states', 'dcn_net_post_state', 10, 2 );
function dcn_net_post_state( $states, $post ) {
	if ( 'dcn_coupon' === $post->post_type ) {
		$net = get_post_meta( $post->ID, '_dcn_net', true );
		if ( $net ) {
			$states['dcn_net'] = dcn_net_label( $net ) . ( get_post_meta( $post->ID, '_dcn_net_removed', true ) ? ' - ended' : '' );
		}
	}
	return $states;
}
