<?php
/**
 * Plugin Name: WP Geo Bot Blocker
 * Plugin URI:  https://github.com/joidru/wp-geo-bot-blocker
 * Description: Фильтрация трафика по странам, User-Agent и частоте запросов с защитой поисковых роботов.
 * Version:     1.5.0
 * Author:      JOID
 * Author URI:  https://t.me/joidru
 * License:     GPL v3
 * Text Domain: wp-geo-bot-blocker
 * Update URI:  https://github.com/joidru/wp-geo-bot-blocker
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'SPAMBLOCK_VERSION' ) || function_exists( 'spamblock_check_request' ) ||
	in_array( 'spamblock/spamblock.php', (array) get_option( 'active_plugins', array() ), true ) ||
	( is_multisite() && isset( get_site_option( 'active_sitewide_plugins', array() )['spamblock/spamblock.php'] ) ) ) {
	add_action( 'admin_notices', static function () {
		echo '<div class="notice notice-error"><p>WP Geo Bot Blocker приостановлен. Отключите старую версию SpamBlock.</p></div>';
	} );
	return;
}

define( 'SPAMBLOCK_VERSION', '1.5.0' );
define( 'SPAMBLOCK_FILE', __FILE__ );
define( 'SPAMBLOCK_PATH', plugin_dir_path( __FILE__ ) );
define( 'SPAMBLOCK_URL', plugin_dir_url( __FILE__ ) );
define( 'SPAMBLOCK_GITHUB_REPOSITORY', 'joidru/wp-geo-bot-blocker' );

require_once SPAMBLOCK_PATH . 'includes/options.php';
require_once SPAMBLOCK_PATH . 'includes/updater.php';
require_once SPAMBLOCK_PATH . 'includes/cloudflare.php';
require_once SPAMBLOCK_PATH . 'includes/bot-verification.php';
require_once SPAMBLOCK_PATH . 'includes/traffic-guard.php';
if ( is_admin() ) {
	require_once SPAMBLOCK_PATH . 'admin/settings.php';
}
