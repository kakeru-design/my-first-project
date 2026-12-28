<?php
/**
 * データ予想のモデル(2026年12月の作り直し)
 *
 * 6艇それぞれの「強さの点数」= 材料 × 重み の合計 → 6艇で割合にして1着の見込み(多項ロジット)。
 * 重みは公式の番組表・競走成績(2026/10/05〜12/27、約12,400レース)から最尤法で決めた値。
 * 作り方と検証: docs/kyotei/model-2026-12.md / scripts/kyotei-fit/
 *
 * 材料(いずれも締切前に分かるものだけ):
 * - 枠(場ごとの枠番別1着率。直前予想は展示の進入コース別)
 * - 全国勝率・全国2連率・当地勝率と2連率の差・級別・年齢・体重
 * - モーター2連率・ボート2連率
 * - 今節成績(この節のここまでの着順の平均・1着の割合・フライングの有無)
 * - このサイトが記録した成績: 平均ST(枠ごとに効き方が違う)・1着率・3着内率・そのコースでの1着率
 * - 直前予想のみ: 展示タイム(6艇の平均との差)
 *
 * 2026/12/01〜12/27 の4,093レース(学習に使っていない期間)での比較:
 *   朝:   対数損失 1.181→1.162 / ◎の1着率 59.2%→59.8%
 *   直前: 対数損失 1.146→1.134
 *   3連単: 2着・3着を「見込みの0.65乗」で選ぶと4点の的中率 28.7%→30.5%前後
 */

defined( 'ABSPATH' ) || exit;

/** 2着・3着の見込みを計算するときの補正(1着の見込みをこの乗数で平らにする) */
const KT_TRI_LAMBDA = 0.65;

function kt_model2() {
	static $m = null;
	if ( null === $m ) {
		$m = apply_filters( 'kt_model2', kt_model2_weights() );
	}
	return $m;
}

function kt_model2_weights() {
	return array(
		'n'       => 12410,
		'natr'    => array( 1 => 0.5584, 2 => 0.1417, 3 => 0.1261, 4 => 0.09, 5 => 0.0579, 6 => 0.0259 ),
		'morning' => array( 'A1' => 0.159, 'A2' => -0.002, 'B2' => 0.0692, 'age' => -0.1142, 'b2' => 0.0572, 'h_c' => 0.5475, 'h_t3' => -0.2545, 'h_win' => 0.334, 'l2' => 0.0157, 'loc' => 0.0791, 'loglane' => 1.0418, 'm2' => 0.1128, 'm2x' => 0.0277, 'n2' => 0.1411, 'nw_l1' => 0.2747, 'nw_l2' => 0.2798, 'nw_l3' => 0.2822, 'nw_l4' => 0.2859, 'nw_l5' => 0.2935, 'nw_l6' => 0.2895, 's_F' => -0.045, 's_FxL1' => 0.0341, 's_avg' => 0.4192, 's_win' => 0.1452, 'st_l1' => -0.5701, 'st_l2' => -0.2046, 'st_l3' => -0.4023, 'st_l4' => -0.5715, 'st_l5' => -0.5368, 'st_l6' => -0.5025, 'wt' => -0.0047 ),
		'pre'     => array( 'A1' => 0.1421, 'A2' => 0.0139, 'B2' => 0.0544, 'age' => -0.0986, 'b2' => 0.0537, 'ex' => -0.4172, 'h_c' => 0.634, 'h_t3' => -0.2237, 'h_win' => 0.2878, 'l2' => 0.0067, 'loc' => 0.0832, 'loglane' => 0.9591, 'm2' => 0.0889, 'm2x' => 0.018, 'n2' => 0.1097, 'nw_l1' => 0.2886, 'nw_l2' => 0.2814, 'nw_l3' => 0.2857, 'nw_l4' => 0.2834, 'nw_l5' => 0.2815, 'nw_l6' => 0.2842, 's_F' => -0.0634, 's_FxL1' => 0.0048, 's_avg' => 0.362, 's_win' => 0.0729, 'st_l1' => -0.5719, 'st_l2' => -0.2065, 'st_l3' => -0.4607, 'st_l4' => -0.4904, 'st_l5' => -0.6344, 'st_l6' => -0.2203, 'wt' => 0.0295 ),
	);
}

/**
 * 選手の記録(このサイトが取り込んだレースから。kt_racers の集計)
 * @return array{n:int, win:int, t3:int, st:?float, stn:int, c:array<int, array{0:int,1:int}>}
 */
function kt_racer_hist( $toban ) {
	static $all = null;
	if ( null === $all ) {
		$all = get_option( 'kt_racer_hist', null );
		if ( ! is_array( $all ) ) {
			$all = kt_racer_hist_build(); // まだ作っていないとき(初回)だけ、選手の表から作る
			update_option( 'kt_racer_hist', $all, false );
		}
	}
	$h = $all[ (string) $toban ] ?? null;
	if ( ! $h ) {
		return array( 'n' => 0, 'win' => 0, 't3' => 0, 'st' => null, 'stn' => 0, 'c' => array() );
	}
	return array( 'n' => $h[0], 'win' => $h[1], 't3' => $h[2], 'st' => $h[4] ? $h[3] : null, 'stn' => $h[4], 'c' => $h[5] );
}

