<?php
/**
 * 仮想資金チャレンジ /challenge/
 *
 * 決まり(ページにも書く):
 * - 1万円の仮想資金から始める。実際には舟券を買わない
 * - 毎日、その日の全レースの朝の予想のうち、本命◎の1着の見込みが高い3レースを選ぶ
 *   (前日21時の番組表の取り込みのとき、または締切の30分以上前に決めて保存し、あとから変えない)
 * - 1レースにつき、データ上の買い目(3連単4点)を100円ずつ。1日1,200円
 * - 残高が1日分(1,200円)を下回ったら終了。外れも含めて全部公開する
 */

defined( 'ABSPATH' ) || exit;

const KT_CH_BUDGET = 10000;
const KT_CH_RACES  = 3;
const KT_CH_UNIT   = 100;

add_action(
	'init',
	function () {
		add_rewrite_rule( '^challenge/?$', 'index.php?kt_view=challenge', 'top' );
	},
	9
);

function kt_challenge_get() {
	$c = get_option( 'kt_challenge', array() );
	return is_array( $c ) ? $c + array( 'start' => '', 'days' => array(), 'ended' => '' ) : array( 'start' => '', 'days' => array(), 'ended' => '' );
}

/** 1日分の費用 */
function kt_challenge_day_cost() {
	return KT_CH_RACES * 4 * KT_CH_UNIT;
}

/**
 * その日の3レースを決めて保存する(決まっていれば何もしない)
 * @return array|null その日の選んだレースのキー
 */
function kt_challenge_fix( $ymd ) {
	$c = kt_challenge_get();
	if ( isset( $c['days'][ $ymd ] ) ) {
		return $c['days'][ $ymd ];
	}
	if ( $c['ended'] || ( $c['start'] && $ymd < $c['start'] ) ) {
		return null;
	}
	$s = kt_challenge_summary( $c );
	if ( $s['balance_after_pending'] < kt_challenge_day_cost() && $c['start'] ) {
		$c['ended'] = $ymd;
		update_option( 'kt_challenge', $c, false );
		return null;
	}
	$day  = kt_get_day( $ymd );
	$cand = array();
	foreach ( $day as $jcd => $races ) {
		foreach ( $races as $r ) {
			if ( empty( $r['pred']['bets'] ) || ! empty( $r['pred']['backfill'] ) || kt_deadline_ts( $r ) < time() + 30 * MINUTE_IN_SECONDS ) {
				continue;
			}
			$cand[] = $r;
		}
	}
	if ( count( $cand ) < KT_CH_RACES ) {
		return null;
	}
	usort( $cand, fn( $a, $b ) => $b['pred']['conf'] <=> $a['pred']['conf'] );
	$keys = array_map( fn( $r ) => kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] ), array_slice( $cand, 0, KT_CH_RACES ) );
	if ( ! $c['start'] ) {
		$c['start'] = $ymd;
	}
	$c['days'][ $ymd ] = array( 'keys' => $keys, 'at' => time() );
	ksort( $c['days'] );
	update_option( 'kt_challenge', $c, false );
	return $c['days'][ $ymd ];
}
add_action( 'kt_cron_program_tomorrow', fn() => kt_challenge_fix( kt_today()->modify( '+1 day' )->format( 'Ymd' ) ), 20 );
add_action( 'kt_cron_program_today', fn() => kt_challenge_fix( kt_today()->format( 'Ymd' ) ), 20 );

/** キーからレース */
function kt_challenge_race( $key ) {
	[ $ymd, $jcd, $rno ] = explode( '-', $key );
	return kt_get_race( $ymd, $jcd, (int) $rno );
}

/**
 * 集計
 * @return array{balance: int, balance_after_pending: int, cost: int, ret: int, hit: int, races: int, days: array, series: array}
 */
