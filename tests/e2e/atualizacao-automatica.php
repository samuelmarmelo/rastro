<?php
/**
 * Roda a atualização automática do WordPress com a versão publicada "agora"
 * (recente) ou há três dias (antiga). Só muda a data guardada em cache.
 *
 * @package Rastro
 */

defined( 'ABSPATH' ) || exit;

$rastro_release = rastro_atualizador_release();
if ( empty( $rastro_release['ok'] ) ) {
	WP_CLI::error( 'sem leitura da versão: ' . $rastro_release['erro'] );
}
$rastro_release['lido_em'] = time();
$rastro_release['data']    = gmdate( 'Y-m-d\TH:i:s\Z', 'antiga' === $args[0] ? time() - 3 * DAY_IN_SECONDS : time() );
set_site_transient( RASTRO_ATUALIZADOR_CACHE, $rastro_release, HOUR_IN_SECONDS );
update_site_option( 'auto_update_plugins', array( RASTRO_ATUALIZADOR_PLUGIN ) );

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
add_filter( 'pre_wp_mail', '__return_true' );
// Como no cron: fora dele o WordPress desativa o plugin e não reativa.
add_filter( 'wp_doing_cron', '__return_true' );
( new WP_Automatic_Updater() )->run();
