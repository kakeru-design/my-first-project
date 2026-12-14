<?php
/**
 * Plugin Name: Brand Souba
 * Description: ブランドバッグの中古相場を毎日記録して、モデルごとの相場グラフと出品一覧のページを自動で作る。価格は楽天市場の商品検索APIから取得する。
 * Version: 0.1.0
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

const BS_VERSION     = '0.1.0';
const BS_DB_VERSION  = '1';
const BS_PLUGIN_FILE = __FILE__;
const BS_API_URL     = 'https://openapi.rakuten.co.jp/ichibams/api/IchibaItem/Search/20220601';
const BS_CRON_HOOK   = 'bs_daily';
const BS_MORE_HOOK   = 'bs_continue';

require_once __DIR__ . '/includes/models.php';
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/chart.php';
require_once __DIR__ . '/includes/pages.php';
require_once __DIR__ . '/includes/admin.php';

register_activation_hook(
	__FILE__,
	function () {
		bs_install();
		bs_schedule();
		delete_option( 'bs_rewrite_version' );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( BS_CRON_HOOK );
		wp_clear_scheduled_hook( BS_MORE_HOOK );
	}
);

/* プラグインを入れ替えたとき(有効化フックが走らない)にも、表と予定を整える */
add_action(
	'init',
	function () {
		if ( get_option( 'bs_db_version' ) !== BS_DB_VERSION ) {
			bs_install();
		}
		bs_schedule();
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'brand-souba', plugins_url( 'assets/souba.css', __FILE__ ), array(), BS_VERSION );
	}
);
