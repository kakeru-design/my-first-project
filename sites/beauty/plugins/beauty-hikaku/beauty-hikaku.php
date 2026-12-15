<?php
/**
 * Plugin Name: Beauty Hikaku
 * Description: 人気の美容品の価格を毎日記録して、最安値・値下がり・1mLあたりの値段で比べられるページを自動で作る。価格は楽天市場の商品検索APIから取得する。
 * Version: 0.1.0
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

const BH_VERSION    = '0.1.0';
const BH_DB_VERSION = '1';
const BH_CRON_HOOK  = 'bh_daily';
const BH_MORE_HOOK  = 'bh_continue';

require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/includes/chart.php';
require_once __DIR__ . '/includes/pages.php';
require_once __DIR__ . '/includes/admin.php';

register_activation_hook(
	__FILE__,
	function () {
		bh_install();
		bh_schedule();
		delete_option( 'bh_rewrite_version' );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( BH_CRON_HOOK );
		wp_clear_scheduled_hook( BH_MORE_HOOK );
	}
);

add_action(
	'init',
	function () {
		if ( get_option( 'bh_db_version' ) !== BH_DB_VERSION ) {
			bh_install();
		}
		bh_schedule();
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'beauty-hikaku', plugins_url( 'assets/hikaku.css', __FILE__ ), array(), BH_VERSION );
	}
);
