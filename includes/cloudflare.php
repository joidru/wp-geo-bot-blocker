<?php
defined( 'ABSPATH' ) || exit;

function spamblock_get_client_ip() {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && spamblock_request_is_from_cloudflare( $remote ) ) {
		$cloudflare_ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		if ( filter_var( $cloudflare_ip, FILTER_VALIDATE_IP ) ) {
			$remote = $cloudflare_ip;
		}
	}

	$ip = (string) apply_filters( 'spamblock_client_ip', $remote );
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

function spamblock_get_cloudflare_ranges() {
	$cached = get_site_transient( 'spamblock_cloudflare_ranges' );
	if ( false !== $cached ) {
		return $cached;
	}

	$fallback = spamblock_cloudflare_fallback_ranges();
	$ranges   = array();
	$urls     = array( 'https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6' );

	foreach ( $urls as $url ) {
		$response = wp_safe_remote_get( $url, array( 'timeout' => 3, 'redirection' => 0 ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_site_transient( 'spamblock_cloudflare_ranges', $fallback, DAY_IN_SECONDS );
			return $fallback;
		}

		$lines = preg_split( '/\R+/', trim( wp_remote_retrieve_body( $response ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $lines as $cidr ) {
			$cidr = trim( $cidr );
			if ( spamblock_is_valid_cidr( $cidr ) ) {
				$ranges[] = $cidr;
			}
		}
	}

	if ( empty( $ranges ) ) {
		set_site_transient( 'spamblock_cloudflare_ranges', $fallback, DAY_IN_SECONDS );
		return $fallback;
	}

	$ranges = array_values( array_unique( $ranges ) );
	set_site_transient( 'spamblock_cloudflare_ranges', $ranges, WEEK_IN_SECONDS );
	return $ranges;
}

function spamblock_cloudflare_fallback_ranges() {
	return array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32',
		'2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);
}

function spamblock_is_valid_cidr( $cidr ) {
	$parts = explode( '/', $cidr, 2 );
	if ( 2 !== count( $parts ) || false === filter_var( $parts[0], FILTER_VALIDATE_IP ) || ! ctype_digit( $parts[1] ) ) {
		return false;
	}

	$maximum = false !== filter_var( $parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? 128 : 32;
	return (int) $parts[1] >= 0 && (int) $parts[1] <= $maximum;
}

function spamblock_ip_in_cidr( $ip, $cidr ) {
	if ( ! spamblock_is_valid_cidr( $cidr ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	list( $network, $prefix ) = explode( '/', $cidr, 2 );
	$ip_binary                = inet_pton( $ip );
	$network_binary           = inet_pton( $network );
	$prefix                   = (int) $prefix;

	if ( false === $ip_binary || false === $network_binary || strlen( $ip_binary ) !== strlen( $network_binary ) ) {
		return false;
	}

	$full_bytes = intdiv( $prefix, 8 );
	$remainder  = $prefix % 8;

	if ( $full_bytes && substr( $ip_binary, 0, $full_bytes ) !== substr( $network_binary, 0, $full_bytes ) ) {
		return false;
	}

	if ( 0 === $remainder ) {
		return true;
	}

	$mask = ( 0xff << ( 8 - $remainder ) ) & 0xff;
	return ( ord( $ip_binary[ $full_bytes ] ) & $mask ) === ( ord( $network_binary[ $full_bytes ] ) & $mask );
}

function spamblock_request_is_from_cloudflare( $remote_ip = '' ) {
	if ( '' === $remote_ip ) {
		$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	if ( ! filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	foreach ( spamblock_get_cloudflare_ranges() as $cidr ) {
		if ( spamblock_ip_in_cidr( $remote_ip, $cidr ) ) {
			return true;
		}
	}

	return false;
}