function kt_challenge_summary( ?array $c = null ) {
	$c   = $c ?? kt_challenge_get();
	$bal = KT_CH_BUDGET;
	$out = array( 'cost' => 0, 'ret' => 0, 'hit' => 0, 'races' => 0, 'pending' => 0, 'days' => array(), 'series' => array() );
	foreach ( $c['days'] as $ymd => $d ) {
		$day = array( 'ymd' => $ymd, 'races' => array(), 'cost' => 0, 'ret' => 0, 'pending' => 0 );
		foreach ( $d['keys'] as $key ) {
			$r  = kt_challenge_race( $key );
			$st = $r['settle'] ?? null;
			$x  = array( 'key' => $key, 'r' => $r, 'settled' => (bool) $st, 'hit' => ! empty( $st['bet_hit'] ), 'ret' => (int) ( $st['return'] ?? 0 ) );
			if ( $st ) {
				$day['cost'] += 4 * KT_CH_UNIT;
				$day['ret']  += (int) ( $st['return'] ?? 0 ) * KT_CH_UNIT / 100;
				++$out['races'];
				$out['hit'] += $x['hit'] ? 1 : 0;
			} else {
				$day['pending'] += 4 * KT_CH_UNIT;
			}
			$day['races'][] = $x;
		}
		$bal           += $day['ret'] - $day['cost'];
		$out['cost']   += $day['cost'];
		$out['ret']    += $day['ret'];
		$out['pending'] += $day['pending'];
		$day['balance'] = $bal;
		$out['days'][]  = $day;
		if ( ! $day['pending'] ) {
			$out['series'][] = array( $ymd, $bal );
		}
	}
	$out['balance']               = $bal;
	$out['balance_after_pending'] = $bal - $out['pending'];
	return $out;
}

/* ---------------- ページ ---------------- */

add_filter( 'kt_view_resolve', fn( $x, $view ) => 'challenge' === $view ? array( 'view' => 'challenge' ) : $x, 10, 2 );
add_filter( 'kt_view_url', fn( $u, $v ) => 'challenge' === $v['view'] ? home_url( '/challenge/' ) : $u, 10, 2 );
add_filter(
	'kt_view_meta',
	function ( $m, $v ) {
		if ( 'challenge' !== $v['view'] ) {
			return $m;
		}
		$s = kt_challenge_summary();
		return array(
			'title' => '競艇 仮想資金1万円チャレンジ|データ予想で毎日3レース・収支を全公開',
			'desc'  => '競艇解析のデータ予想で、仮想資金1万円から毎日3レース(3連単4点)を買ったらどうなるか。今の残高は' . number_format( $s['balance'] ) . '円。外れも含めて毎日の収支を全部公開しています(実際には購入していません)。',
			'crumb' => array( array( '', '仮想資金チャレンジ' ) ),
		);
	},
	10,
	2
);
add_filter( 'kt_view_html', fn( $h, $v ) => 'challenge' === $v['view'] ? kt_challenge_html() : $h, 10, 2 );
add_filter( 'kt_sitemap_urls', fn( $u ) => array_merge( $u, array( home_url( '/challenge/' ) ) ) );

/** 残高の折れ線(SVG) */
function kt_challenge_chart( array $series ) {
	$pts = array_merge( array( array( '', KT_CH_BUDGET ) ), $series );
	if ( count( $pts ) < 2 ) {
		return '';
	}
	$w    = 640;
	$h    = 180;
	$vals = array_column( $pts, 1 );
	$max  = max( max( $vals ), KT_CH_BUDGET ) * 1.05;
	$min  = 0;
	$n    = count( $pts ) - 1;
	$xy   = array();
	foreach ( $pts as $i => $p ) {
		$xy[] = round( 10 + ( $w - 20 ) * $i / $n, 1 ) . ',' . round( $h - 10 - ( $h - 20 ) * ( $p[1] - $min ) / ( $max - $min ), 1 );
	}
	$y0 = round( $h - 10 - ( $h - 20 ) * ( KT_CH_BUDGET - $min ) / ( $max - $min ), 1 );
	return '<svg class="kt-ch-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="残高の推移"><line x1="10" x2="' . ( $w - 10 ) . '" y1="' . $y0 . '" y2="' . $y0 . '" class="kt-ch-base"/><polyline points="' . esc_attr( implode( ' ', $xy ) ) . '" class="kt-ch-line"/></svg>';
}

