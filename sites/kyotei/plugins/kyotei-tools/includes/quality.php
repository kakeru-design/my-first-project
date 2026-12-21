<?php
/**
 * 検索エンジンと広告の審査向けの整理(AdSense「有用性の低いコンテンツ」への対応)
 *
 * 自動で作るページ(レース・日別・選手・節間の得点)が記事に比べて多すぎるため、
 * - 古いレース(7日より前。優勝戦は除く)と古い日別ページ(30日より前)は検索結果に出さない(noindex)
 * - 選手ページは A1級だけを検索結果に出す(includes/racers.php の KT_RACER_INDEX_MIN)
 * - 広告は、記事・トップ・レース場・的中実績・優勝戦・直近のレースなど、説明や分析のあるページだけに出す
 *   (noindex のページ・選手・日別・節間の得点・1万円チャレンジには出さない)
 */

defined( 'ABSPATH' ) || exit;

const KT_RACE_INDEX_DAYS = 7;
const KT_DAY_INDEX_DAYS  = 30;

/** 表示中の自動ページが古いか(検索結果に出さない) */
function kt_view_is_stale( array $v ) {
	$ymd = $v['ymd'] ?? '';
	if ( ! $ymd || ! in_array( $v['view'], array( 'race', 'day' ), true ) ) {
		return false;
	}
	$days = 'race' === $v['view'] ? KT_RACE_INDEX_DAYS : KT_DAY_INDEX_DAYS;
	if ( 'race' === $v['view'] && function_exists( 'kt_is_yusho' ) && kt_is_yusho( $v['race'] ) ) {
		return false; // 優勝戦は残す(大会名で探されるページ)
	}
	return $ymd < kt_today()->modify( '-' . $days . ' day' )->format( 'Ymd' );
}

add_filter(
	'wp_robots',
	function ( $r ) {
		if ( kt_view_ok() && kt_view_is_stale( kt_view() ) ) {
			$r['noindex'] = true;
			$r['follow']  = true;
		}
		return $r;
	}
);

add_filter(
	'atk_adsense_show',
	function ( $show ) {
		if ( ! kt_view_ok() ) {
			return $show; // 記事・固定ページ・トップ
		}
		$v = kt_view();
		if ( ! empty( kt_view_meta( $v )['noindex'] ) || kt_view_is_stale( $v ) ) {
			return false;
		}
		return in_array( $v['view'], array( 'race', 'venue', 'venues', 'record', 'yusho' ), true ) ? $show : false;
	}
);