/**
 * 予想用の選手の記録をまとめる(kt_racers から。毎朝の集計のあとに作り直す)
 * 登録番号 => [出走, 1着, 3着内, 平均ST, STの数, コース => [出走, 1着]]
 */
function kt_racer_hist_build() {
	global $wpdb;
	$out = array();
	if ( ! function_exists( 'kt_racers_table' ) ) {
		return $out;
	}
	$t = kt_racers_table();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) { // phpcs:ignore WordPress.DB
		return $out;
	}
	foreach ( (array) $wpdb->get_results( "SELECT toban, data FROM {$t}", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB
		$d = json_decode( (string) $row['data'], true );
		$h = array( 0, 0, 0, 0.0, 0, array() );
		foreach ( (array) ( $d['course'] ?? array() ) as $c => $k ) {
			$h[0] += (int) ( $k['n'] ?? 0 );
			$h[1] += (int) ( $k['w1'] ?? 0 );
			$h[2] += (int) ( $k['w3'] ?? 0 );
			$h[3] += (float) ( $k['st_sum'] ?? 0 );
			$h[4] += (int) ( $k['st_n'] ?? 0 );
			$h[5][ (int) $c ] = array( (int) ( $k['n'] ?? 0 ), (int) ( $k['w1'] ?? 0 ) );
		}
		$h[3]                          = $h[4] ? round( $h[3] / $h[4], 4 ) : 0;
		$out[ (string) $row['toban'] ] = $h;
	}
	return $out;
}

/**
 * 1艇の材料(scripts/kyotei-fit/fit.py の feats() と同じ定義)
 * @param array    $e    番組表の選手
 * @param int      $b    艇番
 * @param int      $c    コース(朝は艇番)
 * @param float    $lane その場のそのコース(枠)の1着率
 * @param ?float   $exd  展示タイムの6艇平均との差(直前予想のみ)
 */
function kt_m2_feats( array $e, $b, $c, $lane, $exd = null ) {
	$m   = kt_model2();
	$f   = array();
	$f['loglane'] = log( max( 1e-4, $lane ) );
	for ( $k = 1; $k <= 6; $k++ ) {
		$f[ 'nw_l' . $k ] = $c === $k ? (float) $e['nat_win'] : 0.0;
	}
	$f['n2']  = $e['nat_2'] / 10;
	$f['loc'] = $e['loc_win'] > 0 ? $e['loc_win'] - $e['nat_win'] : 0;
	$f['l2']  = $e['loc_win'] > 0 ? ( $e['loc_2'] - $e['nat_2'] ) / 10 : 0;
	$f['m2']  = ( $e['motor_2'] - 33 ) / 10;
	$b2       = (float) ( $e['boat_2'] ?? 0 );
	$f['b2']  = ( $b2 > 0 && $b2 < 100 ) ? ( $b2 - 33 ) / 10 : 0;
	$f['A1']  = 'A1' === $e['class'] ? 1 : 0;
	$f['A2']  = 'A2' === $e['class'] ? 1 : 0;
	$f['B2']  = 'B2' === $e['class'] ? 1 : 0;
	$f['age'] = ( $e['age'] - 35 ) / 10;
	$f['wt']  = ( $e['weight'] - 52 ) / 5;
	// 記録した成績
	$h          = kt_racer_hist( $e['toban'] ?? '' );
	$n          = $h['n'];
	$f['h_win'] = ( $h['win'] + 3 * 0.167 ) / ( $n + 3 ) - 0.167;
	$f['h_t3']  = ( $h['t3'] + 3 * 0.5 ) / ( $n + 3 ) - 0.5;
	$st         = null !== $h['st'] ? $h['st'] : 0.16;
	$sts        = ( $st * $h['stn'] + 0.16 * 5 ) / ( $h['stn'] + 5 ) - 0.16;
	for ( $k = 1; $k <= 6; $k++ ) {
		$f[ 'st_l' . $k ] = $c === $k ? $sts * 10 : 0.0;
	}
	$base       = $m['natr'][ $c ] ?? 0.05;
	$hc         = $h['c'][ $c ] ?? array( 0, 0 );
	$f['h_c']   = ( $hc[1] + 5 * $base ) / ( $hc[0] + 5 ) - $base;
	// 今節成績
	$ser        = (string) ( $e['series'] ?? '' );
	$pl         = array_map( 'intval', str_split( preg_replace( '/[^0-9]/', '', $ser ) ) );
	$pl         = array_filter( $pl );
	$nn         = count( $pl );
	$f['s_avg'] = 3.5 - ( array_sum( $pl ) + 3 * 3.5 ) / ( $nn + 3 );
	$f['s_win'] = ( count( array_filter( $pl, fn( $x ) => 1 === $x ) ) + 2 * 0.167 ) / ( $nn + 2 ) - 0.167;
	$f['s_F']   = false !== strpos( $ser, 'F' ) ? 1 : 0;
	$f['s_FxL1'] = $f['s_F'] && 1 === $c ? 1 : 0;
	$f['m2x']   = 0 === $nn ? $f['m2'] : 0;
	if ( null !== $exd ) {
		$f['ex'] = $exd * 10;
	}
	return $f;
}

