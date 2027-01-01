<?php
defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', 'spamblock_check_request', 0 );

function spamblock_check_request() {
	$options = spamblock_options();
	if ( empty( $options['enabled'] ) ) {
		return;
	}

	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) {
		return;
	}

	$ip = spamblock_get_client_ip();
	if ( ! $ip || ! spamblock_is_public_ip( $ip ) || spamblock_is_allowlisted( $ip, $options ) ) {
		return;
	}

	if ( spamblock_is_verified_search_bot( $ip ) ) {
		return;
	}

	$bot_keyword = spamblock_match_bot_keyword( $options );
	if ( $bot_keyword ) {
		spamblock_record_event( 'user_agent:' . $bot_keyword, $ip, $options );
		if ( 'block' === $options['bot_mode'] ) {
			spamblock_deny_request( 403, $options['message'] );
		}
		// In monitoring mode, continue through country and rate-limit checks.
	}

	$country = spamblock_get_country_code( $ip );
	$allowed = preg_split( '/[\s,;]+/', strtoupper( $options['allowed_countries'] ), -1, PREG_SPLIT_NO_EMPTY );
	$allowed = array_map( 'strtoupper', (array) apply_filters( 'spamblock_allowed_countries', $allowed ) );

	if ( '' !== $country && ! in_array( $country, $allowed, true ) ) {
		spamblock_handle_event( 'country:' . $country, $ip, 403, $options );
		return;
	}

	spamblock_rate_limit( $ip, $options );
}

function spamblock_match_bot_keyword( $options ) {
	if ( empty( $options['bot_filter'] ) ) {
		return '';
	}

	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
	if ( '' === $user_agent ) {
		return 'empty_user_agent';
	}

	$keywords = preg_split( '/\R+/', strtolower( $options['bot_keywords'] ), -1, PREG_SPLIT_NO_EMPTY );
	foreach ( $keywords as $keyword ) {
		$keyword = trim( $keyword );
		if ( $keyword && false !== strpos( $user_agent, $keyword ) ) {
			return substr( sanitize_key( $keyword ), 0, 40 );
		}
	}
	return '';
}

function spamblock_is_allowlisted( $ip, $options ) {
	$ips = preg_split( '/[\s,;]+/', $options['whitelist_ips'], -1, PREG_SPLIT_NO_EMPTY );
	if ( in_array( $ip, $ips, true ) ) {
		return true;
	}

	$path  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
	$path  = (string) wp_parse_url( $path, PHP_URL_PATH );
	$paths = preg_split( '/\R+/', $options['whitelist_paths'], -1, PREG_SPLIT_NO_EMPTY );
	foreach ( $paths as $prefix ) {
		$prefix = trim( $prefix );
		if ( $prefix && 0 === strpos( $path, $prefix ) ) {
			return true;
		}
	}
	return false;
}

function spamblock_is_public_ip( $ip ) {
	return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

function spamblock_get_country_code( $ip ) {
	$cloudflare = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) && spamblock_request_is_from_cloudflare() ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) ) : '';
	if ( preg_match( '/^[A-Z]{2}$/', $cloudflare ) && ! in_array( $cloudflare, array( 'XX', 'T1' ), true ) ) {
		return $cloudflare;
	}

	$cache_key = 'spamblock_country_' . md5( $ip );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return 'unknown' === $cached ? '' : $cached;
	}

	$response = wp_safe_remote_get(
		'https://ipwho.is/' . rawurlencode( $ip ) . '?fields=success,country_code',
		array( 'timeout' => 3, 'redirection' => 0 )
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		set_transient( $cache_key, 'unknown', 10 * MINUTE_IN_SECONDS );
		return '';
	}

	$data    = json_decode( wp_remote_retrieve_body( $response ), true );
	$country = ! empty( $data['success'] ) && ! empty( $data['country_code'] ) ? strtoupper( sanitize_text_field( $data['country_code'] ) ) : '';
	if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
		set_transient( $cache_key, 'unknown', 10 * MINUTE_IN_SECONDS );
		return '';
	}

	set_transient( $cache_key, $country, WEEK_IN_SECONDS );
	return $country;
}

function spamblock_rate_limit( $ip, $options ) {
	$limit = min( 10000, max( 0, absint( $options['rate_limit'] ) ) );
	if ( 0 === $limit ) {
		return;
	}

	$key   = 'spamblock_rate_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
	$count = (int) get_transient( $key ) + 1;
	set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );
	if ( $count > $limit ) {
		spamblock_handle_event( 'rate_limit', $ip, 429, $options );
	}
}

function spamblock_handle_event( $reason, $ip, $status, $options ) {
	spamblock_record_event( $reason, $ip, $options );
	if ( 'monitor' !== $options['mode'] ) {
		spamblock_deny_request( $status, $options['message'] );
	}
}

function spamblock_record_event( $reason, $ip, $options ) {
	$stats            = get_option( 'spamblock_stats', array() );
	$stats['total']   = isset( $stats['total'] ) ? (int) $stats['total'] + 1 : 1;
	$stats['reasons'] = isset( $stats['reasons'] ) && is_array( $stats['reasons'] ) ? $stats['reasons'] : array();
	$stats['reasons'][ $reason ] = isset( $stats['reasons'][ $reason ] ) ? (int) $stats['reasons'][ $reason ] + 1 : 1;
	$stats['updated'] = time();
	update_option( 'spamblock_stats', $stats, false );

	if ( empty( $options['logging'] ) ) {
		return;
	}

	$logs   = get_option( 'spamblock_log', array() );
	$logs[] = array(
		'time'   => time(),
		'reason' => sanitize_text_field( $reason ),
		'ip'     => $ip,
		'path'   => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( substr( wp_unslash( $_SERVER['REQUEST_URI'] ), 0, 160 ) ) : '',
	);
	update_option( 'spamblock_log', array_slice( $logs, -100 ), false );
}

function spamblock_deny_request( $status = 403, $message = '' ) {
	$status  = 429 === (int) $status ? 429 : 403;
	$message = $message ? $message : spamblock_defaults()['message'];
	if ( 429 === $status ) {
		header( 'Retry-After: 300' );
	}

	wp_die(
		esc_html( $message ),
		esc_html__( 'Доступ ограничен', 'wp-geo-bot-blocker' ),
		array( 'response' => $status )
	);
}
