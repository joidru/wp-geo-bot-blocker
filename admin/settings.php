<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'spamblock_admin_menu' );
add_action( 'admin_init', 'spamblock_register_settings' );
add_action( 'admin_enqueue_scripts', 'spamblock_admin_assets' );

function spamblock_register_settings() {
	register_setting( 'spamblock', 'spamblock_options', array( 'sanitize_callback' => 'spamblock_sanitize_options' ) );
}

function spamblock_sanitize_options( $input ) {
	$defaults    = spamblock_defaults();
	$input       = is_array( $input ) ? $input : array();
	$output      = $defaults;
	$log_display = absint( isset( $input['log_display'] ) ? $input['log_display'] : 20 );

	$output['enabled']           = empty( $input['enabled'] ) ? '' : '1';
	$output['logging']           = empty( $input['logging'] ) ? '' : '1';
	$output['bot_filter']        = empty( $input['bot_filter'] ) ? '' : '1';
	$output['mode']              = isset( $input['mode'] ) && 'monitor' === $input['mode'] ? 'monitor' : 'block';
	$output['bot_mode']          = isset( $input['bot_mode'] ) && 'block' === $input['bot_mode'] ? 'block' : 'monitor';
	$output['allowed_countries'] = preg_replace( '/[^A-Za-z,;\s]/', '', isset( $input['allowed_countries'] ) ? $input['allowed_countries'] : 'RU' );
	$output['message']           = sanitize_text_field( isset( $input['message'] ) ? $input['message'] : $defaults['message'] );
	$output['whitelist_ips']     = sanitize_textarea_field( isset( $input['whitelist_ips'] ) ? $input['whitelist_ips'] : '' );
	$output['whitelist_paths']   = sanitize_textarea_field( isset( $input['whitelist_paths'] ) ? $input['whitelist_paths'] : '' );
	$output['rate_limit']        = min( 10000, max( 0, absint( isset( $input['rate_limit'] ) ? $input['rate_limit'] : 120 ) ) );
	$output['bot_keywords']      = sanitize_textarea_field( isset( $input['bot_keywords'] ) ? $input['bot_keywords'] : $defaults['bot_keywords'] );
	$output['log_display']       = in_array( $log_display, array( 10, 20, 50 ), true ) ? $log_display : 20;

	return $output;
}

function spamblock_admin_menu() {
	add_options_page( 'WP Geo Bot Blocker', 'WP Geo Bot Blocker', 'manage_options', 'spamblock', 'spamblock_settings_page' );
}

