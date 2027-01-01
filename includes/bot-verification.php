<?php
defined( 'ABSPATH' ) || exit;

function spamblock_is_verified_search_bot( $ip ) {
	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';

	if ( false !== strpos( $user_agent, 'google' ) ) {
		return spamblock_verify_bot_dns( $ip, array( 'googlebot.com', 'google.com' ), 'google' );
	}

	if ( false !== strpos( $user_agent, 'yandex' ) ) {
		return spamblock_verify_bot_dns( $ip, array( 'yandex.ru', 'yandex.net', 'yandex.com' ), 'yandex' );
	}

	return false;
}

function spamblock_verify_bot_dns( $ip, $allowed_domains, $provider ) {
	$cache_key = 'spamblock_bot_' . md5( $provider . '|' . $ip );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return '1' === $cached;
	}

	$hostname = strtolower( rtrim( (string) gethostbyaddr( $ip ), '.' ) );
	$valid    = false;
	if ( $hostname && $hostname !== $ip && spamblock_hostname_has_suffix( $hostname, $allowed_domains ) ) {
		$valid = in_array( $ip, spamblock_resolve_hostname( $hostname ), true );
	}

	set_transient( $cache_key, $valid ? '1' : '0', $valid ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
	return $valid;
}

function spamblock_hostname_has_suffix( $hostname, $domains ) {
	foreach ( $domains as $domain ) {
		if ( $hostname === $domain || substr( $hostname, -strlen( '.' . $domain ) ) === '.' . $domain ) {
			return true;
		}
	}
	return false;
}

function spamblock_resolve_hostname( $hostname ) {
	$addresses = array();
	if ( function_exists( 'dns_get_record' ) ) {
		$records = @dns_get_record( $hostname, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$addresses[] = $record['ip'];
				}
				if ( ! empty( $record['ipv6'] ) ) {
					$addresses[] = $record['ipv6'];
				}
			}
		}
	}

	if ( empty( $addresses ) ) {
		$fallback = gethostbynamel( $hostname );
		if ( is_array( $fallback ) ) {
			$addresses = $fallback;
		}
	}

	return array_values( array_unique( $addresses ) );
}
