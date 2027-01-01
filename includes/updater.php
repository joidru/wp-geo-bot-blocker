<?php
defined( 'ABSPATH' ) || exit;

add_filter( 'pre_set_site_transient_update_plugins', 'spamblock_check_github_update' );
add_filter( 'plugins_api', 'spamblock_github_plugin_info', 20, 3 );
add_filter( 'upgrader_pre_download', 'spamblock_verify_update_package', 10, 4 );
add_action( 'upgrader_process_complete', 'spamblock_clear_update_cache', 10, 2 );

function spamblock_get_github_release() {
	$cached = get_site_transient( 'wpgbb_github_release' );
	if ( false !== $cached ) {
		return 'unavailable' === $cached ? false : $cached;
	}

	$response = wp_safe_remote_get(
		'https://api.github.com/repos/' . SPAMBLOCK_GITHUB_REPOSITORY . '/releases/latest',
		array(
			'timeout' => 5,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress-SpamBlock/' . SPAMBLOCK_VERSION,
			),
		)
	);

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		set_site_transient( 'wpgbb_github_release', 'unavailable', HOUR_IN_SECONDS );
		return false;
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $data['tag_name'] ) || empty( $data['html_url'] ) ) {
		set_site_transient( 'wpgbb_github_release', 'unavailable', HOUR_IN_SECONDS );
		return false;
	}

	$package = '';
	$digest  = '';
	foreach ( isset( $data['assets'] ) && is_array( $data['assets'] ) ? $data['assets'] : array() as $asset ) {
		if ( isset( $asset['name'], $asset['browser_download_url'] ) && 'wp-geo-bot-blocker.zip' === $asset['name'] ) {
			$package = esc_url_raw( $asset['browser_download_url'] );
			if ( ! empty( $asset['digest'] ) && preg_match( '/^sha256:([a-f0-9]{64})$/i', $asset['digest'], $matches ) ) {
				$digest = strtolower( $matches[1] );
			}
			break;
		}
	}

	$release = array(
		'version'     => ltrim( sanitize_text_field( $data['tag_name'] ), 'vV' ),
		'package'     => $package,
		'digest'      => $digest,
		'url'         => esc_url_raw( $data['html_url'] ),
		'name'        => ! empty( $data['name'] ) ? sanitize_text_field( $data['name'] ) : 'WP Geo Bot Blocker ' . $data['tag_name'],
		'description' => ! empty( $data['body'] ) ? wp_kses_post( $data['body'] ) : '',
		'published'   => ! empty( $data['published_at'] ) ? sanitize_text_field( $data['published_at'] ) : '',
	);

	set_site_transient( 'wpgbb_github_release', $release, 6 * HOUR_IN_SECONDS );
	return $release;
}

function spamblock_verify_update_package( $reply, $package, $upgrader, $hook_extra = array() ) {
	if ( false !== $reply || ! is_string( $package ) ) {
		return $reply;
	}

	$expected_prefix = 'https://github.com/' . SPAMBLOCK_GITHUB_REPOSITORY . '/releases/download/';
	if ( 0 !== strpos( $package, $expected_prefix ) ) {
		return $reply;
	}

	$release = spamblock_get_github_release();
	if ( ! $release || empty( $release['package'] ) || ! hash_equals( $release['package'], $package ) ) {
		return new WP_Error( 'spamblock_update_source_mismatch', 'Адрес обновления WP Geo Bot Blocker не совпадает с опубликованным релизом.' );
	}

	if ( empty( $release['digest'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $release['digest'] ) ) {
		return new WP_Error( 'spamblock_update_digest_missing', 'GitHub не предоставил контрольную сумму обновления WP Geo Bot Blocker.' );
	}

	if ( ! function_exists( 'download_url' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	$temp_file = download_url( $package, 300 );
	if ( is_wp_error( $temp_file ) ) {
		return $temp_file;
	}

	$actual_digest = hash_file( 'sha256', $temp_file );
	if ( ! is_string( $actual_digest ) || ! hash_equals( $release['digest'], strtolower( $actual_digest ) ) ) {
		wp_delete_file( $temp_file );
		return new WP_Error( 'spamblock_update_digest_mismatch', 'Контрольная сумма обновления WP Geo Bot Blocker не совпала. Установка остановлена.' );
	}

	return $temp_file;
}

function spamblock_check_github_update( $transient ) {
	if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
		return $transient;
	}

	$release     = spamblock_get_github_release();
	$plugin_file = plugin_basename( SPAMBLOCK_FILE );
	if ( ! $release || empty( $release['package'] ) || ! version_compare( SPAMBLOCK_VERSION, $release['version'], '<' ) ) {
		return $transient;
	}

	$update              = new stdClass();
	$update->id          = 'github.com/' . SPAMBLOCK_GITHUB_REPOSITORY;
	$update->slug        = 'wp-geo-bot-blocker';
	$update->plugin      = $plugin_file;
	$update->new_version = $release['version'];
	$update->url         = $release['url'];
	$update->package     = $release['package'];
	$update->icons       = array();
	$update->banners     = array();

	$transient->response[ $plugin_file ] = $update;
	return $transient;
}

function spamblock_github_plugin_info( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'wp-geo-bot-blocker' !== $args->slug ) {
		return $result;
	}

	$release = spamblock_get_github_release();
	if ( ! $release ) {
		return $result;
	}

	$info                = new stdClass();
	$info->name          = 'WP Geo Bot Blocker';
	$info->slug          = 'wp-geo-bot-blocker';
	$info->version       = $release['version'];
	$info->author        = '<a href="https://t.me/joidru">JOID</a>';
	$info->homepage      = $release['url'];
	$info->download_link = $release['package'];
	$info->last_updated  = $release['published'];
	$info->sections      = array(
		'description' => 'Фильтрация трафика по странам, User-Agent и частоте запросов с исключениями для подтверждённых поисковых роботов.',
		'changelog'   => $release['description'] ? $release['description'] : 'Описание изменений доступно на странице релиза GitHub.',
	);

	return $info;
}

function spamblock_clear_update_cache( $upgrader, $options ) {
	if ( isset( $options['action'], $options['type'] ) && 'update' === $options['action'] && 'plugin' === $options['type'] ) {
		delete_site_transient( 'wpgbb_github_release' );
	}
}
