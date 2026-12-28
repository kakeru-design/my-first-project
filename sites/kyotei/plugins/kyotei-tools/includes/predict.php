<?php
/**
 * データ予想
 * 6艇それぞれの1着の見込み(確率)を出す。材料と重みは model2.php(2026年12月に作り直し)。
 * 印: ◎○▲△ / 買い目: 3連単で見込みの高い4点(kt_bets_by_prob)
 * kt_model() は、枠だけの基準(検証の比較用)と全国平均の枠の強さに使う。
 */

defined( 'ABSPATH' ) || exit;

/** モデルの重み(scripts/kyotei-backtest.php で過去データから決める) */
function kt_model() {
	return apply_filters(
		'kt_model',
		array(
			'lane'   => array( 1 => 0.553, 2 => 0.144, 3 => 0.128, 4 => 0.093, 5 => 0.057, 6 => 0.026 ), // 枠番ごとの1着率(2026年10〜12月の全場の実績)
			'k'      => 0.5,  // 選手の力の差をどれだけ効かせるか
			'local'  => 0.3, // 当地勝率と全国勝率の差
			'motor'  => 0.02, // モーター2連対率(33%を基準)
			'class'  => array( 'A1' => 0.5, 'A2' => 0.2, 'B1' => 0.0, 'B2' => -0.3 ),
		)
	);
}

/**
 * 6艇の1着の見込み・印・買い目(モデルは model2.php)
 * @param array  $entries 番組表の6艇(艇番 => 選手)
 * @param string $jcd     場コード(場ごとの枠の強さを使う。kt_lane_rate())
 * @param array  $courses 艇番 => 進入コース(展示の進入。あれば場ごとのコースの強さを使う)
 * @param array  $exhibit 艇番 => 展示タイム(6艇そろっていれば直前予想のモデル)
 * @return array{prob: array<int, float>, marks: array<int, string>, order: int[], conf: float, bets: string[]}
 */
function kt_predict( array $entries, $jcd = '', array $courses = array(), array $exhibit = array() ) {
	if ( ! $entries ) {
		return array( 'prob' => array(), 'marks' => array(), 'order' => array(), 'conf' => 0, 'bets' => array() );
	}
	$score = kt_m2_scores( $entries, $jcd, $courses, $exhibit )['score'];
	$max   = max( $score );
	$sum   = 0;
	foreach ( $score as $b => $s ) {
		$score[ $b ] = exp( $s - $max );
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
	return array(
		'prob'  => $prob,
		'marks' => $marks,
		'order' => $order,
		'conf'  => $prob[ $order[0] ],
		'bets'  => count( $order ) >= 4 ? kt_bets_by_prob( $prob, 4 ) : array(),
		'model' => 2,
	);
}

/** 3連単 ◎-○▲-○▲△ の4点(2026年12月までの買い目の決め方。いまは kt_bets_by_prob) */
function kt_bets( array $order ) {
	if ( count( $order ) < 4 ) {
		return array();
	}
	[ $a, $b, $c, $d ] = $order;
	$bets = array();
	foreach ( array( $b, $c ) as $second ) {
		foreach ( array( $b, $c, $d ) as $third ) {
			if ( $third !== $second ) {
				$bets[] = $a . '-' . $second . '-' . $third;
			}
		}
	}
	return $bets;
}

/**
 * 単勝・複勝(◎を各100円)の払戻。◎が欠場・フライングなどで返還になったときは100円
 * @return array{tan: int, fuku: int, tan_hit: bool, fuku_hit: bool}
 */
function kt_simple_return( $top, array $result ) {
	$out = array( 'tan' => 0, 'fuku' => 0, 'tan_hit' => false, 'fuku_hit' => false );
	if ( ! $top || empty( $result['order'] ) ) {
		return $out;
	}
	foreach ( $result['order'] as $o ) {
		if ( (int) $o['boat'] === (int) $top && ! is_int( $o['place'] ) && in_array( $o['place'], array( 'F', 'L', 'K0', 'K1', 'L0', 'L1' ), true ) ) {
			return array( 'tan' => 100, 'fuku' => 100, 'tan_hit' => false, 'fuku_hit' => false );
		}
	}
	foreach ( array( 'tan' => 'tansho', 'fuku' => 'fukusho' ) as $k => $kind ) {
		foreach ( $result['payouts'][ $kind ] ?? array() as $p ) {
			if ( (string) $p['combo'] === (string) $top ) {
				$out[ $k ]          += (int) $p['yen'];
				$out[ $k . '_hit' ] = true;
			}
		}
	}
	return $out;
}

/**
 * 予想と結果の照合
 * @return array{win_hit: bool, bet_hit: bool, cost: int, return: int}
 */
function kt_settle( array $pred, array $result ) {
	$first = null;
	foreach ( $result['order'] ?? array() as $o ) {
		if ( 1 === $o['place'] ) {
			$first = $o['boat'];
		}
	}
	$ret = 0;
	$hit = false;
	foreach ( $result['payouts']['sanrentan'] ?? array() as $p ) {
		if ( in_array( $p['combo'], $pred['bets'], true ) ) {
			$ret += $p['yen'];
			$hit  = true;
		}
	}
	// 返還(欠場・フライング・出遅れの艇を含む買い目は100円が戻る)
	$ok = array();
	foreach ( $result['order'] ?? array() as $o ) {
		if ( is_int( $o['place'] ) || ! in_array( $o['place'], array( 'F', 'L', 'K0', 'K1', 'L0', 'L1' ), true ) ) {
			$ok[ $o['boat'] ] = true;
		}
	}
	if ( count( $ok ) < 6 ) {
		foreach ( $pred['bets'] as $bet ) {
			foreach ( explode( '-', $bet ) as $b ) {
				if ( empty( $ok[ (int) $b ] ) ) {
					$ret += 100;
					break;
				}
			}
		}
	}
	return array(
		'win_hit' => null !== $first && ( $pred['order'][0] ?? null ) === $first,
		'bet_hit' => $hit,
		'cost'    => 100 * count( $pred['bets'] ),
		'return'  => $ret,
	);
}
