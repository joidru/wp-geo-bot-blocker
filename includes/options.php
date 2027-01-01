<?php
defined( 'ABSPATH' ) || exit;

function spamblock_defaults() {
	return array(
		'enabled'           => '1',
		'mode'              => 'block',
		'allowed_countries' => 'RU',
		'message'           => 'Доступ ограничен. Попробуйте зайти позже.',
		'whitelist_ips'     => '',
		'whitelist_paths'   => "/wp-json/\n/robots.txt",
		'rate_limit'        => 120,
		'logging'           => '1',
		'bot_filter'        => '',
		'bot_mode'          => 'monitor',
		'bot_keywords'      => "crawler\nscraper\nspambot\npython-requests\ncurl/\nwget/\nbot\nspider\nhttpclient\nnmap\nmasscan\nsqlmap",
		'log_display'       => 20,
	);
}

function spamblock_options() {
	return wp_parse_args( get_option( 'spamblock_options', array() ), spamblock_defaults() );
}
