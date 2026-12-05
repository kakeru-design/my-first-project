<?php
/**
 * テレボートの指定銀行の一覧 [kyotei_banks]
 * 銀行の一覧は公式サイト(https://www.boatrace.jp/bosyu/pc/apply/)で2026年12月に確認したもの。
 * 口座開設のアフィリエイトは、テーマの affiliate-links.json に提携URLを入れた銀行だけボタンを出す(未提携は出さない)。
 */

defined( 'ABSPATH' ) || exit;

const KT_BANK_SLUGS = array( 'paypay-bank', 'rakuten-bank', 'au-jibun-bank', 'docomo-smtb-bank', 'smbc', 'mufg', 'resona', 'saitama-resona', 'fukuoka-bank', 'hiroshima-bank', 'suruga-bank', 'yucho' );
const KT_BANK_INFO  = 'https://www.boatrace.jp/extent/common/bankinfo/';

/** 提携済み(ボタンを出せる)銀行 */
function kt_banks_ready() {
	if ( ! function_exists( 'atk_link' ) ) {
		return array();
	}
	return array_values( array_filter( KT_BANK_SLUGS, fn( $s ) => atk_link( $s ) && ! atk_is_placeholder( atk_link( $s ) ) ) );
}

function kt_banks_html() {
	$ready = kt_banks_ready();
	$out   = '<div class="kt-banks">';
	if ( $ready ) {
		$out .= '<p class="atk-pr-notice"><span class="atk-pr-label">PR</span>この表の口座開設のボタンはアフィリエイト広告です。</p>';
	}
	$out .= '<div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>指定銀行</th><th>種類</th><th></th></tr></thead><tbody>';
	foreach ( KT_BANK_SLUGS as $slug ) {
		$l    = function_exists( 'atk_link' ) ? atk_link( $slug ) : null;
		$name = $l['name'] ?? $slug;
		$btn  = in_array( $slug, $ready, true ) ? '<a class="kt-bank-btn" href="' . esc_url( atk_go_url( $slug ) ) . '" rel="sponsored nofollow noopener" target="_blank">口座開設<small>PR</small></a>' : '';
		$out .= '<tr><th>' . esc_html( $name ) . '</th><td>' . esc_html( $l['kind'] ?? '' ) . '</td><td>' . $btn . '</td></tr>';
	}
	$out .= '</tbody></table></div>';
	$out .= '<p class="kt-note">指定銀行は2026年12月に公式サイトで確認したものです。最新の情報と各銀行の申込み方法は、<a href="' . esc_url( KT_BANK_INFO ) . '" target="_blank" rel="noopener">公式サイトの指定銀行の案内</a>でご確認ください。</p>';
	return $out . '</div>';
}
add_shortcode( 'kyotei_banks', 'kt_banks_html' );
