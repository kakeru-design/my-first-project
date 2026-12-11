<?php
/**
 * データ予想
 * 枠番(艇番)ごとの基本の1着率に、選手の勝率・当地成績・級別・モーターの2連対率を足して
 * 6艇それぞれの1着の見込み(確率)を出す。重みは過去約6,300レースで、予想の%と実際の1着率が合うように調整した値。
 * 印: ◎○▲△ / 買い目: 3連単 ◎-○▲-○▲△(4点)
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
 * @param array  $entries 番組表の6艇(艇番 => 選手)
 * @param string $jcd     場コード(あれば、場ごとの枠の強さを使う。kt_lane_rate())
 * @param array  $courses 艇番 => 進入コース(展示の進入。あれば場ごとのコースの強さを使う)
 * @return array{prob: array<int, float>, marks: array<int, string>, order: int[], conf: float, bets: string[]}
 */
function kt_predict( array $entries, $jcd = '', array $courses = array() ) {
	$m = kt_model();
	if ( ! $entries ) {
		return array( 'prob' => array(), 'marks' => array(), 'order' => array(), 'conf' => 0, 'bets' => array() );
	}
	$power = array();
	foreach ( $entries as $b => $e ) {
		$loc         = $e['loc_win'] > 0 ? $e['loc_win'] - $e['nat_win'] : 0;
		$power[ $b ] = $e['nat_win'] + $m['local'] * $loc + $m['motor'] * ( $e['motor_2'] - 33 ) + ( $m['class'][ $e['class'] ] ?? 0 );
	}
	$mean  = array_sum( $power ) / count( $power );
	$score = array();
	foreach ( $power as $b => $p ) {
		if ( '' !== (string) $jcd && function_exists( 'kt_lane_rate' ) ) {
			$lane = isset( $courses[ $b ] ) ? kt_lane_rate( $jcd, $courses[ $b ], 'c' ) : kt_lane_rate( $jcd, $b, 'w' );
		} else {
			$lane = $m['lane'][ $b ] ?? 0.05;
		}
		$score[ $b ] = log( max( 1e-6, $lane ) ) + $m['k'] * ( $p - $mean );
	}
	$max = max( $score );
	$sum = 0;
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
		'bets'  => kt_bets( $order ),
	);
}

/** 3連単 ◎-○▲-○▲△ の4点 */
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