/** 材料をまとめた見出し(予想の根拠の表) */
function kt_m2_group( $name ) {
	static $map = array(
		'loglane' => '枠', 'n2' => '勝率', 'age' => '勝率', 'wt' => '勝率', 'loc' => '当地成績', 'l2' => '当地成績',
		'm2' => 'モーター', 'm2x' => 'モーター', 'b2' => 'モーター', 'A1' => '級別', 'A2' => '級別', 'B2' => '級別',
		'h_win' => '記録', 'h_t3' => '記録', 'h_c' => '記録', 's_avg' => '今節', 's_win' => '今節', 's_F' => '今節', 's_FxL1' => '今節', 'ex' => '展示',
	);
	if ( isset( $map[ $name ] ) ) {
		return $map[ $name ];
	}
	return 0 === strpos( $name, 'nw_' ) ? '勝率' : ( 0 === strpos( $name, 'st_' ) ? 'ST' : 'その他' );
}

/**
 * 6艇の点数と、材料のまとまりごとの効き(6艇の平均との差)
 * @param array $entries 艇番 => 選手
 * @param array $courses 艇番 => 進入コース(展示。6艇そろっているときだけ)
 * @param array $exhibit 艇番 => 展示タイム(6艇そろっているときだけ直前のモデルを使う)
 * @return array{score: array<int,float>, parts: array<int, array<string,float>>}
 */
function kt_m2_scores( array $entries, $jcd = '', array $courses = array(), array $exhibit = array() ) {
	$m   = kt_model2();
	$pre = count( $exhibit ) === count( $entries ) && count( $entries ) > 1;
	$w   = $pre ? $m['pre'] : $m['morning'];
	$exm = $pre ? array_sum( $exhibit ) / count( $exhibit ) : null;
	$fs  = array();
	foreach ( $entries as $b => $e ) {
		$b    = (int) $b;
		$c    = isset( $courses[ $b ] ) ? (int) $courses[ $b ] : $b;
		if ( '' !== (string) $jcd && function_exists( 'kt_lane_rate' ) ) {
			$lane = isset( $courses[ $b ] ) ? kt_lane_rate( $jcd, $c, 'c' ) : kt_lane_rate( $jcd, $b, 'w' );
		} else {
			$lane = $m['natr'][ $c ] ?? 0.05;
		}
		$fs[ $b ] = kt_m2_feats( $e, $b, $c, $lane, $pre ? (float) $exhibit[ $b ] - $exm : null );
	}
	$score = array();
	$parts = array();
	foreach ( $fs as $b => $f ) {
		$s = 0.0;
		foreach ( $f as $k => $v ) {
			$x                = ( $w[ $k ] ?? 0 ) * $v;
			$s               += $x;
			$g                = kt_m2_group( $k );
			$parts[ $b ][ $g ] = ( $parts[ $b ][ $g ] ?? 0 ) + $x;
		}
		$score[ $b ] = $s;
	}
	// 効きは6艇の平均との差にする
	$groups = array_keys( reset( $parts ) );
	foreach ( $groups as $g ) {
		$mean = array_sum( array_column( $parts, $g ) ) / count( $parts );
		foreach ( $parts as $b => $p ) {
			$parts[ $b ][ $g ] = $p[ $g ] - $mean;
		}
	}
	return array( 'score' => $score, 'parts' => $parts );
}

/** 3連単 a-b-c の見込み(2着・3着は1着の見込みを KT_TRI_LAMBDA 乗で平らにして選ぶ) */
function kt_tri_prob( array $p, $a, $b, $c ) {
	$q   = array_map( fn( $x ) => max( 0, $x ) ** KT_TRI_LAMBDA, $p );
	$sum = array_sum( $q );
	$qa  = $q[ $a ] ?? 0;
	$qb  = $q[ $b ] ?? 0;
	if ( $sum - $qa <= 0 || $sum - $qa - $qb <= 0 ) {
		return 0;
	}
	return ( $p[ $a ] ?? 0 ) * ( $qb / ( $sum - $qa ) ) * ( ( $q[ $c ] ?? 0 ) / ( $sum - $qa - $qb ) );
}

/** 3連単の見込みが高い順に $n 点 */
function kt_bets_by_prob( array $prob, $n = 4 ) {
	$boats = array_keys( $prob );
	$all   = array();
	foreach ( $boats as $a ) {
		foreach ( $boats as $b ) {
			foreach ( $boats as $c ) {
				if ( $a !== $b && $b !== $c && $a !== $c ) {
					$all[ $a . '-' . $b . '-' . $c ] = kt_tri_prob( $prob, $a, $b, $c );
				}
			}
		}
	}
	arsort( $all );
	return array_slice( array_keys( $all ), 0, $n );
}
