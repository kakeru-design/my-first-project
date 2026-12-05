<?php
/**
 * kt_parse_beforeinfo_page() / kt_parse_odds3t_page() の試験
 *
 * tests/fixtures/kyotei/ に保存した、ボートレース公式サイトから実際に取得したHTML
 * (2026-12-05取得、唐津(jcd=23)・芦屋(jcd=21))を読み込んで解析結果を確認する。
 * 期待値は、該当HTMLを直接読んで目視確認した値。
 *
 * 実行: php scripts/kyotei-beforeinfo-test.php
 */

// WordPress関数のスタブ(このファイル単体を素のPHPで実行するため)
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}

require_once __DIR__ . '/../sites/kyotei/plugins/kyotei-tools/includes/beforeinfo.php';

$fixtures = __DIR__ . '/../tests/fixtures/kyotei';
$pass     = 0;
$fail     = 0;

/**
 * @param string $label
 * @param mixed  $actual
 * @param mixed  $expected
 */
function kt_test_check( string $label, $actual, $expected ): void {
	global $pass, $fail;
	if ( $actual === $expected ) {
		++$pass;
		echo "OK   {$label}\n";
	} else {
		++$fail;
		echo "NG   {$label}\n";
		echo '     期待値: ' . var_export( $expected, true ) . "\n";
		echo '     実際値: ' . var_export( $actual, true ) . "\n";
	}
}

function kt_test_ok( string $label, bool $cond, string $detail = '' ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "OK   {$label}\n";
	} else {
		++$fail;
		echo "NG   {$label}" . ( '' !== $detail ? "  ({$detail})" : '' ) . "\n";
	}
}

echo "==== 直前情報(beforeinfo) ====\n";

// --- 1. 公開済み・進入隊形の変更なし(唐津 1R 2026-12-03) ---
$html = file_get_contents( $fixtures . '/beforeinfo_published.html' );
$r    = kt_parse_beforeinfo_page( $html );

kt_test_ok( '[published] nullでない', null !== $r );
if ( null !== $r ) {
	kt_test_ok( '[published] 6艇分そろっている', 6 === count( $r['boats'] ) );
	kt_test_check( '[published] 1号艇 展示タイム', $r['boats'][1]['exhibit'], 6.72 );
	kt_test_check( '[published] 1号艇 チルト', $r['boats'][1]['tilt'], -0.5 );
	kt_test_check( '[published] 2号艇 チルト', $r['boats'][2]['tilt'], 0.0 );
	// スタート展示: 進入隊形の変更なし(1〜6号艇がそのままコース1〜6)
	kt_test_check( '[published] 1号艇 コース', $r['boats'][1]['course'], 1 );
	kt_test_check( '[published] 1号艇 ST', $r['boats'][1]['st'], '.04' );
	kt_test_check( '[published] 4号艇 コース', $r['boats'][4]['course'], 4 );
	kt_test_check( '[published] 4号艇 ST', $r['boats'][4]['st'], '.31' );
	kt_test_check( '[published] 6号艇 ST', $r['boats'][6]['st'], '.19' );
	kt_test_check( '[published] 天候', $r['weather'], '曇り' );
	kt_test_check( '[published] 風速', $r['wind']['m'], 1 );
	kt_test_check( '[published] 波高', $r['wave'], 1 );
	kt_test_check( '[published] 気温', $r['temp'], 18.0 );
	kt_test_check( '[published] 水温', $r['water_temp'], 13.0 );
}

// --- 2. 公開済み・進入隊形の変更あり(芦屋 1R 2026-12-05、実際に1-3-4-2-5-6の順で進入) ---
$html = file_get_contents( $fixtures . '/beforeinfo_published_course_change.html' );
$r    = kt_parse_beforeinfo_page( $html );

