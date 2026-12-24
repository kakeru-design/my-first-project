<?php
/**
 * 直前予想
 * 締切の約10分前に、公式サイトの直前情報(展示タイム・進入・天候)と3連単オッズを読み取り、
 * 朝の予想に展示タイムを加え、展示の進入が分かれば「その場のコースごとの強さ」で出し直す。買い目ごとにオッズと期待値(的中の見込み×オッズ)も出す。
 * 直前予想も締切前に保存したものだけを使い、あとから書き換えない(的中実績は朝の予想と別に集計)。
 * ページの読み取りは includes/beforeinfo.php(kt_parse_beforeinfo_page / kt_parse_odds3t_page)。
 */

defined( 'ABSPATH' ) || exit;

const KT_RACE_PAGE = 'https://www.boatrace.jp/owpc/pc/race/';
const KT_EXHIBIT_W = 0.3; // 展示タイムの効き(過去約8,900レースで確かめた値)

function kt_fetch_race_page( $kind, $ymd, $jcd, $rno ) {
	$res = wp_remote_get( add_query_arg( array( 'rno' => (int) $rno, 'jcd' => $jcd, 'hd' => $ymd ), KT_RACE_PAGE . $kind ), array( 'timeout' => 15 ) );
	return ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) ? null : wp_remote_retrieve_body( $res );
}

/** 3連単 a-b-c の見込み(1着の見込みから順に選ぶ考え方) */
function kt_trifecta_prob( array $p, $a, $b, $c ) {
	$pa = $p[ $a ] ?? 0;
	$pb = $p[ $b ] ?? 0;
	$pc = $p[ $c ] ?? 0;
	if ( $pa >= 1 || $pa + $pb >= 1 ) {
		return 0;
	}
	return $pa * ( $pb / ( 1 - $pa ) ) * ( $pc / ( 1 - $pa - $pb ) );
}

/**
 * 直前予想を計算する
 * @param array      $entries 番組表の6艇
 * @param array      $before  kt_parse_beforeinfo_page() の結果
 * @param array|null $odds    kt_parse_odds3t_page() の結果
 */
function kt_predict_prerace( array $entries, array $before, $odds, $jcd = '' ) {
	$courses = function_exists( 'kt_exhibit_courses' ) ? kt_exhibit_courses( $before, $entries ) : array();
	$base    = kt_predict( $entries, $jcd, $courses );
	$ex   = array();
	foreach ( $before['boats'] ?? array() as $b => $x ) {
		if ( isset( $entries[ $b ] ) && ! empty( $x['exhibit'] ) ) {
			$ex[ (int) $b ] = (float) $x['exhibit'];
		}
	}
	$score = array();
	if ( count( $ex ) === count( $entries ) && count( $ex ) > 1 ) {
		$m  = array_sum( $ex ) / count( $ex );
		$sd = sqrt( array_sum( array_map( fn( $v ) => ( $v - $m ) ** 2, $ex ) ) / count( $ex ) );
		$sd = $sd > 0 ? $sd : 1;
		foreach ( $base['prob'] as $b => $pr ) {
			$score[ $b ] = log( max( 1e-9, $pr ) ) - KT_EXHIBIT_W * ( ( $ex[ $b ] - $m ) / $sd ); // 展示タイムが速い(小さい)ほど上がる
		}
	} else {
		foreach ( $base['prob'] as $b => $pr ) {
			$score[ $b ] = log( max( 1e-9, $pr ) );
		}
	}
	$mx  = max( $score );
	$sum = 0;
	foreach ( $score as $b => $s ) {
		$score[ $b ] = exp( $s - $mx );
		$sum        += $score[ $b ];
	}
	$prob = array_map( fn( $x ) => $x / $sum, $score );
	arsort( $prob );
	$order = array_keys( $prob );
	$marks = array();
	foreach ( array( '◎', '○', '▲', '△' ) as $i => $mk ) {
		if ( isset( $order[ $i ] ) ) {
			$marks[ $order[ $i ] ] = $mk;
		}
	}
	$bets  = kt_bets( $order );
	$table = (array) ( $odds['odds'] ?? array() );
	$ev    = array();
	foreach ( $bets as $bt ) {
		[ $a, $b, $c ] = array_map( 'intval', explode( '-', $bt ) );
		$pp           = kt_trifecta_prob( $prob, $a, $b, $c );
		$ev[ $bt ]    = array( 'prob' => $pp, 'odds' => $table[ $bt ] ?? null, 'ev' => isset( $table[ $bt ] ) ? $pp * $table[ $bt ] : null );
	}
	// 期待値の高い買い目(見込みが5%以上の組み合わせから。細かい組み合わせほど見込みの誤差が大きいため)
	$value = array();
	foreach ( $table as $bt => $o ) {
		[ $a, $b, $c ] = array_map( 'intval', explode( '-', $bt ) );
		$pp           = kt_trifecta_prob( $prob, $a, $b, $c );
		if ( $pp >= 0.05 ) {
			$value[ $bt ] = array( 'prob' => $pp, 'odds' => $o, 'ev' => $pp * $o );
		}
	}
	uasort( $value, fn( $x, $y ) => $y['ev'] <=> $x['ev'] );
	return array(
		'prob'    => $prob,
		'marks'   => $marks,
		'order'   => $order,
		'conf'    => $prob[ $order[0] ],
		'bets'    => $bets,
		'ev'      => $ev,
		'value'   => array_slice( $value, 0, 3, true ),
		'before'  => $before,
		'odds_at' => $odds['updated'] ?? null,
		'made_at' => time(),
	);
}