function kt_challenge_html() {
	kt_challenge_fix( kt_today()->format( 'Ymd' ) ); // 朝の取り込みが遅れたときの保険(締切30分前より後のレースは選ばない)
	$c   = kt_challenge_get();
	$s   = kt_challenge_summary( $c );
	$vn  = kt_venues();
	$out = '<article class="kt-challenge"><h1 class="kt-title">仮想資金1万円チャレンジ<small>データ予想で毎日3レース</small></h1>';
	if ( ! $c['start'] ) {
		return $out . '<p class="kt-lead">次の番組表の取り込み(毎日21時ごろ・翌日分)から始まります。</p>' . ( function_exists( 'kt_push_box_html' ) ? kt_push_box_html() : '' ) . kt_challenge_rules_html() . '</article>';
	}
	$diff  = $s['balance'] - KT_CH_BUDGET;
	$out  .= '<div class="kt-ch-board"><div><span>今の残高</span><b>' . esc_html( number_format( $s['balance'] ) ) . '円</b><small class="' . ( $diff >= 0 ? 'is-plus' : 'is-minus' ) . '">' . esc_html( ( $diff >= 0 ? '+' : '' ) . number_format( $diff ) ) . '円</small></div>'
		. '<div><span>回収率</span><b>' . esc_html( kt_pct( $s['ret'], $s['cost'] ) ) . '</b><small>払戻 ' . esc_html( number_format( $s['ret'] ) ) . '円 / 購入 ' . esc_html( number_format( $s['cost'] ) ) . '円</small></div>'
		. '<div><span>的中</span><b>' . (int) $s['hit'] . ' / ' . (int) $s['races'] . 'レース</b><small>' . esc_html( kt_date_label( $c['start'] ) ) . 'から</small></div></div>';
	if ( $c['ended'] ) {
		$out .= '<p class="kt-notice">残高が1日分(' . number_format( kt_challenge_day_cost() ) . '円)を下回ったため、' . esc_html( kt_date_label( $c['ended'] ) ) . 'でチャレンジを終えました。</p>';
	}
	$out .= kt_challenge_chart( $s['series'] );
	$out .= function_exists( 'kt_push_box_html' ) ? kt_push_box_html() : '';

	foreach ( array_reverse( $s['days'] ) as $i => $d ) {
		$out .= '<section class="kt-section kt-ch-day"><h2 class="kt-h2">' . esc_html( kt_date_label( $d['ymd'] ) ) . '<small>' . ( $d['pending'] ? '結果待ちあり' : '収支 ' . esc_html( ( $d['ret'] - $d['cost'] >= 0 ? '+' : '' ) . number_format( $d['ret'] - $d['cost'] ) ) . '円 → 残高 ' . esc_html( number_format( $d['balance'] ) ) . '円' ) . '</small></h2><ul class="kt-ch-races">';
		foreach ( $d['races'] as $x ) {
			$r = $x['r'];
			if ( ! $r ) {
				continue;
			}
			$st   = $x['settled'] ? ( $x['hit'] ? '<b class="is-hit">的中 ' . esc_html( number_format( $x['ret'] ) ) . '円</b>' : ( $x['ret'] ? '返還 ' . esc_html( number_format( $x['ret'] ) ) . '円' : '外れ' ) ) : '締切 ' . esc_html( $r['program']['deadline'] );
			$out .= '<li><a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ) ) . '">' . esc_html( $vn[ $r['jcd'] ] . (int) $r['rno'] . 'R' ) . '</a> ◎' . kt_boat_html( $r['pred']['order'][0] ) . ' <span class="kt-ch-bets">' . esc_html( implode( ' / ', $r['pred']['bets'] ) ) . '</span> <span class="kt-ch-st">' . $st . '</span></li>';
		}
		$out .= '</ul></section>';
		if ( $i >= 29 ) {
			break; // 直近30日分
		}
	}
	$out .= kt_challenge_rules_html();
	return $out . '</article>';
}

function kt_challenge_rules_html() {
	return '<section class="kt-section"><h2 class="kt-h2">チャレンジの決まり</h2><ul class="kt-points">'
		. '<li>仮想の資金1万円から始めます。<b>実際には舟券を買っていません。</b></li>'
		. '<li>毎日、その日の全レースのデータ予想(朝の予想)のうち、本命◎の1着の見込みが高い3レースを選びます。選ぶのは前日21時ごろ(番組表の取り込みのとき)で、あとから変えません。</li>'
		. '<li>1レースにつき、データ上の買い目(3連単4点)を100円ずつ買ったことにします。1日1,200円です。返還があれば払戻に入れます。</li>'
		. '<li>残高が1日分(1,200円)を下回ったら終了です。外れた日も含めて、すべての日を載せています。</li>'
		. '</ul><p class="kt-note">過去の結果は、これからの結果を保証するものではありません。データ予想の回収率は100%を下回ることが多く、買い続けると損をする計算です。舟券の購入は20歳以上、無理のない範囲で楽しんでください。</p></section>';
}

/** トップに出す小さなカード */
function kt_challenge_card_html() {
	$c = kt_challenge_get();
	if ( ! $c['start'] ) {
		return '';
	}
	$s = kt_challenge_summary( $c );
	return '<a class="kt-ch-card" href="' . esc_url( home_url( '/challenge/' ) ) . '"><span>仮想資金1万円チャレンジ</span><b>残高 ' . esc_html( number_format( $s['balance'] ) ) . '円</b><small>回収率 ' . esc_html( kt_pct( $s['ret'], $s['cost'] ) ) . ' ・ 毎日3レースの収支を全公開 ›</small></a>';
}