kt_test_ok( '[course_change] nullでない', null !== $r );
if ( null !== $r ) {
	// スタート展示の並び(上から): 1号艇→2号艇→3号艇→4号艇(2コース)→1号艇はコース1のまま…
	// 実際の並び: コース1=1号艇 コース2=3号艇 コース3=4号艇 コース4=2号艇 コース5=5号艇 コース6=6号艇
	kt_test_check( '[course_change] 1号艇 コース', $r['boats'][1]['course'], 1 );
	kt_test_check( '[course_change] 3号艇 コース', $r['boats'][3]['course'], 2 );
	kt_test_check( '[course_change] 4号艇 コース', $r['boats'][4]['course'], 3 );
	kt_test_check( '[course_change] 2号艇 コース(進入変更で4コースに)', $r['boats'][2]['course'], 4 );
	kt_test_check( '[course_change] 5号艇 コース', $r['boats'][5]['course'], 5 );
	kt_test_check( '[course_change] 6号艇 コース', $r['boats'][6]['course'], 6 );
	kt_test_check( '[course_change] 2号艇 ST(コース4での展示ST)', $r['boats'][2]['st'], '.39' );
	kt_test_check( '[course_change] 天候', $r['weather'], '晴' );
	kt_test_check( '[course_change] 風速', $r['wind']['m'], 1 );
	kt_test_check( '[course_change] 波高', $r['wave'], 1 );
	kt_test_check( '[course_change] 気温', $r['temp'], 15.4 );
	kt_test_check( '[course_change] 水温', $r['water_temp'], 14.1 );
}

// --- 3. 未公開(展示タイムがまだ出ていない。6艇とも空欄) ---
$html = file_get_contents( $fixtures . '/beforeinfo_unpublished.html' );
$r    = kt_parse_beforeinfo_page( $html );
kt_test_ok( '[unpublished] nullを返す', null === $r );

echo "\n==== 3連単オッズ(odds3t) ====\n";

// --- 4. 発売中(随時更新。唐津 12R 2026-12-05、更新時間 9:24表示) ---
$html = file_get_contents( $fixtures . '/odds3t_live.html' );
$r    = kt_parse_odds3t_page( $html );

kt_test_ok( '[live] nullでない', null !== $r );
if ( null !== $r ) {
	kt_test_ok( '[live] 120通りそろっている', 120 === count( $r['odds'] ), (string) count( $r['odds'] ) );
	kt_test_check( '[live] 1-2-3のオッズ', $r['odds']['1-2-3'] ?? null, 9.3 );
	kt_test_check( '[live] 2-1-3のオッズ', $r['odds']['2-1-3'] ?? null, 52.8 );
	kt_test_check( '[live] 3-1-2のオッズ', $r['odds']['3-1-2'] ?? null, 27.9 );
	kt_test_check( '[live] 4-1-2のオッズ', $r['odds']['4-1-2'] ?? null, 123.3 );
	kt_test_check( '[live] 5-1-2のオッズ', $r['odds']['5-1-2'] ?? null, 296.0 );
	kt_test_check( '[live] 6-1-2のオッズ', $r['odds']['6-1-2'] ?? null, 592.1 );
	kt_test_check( '[live] 更新時刻', $r['updated'], '9:24' );
}

// --- 5. 発売終了後(締切時オッズ。唐津 1R 2026-12-03) ---
$html = file_get_contents( $fixtures . '/odds3t_closed.html' );
$r    = kt_parse_odds3t_page( $html );

kt_test_ok( '[closed] nullでない', null !== $r );
if ( null !== $r ) {
	kt_test_ok( '[closed] 120通りそろっている', 120 === count( $r['odds'] ), (string) count( $r['odds'] ) );
	kt_test_check( '[closed] 1-2-3のオッズ', $r['odds']['1-2-3'] ?? null, 8.3 );
	kt_test_check( '[closed] 2-1-3のオッズ', $r['odds']['2-1-3'] ?? null, 192.8 );
	kt_test_check( '[closed] 3-1-2のオッズ', $r['odds']['3-1-2'] ?? null, 101.1 );
	kt_test_check( '[closed] 4-1-2のオッズ', $r['odds']['4-1-2'] ?? null, 215.0 );
	kt_test_check( '[closed] 5-1-2のオッズ', $r['odds']['5-1-2'] ?? null, 779.6 );
	kt_test_check( '[closed] 6-1-2のオッズ', $r['odds']['6-1-2'] ?? null, 316.7 );
	kt_test_check( '[closed] 更新時刻(締切時オッズには表示がないのでnull)', $r['updated'], null );
}

// --- 6. 該当レースの情報がない(開催日程が未確定の日。オッズのセルが1つもない) ---
$html = file_get_contents( $fixtures . '/odds3t_unpublished.html' );
$r    = kt_parse_odds3t_page( $html );
kt_test_ok( '[unpublished] nullを返す', null === $r );

echo "\n==== 結果: OK {$pass} / NG {$fail} ====\n";
exit( $fail > 0 ? 1 : 0 );