function spamblock_admin_assets( $hook_suffix ) {
	if ( 'settings_page_spamblock' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style( 'wp-geo-bot-blocker-admin', SPAMBLOCK_URL . 'assets/css/admin.css', array(), SPAMBLOCK_VERSION );
}

function spamblock_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$options    = spamblock_options();
	$stats      = get_option( 'spamblock_stats', array() );
	$all_logs   = array_reverse( get_option( 'spamblock_log', array() ) );
	$logs       = array_slice( $all_logs, 0, absint( $options['log_display'] ) );
	$current_ip = spamblock_get_client_ip();
	?>
	<div class="wrap spamblock-wrap">
		<div class="spamblock-hero">
			<div><h1>WP Geo Bot Blocker</h1><p>Защита по странам, частоте запросов и User-Agent.</p></div>
			<div class="spamblock-ip"><strong>Ваш IP</strong><br><code><?php echo esc_html( $current_ip ? $current_ip : 'не определён' ); ?></code></div>
		</div>
		<form method="post" action="options.php">
			<?php settings_fields( 'spamblock' ); ?>
			<div class="spamblock-grid">
				<section class="spamblock-card">
					<h2>Основная защита</h2>
					<div class="spamblock-field"><label class="spamblock-switch"><input type="checkbox" name="spamblock_options[enabled]" value="1" <?php checked( $options['enabled'], '1' ); ?>> Плагин включён</label></div>
					<div class="spamblock-field"><label for="spamblock-mode">Режим геоблокировки</label><select id="spamblock-mode" name="spamblock_options[mode]"><option value="monitor" <?php selected( $options['mode'], 'monitor' ); ?>>Наблюдение — только журнал</option><option value="block" <?php selected( $options['mode'], 'block' ); ?>>Блокировка</option></select></div>
					<div class="spamblock-field"><label for="spamblock-countries">Разрешённые страны</label><input type="text" id="spamblock-countries" name="spamblock_options[allowed_countries]" value="<?php echo esc_attr( $options['allowed_countries'] ); ?>"><p class="spamblock-help">Коды через запятую: RU, BY, KZ.</p></div>
					<div class="spamblock-field"><label for="spamblock-message">Сообщение при блокировке</label><input type="text" id="spamblock-message" name="spamblock_options[message]" value="<?php echo esc_attr( $options['message'] ); ?>"></div>
					<div class="spamblock-field"><label for="spamblock-rate">Запросов с IP в минуту</label><input id="spamblock-rate" type="number" min="0" max="10000" name="spamblock_options[rate_limit]" value="<?php echo esc_attr( $options['rate_limit'] ); ?>"><p class="spamblock-help">0 отключает ограничение.</p></div>
				</section>

				<section class="spamblock-card">
					<h2>Фильтр User-Agent</h2>
					<div class="spamblock-field"><label class="spamblock-switch"><input type="checkbox" name="spamblock_options[bot_filter]" value="1" <?php checked( $options['bot_filter'], '1' ); ?>> Проверять ключевые слова</label><p class="spamblock-help">Подтверждённые роботы Google и Яндекса всегда пропускаются.</p></div>
					<div class="spamblock-field"><label for="spamblock-bot-mode">Действие при совпадении</label><select id="spamblock-bot-mode" name="spamblock_options[bot_mode]"><option value="monitor" <?php selected( $options['bot_mode'], 'monitor' ); ?>>Записать в журнал</option><option value="block" <?php selected( $options['bot_mode'], 'block' ); ?>>Заблокировать</option></select></div>
					<div class="spamblock-field"><label for="spamblock-keywords">Ключевые слова</label><textarea id="spamblock-keywords" class="code" rows="10" name="spamblock_options[bot_keywords]"><?php echo esc_textarea( $options['bot_keywords'] ); ?></textarea><p class="spamblock-help">По одному слову или фрагменту на строку, без учёта регистра.</p></div>
				</section>

				<section class="spamblock-card">
					<h2>Белые списки</h2>
					<div class="spamblock-field"><label for="spamblock-ips">IP-адреса</label><textarea id="spamblock-ips" class="code" rows="5" name="spamblock_options[whitelist_ips]"><?php echo esc_textarea( $options['whitelist_ips'] ); ?></textarea><p class="spamblock-help">По одному IPv4 или IPv6 на строку.</p></div>
					<div class="spamblock-field"><label for="spamblock-paths">Пути URL</label><textarea id="spamblock-paths" class="code" rows="5" name="spamblock_options[whitelist_paths]"><?php echo esc_textarea( $options['whitelist_paths'] ); ?></textarea><p class="spamblock-help">Префиксы путей по одному на строку.</p></div>
				</section>

				<section class="spamblock-card">
					<h2>Журнал</h2>
					<div class="spamblock-field"><label class="spamblock-switch"><input type="checkbox" name="spamblock_options[logging]" value="1" <?php checked( $options['logging'], '1' ); ?>> Сохранять события</label><p class="spamblock-help">В базе остаются последние 100 событий с полными IP.</p></div>
					<div class="spamblock-field"><label for="spamblock-log-display">Показывать строк</label><select id="spamblock-log-display" name="spamblock_options[log_display]"><?php foreach ( array( 10, 20, 50 ) as $amount ) : ?><option value="<?php echo esc_attr( $amount ); ?>" <?php selected( (int) $options['log_display'], $amount ); ?>><?php echo esc_html( $amount ); ?></option><?php endforeach; ?></select></div>
					<p class="spamblock-help">IP может считаться персональными данными.</p>
				</section>
			</div>
			<div class="spamblock-actions"><?php submit_button( 'Сохранить настройки', 'primary', 'submit', false ); ?></div>
		</form>

		<section class="spamblock-card spamblock-events">
			<h2>События защиты</h2>
			<div class="spamblock-stats"><span class="spamblock-stat"><strong>Всего:</strong> <?php echo esc_html( isset( $stats['total'] ) ? number_format_i18n( $stats['total'] ) : '0' ); ?></span><?php if ( ! empty( $stats['reasons'] ) ) : foreach ( $stats['reasons'] as $reason => $count ) : ?><span class="spamblock-stat"><code><?php echo esc_html( $reason ); ?></code> — <?php echo esc_html( number_format_i18n( $count ) ); ?></span><?php endforeach; endif; ?></div>
			<div class="spamblock-table-wrap"><table class="widefat striped"><thead><tr><th>Время</th><th>Причина</th><th>IP-адрес</th><th>Путь</th></tr></thead><tbody>
			<?php if ( empty( $logs ) ) : ?><tr><td colspan="4">Событий пока нет.</td></tr><?php else : foreach ( $logs as $row ) : ?>
				<tr><td><?php echo esc_html( wp_date( 'd.m.Y H:i:s', $row['time'] ) ); ?></td><td><code><?php echo esc_html( $row['reason'] ); ?></code></td><td><code><?php echo esc_html( $row['ip'] ); ?></code></td><td><?php echo esc_html( $row['path'] ); ?></td></tr>
			<?php endforeach; endif; ?>
			</tbody></table></div>
			<?php if ( count( $all_logs ) > count( $logs ) ) : ?><p class="spamblock-help">Показано <?php echo esc_html( count( $logs ) ); ?> из <?php echo esc_html( count( $all_logs ) ); ?> событий.</p><?php endif; ?>
		</section>
	</div>
	<?php
}