/** 1レースの直前予想を作って保存(展示がまだなら false) */
function kt_prerace_update( array $r ) {
	global $wpdb;
	if ( ! function_exists( 'kt_parse_beforeinfo_page' ) || $r['pred2'] || kt_deadline_ts( $r ) <= time() ) {
		return false;
	}
	$html   = kt_fetch_race_page( 'beforeinfo', $r['ymd'], $r['jcd'], $r['rno'] );
	$before = $html ? kt_parse_beforeinfo_page( $html ) : null;
	if ( ! $before ) {
		return false;
	}
	usleep( 300000 );
	$oh   = kt_fetch_race_page( 'odds3t', $r['ymd'], $r['jcd'], $r['rno'] );
	$odds = $oh && function_exists( 'kt_parse_odds3t_page' ) ? kt_parse_odds3t_page( $oh ) : null;
	if ( kt_deadline_ts( $r ) <= time() ) {
		return false; // 取得中に締切を過ぎたら保存しない
	}
	$wpdb->update(
		kt_table(),
		array( 'pred2' => wp_json_encode( kt_predict_prerace( $r['program']['entries'], $before, $odds, $r['jcd'] ) ) ),
		array( 'race_key' => kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] ) )
	);
	return true;
}

/** 締切まで3〜15分のレースの直前予想を作る(5分ごと) */
function kt_prerace_due() {
	if ( get_transient( 'kt_pre_lock' ) ) {
		return 0;
	}
	set_transient( 'kt_pre_lock', 1, 4 * MINUTE_IN_SECONDS );
	$now = time();
	$n   = 0;
	foreach ( kt_get_day( kt_today()->format( 'Ymd' ) ) as $races ) {
		foreach ( $races as $r ) {
			$dl = kt_deadline_ts( $r );
			if ( ! $r['pred2'] && $dl > $now + 3 * MINUTE_IN_SECONDS && $dl <= $now + 15 * MINUTE_IN_SECONDS && $n < 12 ) {
				$n += kt_prerace_update( $r ) ? 1 : 0;
			}
		}
	}
	delete_transient( 'kt_pre_lock' );
	return $n;
}

add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['kt_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => '5分ごと(競艇解析)' );
		return $s;
	}
);
add_action( 'kt_cron_prerace', 'kt_prerace_due' );
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'kt_cron_prerace' ) ) {
			wp_schedule_event( time() + 60, 'kt_5min', 'kt_cron_prerace' );
		}
	}
);

/** 表示に使う予想(直前予想があればそちら) */
function kt_shown_pred( array $r ) {
	return $r['pred2'] ?: $r['pred'];
}
function kt_shown_settle( array $r ) {
	return $r['pred2'] ? ( $r['settle2'] ?? null ) : ( $r['settle'] ?? null );
}

