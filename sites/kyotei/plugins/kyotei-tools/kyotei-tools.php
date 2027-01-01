<?php
/**
 * Plugin Name: Kyotei Tools
 * Description: 競艇解析の機能一式。ボートレース公式の配布データ(番組表・競走成績)を毎日取り込み、データ予想・結果・的中実績・レース場の傾向を自動で表示する。
 * Version: 0.19.0
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

const KT_VERSION     = '0.19.0';
const KT_DB_VERSION  = '3';
const KT_PLUGIN_FILE = __FILE__;
const KT_DATA_URL    = 'https://www1.mbrace.or.jp/od2/';

require_once __DIR__ . '/includes/lzh.php';
require_once __DIR__ . '/includes/parse.php';
require_once __DIR__ . '/includes/model2.php';
require_once __DIR__ . '/includes/predict.php';
require_once __DIR__ . '/includes/lanes.php';
require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/live.php';
if ( is_readable( __DIR__ . '/includes/beforeinfo.php' ) ) {
	require_once __DIR__ . '/includes/beforeinfo.php'; // 直前情報・オッズのページの読み取り(CC会社担当)
}
require_once __DIR__ . '/includes/prerace.php';
require_once __DIR__ . '/includes/banks.php';
require_once __DIR__ . '/includes/note.php';
require_once __DIR__ . '/includes/tenkai.php';
require_once __DIR__ . '/includes/pages.php';
require_once __DIR__ . '/includes/racepage.php';
require_once __DIR__ . '/includes/character.php';
require_once __DIR__ . '/includes/member.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/points.php';
require_once __DIR__ . '/includes/racers.php';
require_once __DIR__ . '/includes/challenge.php';
require_once __DIR__ . '/includes/pwa.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/verify.php';
require_once __DIR__ . '/includes/verify-ana.php';
require_once __DIR__ . '/includes/eyecatch.php';
require_once __DIR__ . '/includes/insight.php';
require_once __DIR__ . '/includes/quality.php';

/** 日本時間の今日 */
function kt_today() {
	return new DateTimeImmutable( 'today', new DateTimeZone( 'Asia/Tokyo' ) );
}

function kt_date_label( $ymd ) {
	$d = DateTimeImmutable::createFromFormat( 'Ymd', $ymd, new DateTimeZone( 'Asia/Tokyo' ) );
	return $d ? $d->format( 'n月j日' ) . '(' . array( '日', '月', '火', '水', '木', '金', '土' )[ (int) $d->format( 'w' ) ] . ')' : $ymd;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'kyotei-tools', plugins_url( 'assets/kyotei.css', __FILE__ ), array(), KT_VERSION );
		$v = function_exists( 'kt_view' ) ? kt_view() : null;
		if ( $v && 'race' === ( $v['view'] ?? '' ) ) {
			wp_enqueue_script( 'kyotei-tenkai', plugins_url( 'assets/tenkai.js', __FILE__ ), array(), KT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

/* データの出典と注意書き(全ページのフッター) */
add_action(
	'affiliate_base_footer_notes',
	function () {
		echo '<p>出走表・結果は、ボートレース公式サイトが公開しているデータをもとに作成しています。内容は主催者発行のものと照合してください。</p>';
		echo '<p>予想はデータにもとづく目安で、的中や利益を保証するものではありません。舟券の購入は20歳以上の方に限られます。舟券は無理のない範囲でお楽しみください。</p>';
		echo '<p>ギャンブル等依存症でお悩みの方やご家族は、お住まいの都道府県・政令指定都市の精神保健福祉センターに相談できます。</p>';
	}
);