/** レースのページ: 直前予想の欄 */
function kt_prerace_html( array $r ) {
	$p2 = $r['pred2'];
	if ( ! $p2 ) {
		if ( kt_deadline_ts( $r ) > time() ) {
			return '<p class="kt-note kt-pre-wait">締切の約10分前に、展示タイム・展示の進入・オッズを加えた<b>直前予想</b>をここに出します。</p>';
		}
		return '';
	}
	$b   = $p2['before'];
	$out = '<section class="kt-section kt-prerace"><h2 class="kt-h2">直前予想<small>' . esc_html( wp_date( 'G:i', (int) $p2['made_at'] ) ) . '時点の展示・オッズ</small></h2>';
	$ex   = array_map( fn( $x ) => ! empty( $x['exhibit'] ) ? $x['exhibit'] : null, $b['boats'] ?? array() );
	$sts  = array_map( fn( $x ) => ( $v = kt_st_value( $x['st'] ?? '' ) ) !== null && $v >= 0 ? $v : null, $b['boats'] ?? array() );
	$bex  = kt_best_boats( $ex, 'min' );
	$bst  = kt_best_boats( $sts, 'min' );
	$bp2  = kt_best_boats( $p2['prob'] ?? array() );
	$out .= '<div class="kt-table-wrap"><table class="kt-entries"><thead><tr><th>枠</th><th>展示<br>タイム</th><th>展示<br>ST</th><th>展示<br>進入</th><th>チルト</th><th>朝の予想</th><th>直前予想</th></tr></thead><tbody>';
	foreach ( $r['program']['entries'] as $bt => $e ) {
		$x    = $b['boats'][ $bt ] ?? array();
		$out .= '<tr><td>' . kt_boat_html( $bt ) . '</td>'
			. kt_best_td( esc_html( isset( $x['exhibit'] ) && $x['exhibit'] ? number_format( $x['exhibit'], 2 ) : '-' ), in_array( $bt, $bex, true ) )
			. kt_best_td( esc_html( '' !== (string) ( $x['st'] ?? '' ) ? $x['st'] : '-' ), in_array( $bt, $bst, true ) )
			. '<td>' . esc_html( $x['course'] ?? '-' ) . '</td>'
			. '<td>' . esc_html( isset( $x['tilt'] ) && null !== $x['tilt'] ? number_format( $x['tilt'], 1 ) : '-' ) . '</td>'
			. '<td>' . esc_html( ( $r['pred']['marks'][ $bt ] ?? '' ) . ' ' . number_format( 100 * ( $r['pred']['prob'][ $bt ] ?? 0 ) ) . '%' ) . '</td>'
			. '<td class="kt-mark"><b>' . esc_html( $p2['marks'][ $bt ] ?? '' ) . '</b><small' . ( in_array( $bt, $bp2, true ) ? ' class="kt-bv"' : '' ) . '>' . esc_html( number_format( 100 * ( $p2['prob'][ $bt ] ?? 0 ) ) ) . '%</small></td></tr>';
	}
	$out .= '</tbody></table></div>';
	$out .= '<p class="kt-bets kt-bets-simple"><b>堅く行くなら(単勝・複勝)</b>単勝 ◎' . (int) $p2['order'][0] . '号艇 / 複勝 ◎' . (int) $p2['order'][0] . '号艇</p>';
	if ( ! function_exists( 'kt_member_can_see' ) || kt_member_can_see( $r ) ) {
		$out .= '<div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>直前の買い目</th><th>見込み</th><th>オッズ</th><th>期待値</th></tr></thead><tbody>';
		foreach ( $p2['ev'] as $bt => $v ) {
			$out .= '<tr><td><b>' . esc_html( $bt ) . '</b></td><td>' . esc_html( number_format( 100 * $v['prob'], 1 ) ) . '%</td><td>' . esc_html( null !== $v['odds'] ? number_format( $v['odds'], 1 ) . '倍' : '-' ) . '</td><td class="' . ( null !== $v['ev'] && $v['ev'] >= 1 ? 'kt-ev-good' : '' ) . '">' . esc_html( null !== $v['ev'] ? number_format( $v['ev'], 2 ) : '-' ) . '</td></tr>';
		}
		$out .= '</tbody></table></div>';
		if ( ! empty( $p2['value'] ) ) {
			$out .= '<p class="kt-bets"><b>期待値の高い組み合わせ(参考)</b>' . implode( ' / ', array_map( fn( $k, $v ) => esc_html( $k . '(' . number_format( $v['odds'], 1 ) . '倍・期待値' . number_format( $v['ev'], 2 ) . ')' ), array_keys( $p2['value'] ), $p2['value'] ) ) . '</p>';
		}
	} else {
		$out .= kt_member_lock_html();
	}
	$out .= '<p class="kt-note">直前予想は、展示タイムと展示の進入(入ったコースの、その場での強さ)を加えた見込みです。期待値は「的中の見込み×オッズ」です。1.00を超えると、計算上は払戻の見込みが購入額を上回ります。ただし見込みはデータからの推定で、オッズは締切までに変わります。的中や利益を保証するものではありません。</p></section>';
	return $out;
}
