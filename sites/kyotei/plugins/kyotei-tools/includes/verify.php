<?php
/**
 * 結果検証(管理画面: 競艇解析 → 結果検証)
 *
 * 1. レースごとの答え合わせ: ◎○▲△の着順、買い目、外れたときの材料のずれ、進入・スタートの乱れ
 * 2. 期間の集計: 較正(見込み%と実際の1着率)、ブライアスコア、枠・級別ごとの偏り、朝と直前の比較
 * 3. モデルの見直し候補: 十分なレース数(KT_VERIFY_MIN)がたまるまでは判断しない。重みは自動では変えない。
 *
 * 締切後に作った予想・過去分(backfill)は、的中実績と同じく対象外。
 */

defined( 'ABSPATH' ) || exit;

const KT_VERIFY_MIN = 500; // モデルの見直しを考えはじめるレース数

/** ST の文字列(".12" / "F.01" / "L" など)を数値に。フライングはマイナス、読めないものは null */
function kt_st_value( $st ) {
	$st = trim( (string) $st );
	if ( preg_match( '/^(F)?\s*(\d*\.\d+)$/', $st, $m ) ) {
		return ( $m[1] ? -1 : 1 ) * (float) $m[2];
	}
	return null;
}

/** 着順(艇番 => 着 / 事故は文字) */
function kt_result_places( array $result ) {
	$out = array();
	foreach ( $result['order'] ?? array() as $o ) {
		$out[ (int) $o['boat'] ] = $o['place'];
	}
	return $out;
}

/** 枠だけで決めた見込み(比べるための基準) */
function kt_lane_prob( array $boats ) {
	$lane = kt_model()['lane'];
	$p    = array();
	foreach ( $boats as $b ) {
		$p[ $b ] = $lane[ $b ] ?? 0.05;
	}
	$s = array_sum( $p );
	return array_map( fn( $x ) => $x / $s, $p );
}

/** モデルの材料ごとの効き(対数スケール。kt_predict と同じ式を分解したもの) */
function kt_factor_parts( array $entries ) {
	$m     = kt_model();
	$power = array();
	foreach ( $entries as $b => $e ) {
		$loc         = $e['loc_win'] > 0 ? $e['loc_win'] - $e['nat_win'] : 0;
		$power[ $b ] = array(
			'勝率'   => $e['nat_win'],
			'当地成績' => $m['local'] * $loc,
			'モーター' => $m['motor'] * ( $e['motor_2'] - 33 ),
			'級別'   => $m['class'][ $e['class'] ] ?? 0,
		);
	}
	$mean = array();
	foreach ( array( '勝率', '当地成績', 'モーター', '級別' ) as $k ) {
		$mean[ $k ] = array_sum( array_column( $power, $k ) ) / max( 1, count( $power ) );
	}
	$out = array();
	foreach ( $power as $b => $pw ) {
		$out[ $b ] = array( '枠' => log( $m['lane'][ $b ] ?? 0.05 ) );
		foreach ( $pw as $k => $v ) {
			$out[ $b ][ $k ] = $m['k'] * ( $v - $mean[ $k ] );
		}
	}
	return $out;
}

/**
 * 1レースの答え合わせ
 * @param array  $r     kt_decode_row() の行
 * @param string $which 'pred'(朝)/ 'pred2'(直前)
 * @return array|null 結果が出ていない・予想がないときは null
 */
function kt_verify_race( array $r, $which = 'pred' ) {
	$pred   = $r[ $which ] ?? null;
	$settle = $r[ 'pred2' === $which ? 'settle2' : 'settle' ] ?? null;
	$result = $r['result'] ?? null;
	if ( ! $pred || ! $settle || ! $result || empty( $pred['order'] ) || empty( $result['order'] ) ) {
		return null;
	}
	$order  = array_map( 'intval', $pred['order'] );
	$prob   = array();
	foreach ( $pred['prob'] as $b => $p ) {
		$prob[ (int) $b ] = (float) $p;
	}
	$places = kt_result_places( $result );
	$finish = array(); // 1着から順の艇番
	foreach ( $places as $b => $pl ) {
		if ( is_int( $pl ) ) {
			$finish[ $pl ] = $b;
		}
	}
	ksort( $finish );
	$finish = array_values( $finish );
	$winner = $finish[0] ?? 0;
	$top3   = array_slice( $finish, 0, 3 );
	$honmei = $order[0];

	// ブライアスコア(6艇ぶん)
	$brier = 0;
	$base  = 0;
	$lane  = kt_lane_prob( array_keys( $prob ) );
	foreach ( $prob as $b => $p ) {
		$y      = $b === $winner ? 1 : 0;
		$brier += ( $p - $y ) ** 2;
		$base  += ( $lane[ $b ] - $y ) ** 2;
	}

	$v = array(
		'which'       => $which,
		'order'       => $order,
		'prob'        => $prob,
		'finish'      => $finish,
		'places'      => $places,
		'winner'      => $winner,
		'honmei'      => $honmei,
		'honmei_pl'   => $places[ $honmei ] ?? null,
		'marks_top3'  => count( array_intersect( array_slice( $order, 0, 3 ), $top3 ) ),
		'top3_exact'  => array_slice( $order, 0, 3 ) === $top3,
		'nirentan'    => array_slice( $order, 0, 2 ) === array_slice( $finish, 0, 2 ),
		'winner_rank' => $winner ? array_search( $winner, $order, true ) + 1 : null,
		'winner_prob' => $prob[ $winner ] ?? 0,
		'bet_hit'     => ! empty( $settle['bet_hit'] ),
		'cost'        => (int) ( $settle['cost'] ?? 0 ),
		'ret'         => (int) ( $settle['return'] ?? 0 ),
		'simple'      => kt_simple_return( $honmei, $result ),
		'brier'       => $brier,
		'brier_base'  => $base,
		'tenkai'      => kt_tenkai_verify( $r, $which ),
		'notes'       => array(),
		'over'        => array(),
		'under'       => array(),
	);

	// 進入・スタート・事故(展開の事実)
	$st     = array();
	$course = array();
	foreach ( $result['order'] as $o ) {
		$st[ (int) $o['boat'] ]     = kt_st_value( $o['st'] ?? '' );
		$course[ (int) $o['boat'] ] = $o['course'] ?? null;
	}
	foreach ( $places as $b => $pl ) {
		if ( ! is_int( $pl ) ) {
			$v['notes'][] = $b . '号艇が' . ( in_array( $pl, array( 'F', 'L', 'L0', 'L1' ), true ) ? 'フライング・出遅れ' : '事故・欠場など' ) . '(' . $pl . ')';
		}
	}
	$moved = array_filter( $course, fn( $c, $b ) => null !== $c && (int) $c !== $b, ARRAY_FILTER_USE_BOTH );
	if ( $moved ) {
		$v['notes'][] = '進入が枠なりではない(' . implode( '・', array_map( fn( $b ) => $b . '号艇→' . $course[ $b ] . 'コース', array_keys( $moved ) ) ) . ')';
	}
	$sts = array_filter( $st, fn( $x ) => null !== $x && $x >= 0 );
	if ( count( $sts ) >= 4 && isset( $sts[ $honmei ] ) ) {
		$avg = array_sum( $sts ) / count( $sts );
		if ( $sts[ $honmei ] >= $avg + 0.05 ) {
			$v['notes'][] = '◎(' . $honmei . '号艇)のスタートが遅れた(ST ' . number_format( $sts[ $honmei ], 2 ) . '/平均 ' . number_format( $avg, 2 ) . ')';
		}
		if ( $winner && isset( $sts[ $winner ] ) && $sts[ $winner ] === min( $sts ) && $winner !== $honmei ) {
			$v['notes'][] = '1着の' . $winner . '号艇がトップスタート(ST ' . number_format( $sts[ $winner ], 2 ) . ')';
		}
	}
	if ( $winner && $winner !== $honmei && $v['winner_prob'] < 0.10 ) {
		$v['notes'][] = '見込み' . round( 100 * $v['winner_prob'] ) . '%の艇が勝った(波乱)';
	}

	// 材料のずれ(◎が勝てなかったとき、◎と1着艇の差を材料ごとに)
	$entries = $r['program']['entries'] ?? array();
	if ( $winner && $winner !== $honmei && isset( $entries[ $honmei ], $entries[ $winner ] ) ) {
		$parts = kt_factor_parts( $entries );
		foreach ( $parts[ $honmei ] as $k => $x ) {
			$d = $x - ( $parts[ $winner ][ $k ] ?? 0 );
			if ( $d > 0.15 ) {
				$v['over'][ $k ] = $d; // ◎を押し上げたのに、結果につながらなかった材料
			} elseif ( $d < -0.15 ) {
				$v['under'][ $k ] = -$d; // 1着艇が上回っていたのに、届かなかった材料
			}
		}
		arsort( $v['over'] );
		arsort( $v['under'] );
	}
	return $v;
}

/**
 * 期間の集計
 * @return array
 */
function kt_verify_period( $from, $to, $which = 'pred' ) {
	global $wpdb;
	$scol = 'pred2' === $which ? 'settle2' : 'settle';
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . " WHERE {$scol} IS NOT NULL AND race_date BETWEEN %s AND %s", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
	$s    = array(
		'n'      => 0,
		'brier'  => 0,
		'base'   => 0,
		'logl'   => 0,
		'win'    => 0,
		'top2'   => 0,
		'top3'   => 0,
		'marks3' => 0,
		'exact'  => 0,
		'niren'  => 0,
		'hit'    => 0,
		'cost'   => 0,
		'ret'    => 0,
		'tanh'   => 0,
		'tanr'   => 0,
		'fukuh'  => 0,
		'fukur'  => 0,
		'cal'    => array(), // 全艇の見込み: 10%刻み
		'cal1'   => array(), // ◎の見込み: 10%刻み
		'kn'      => 0, // 決まり手が分かるレース
		'khit'    => 0, // いちばん高い決まり手が当たった
		'kbrier'  => 0,
		'kbase'   => 0, // 決まり手の全体の割合だけで予想した場合
		'scen'    => 0, // 本線(◯号艇の◯◯)どおり
		'kact'    => array(), // 決まり手ごと: 予想の合計・実際の回数
		'cn'      => 0, // 進入が分かるレース
		'cok'     => 0, // 想定どおりの進入
		'calnige' => array(), // 逃げの見込み: 10%刻み
		'lane'   => array(),
		'class'  => array(),
	);
	foreach ( (array) $rows as $row ) {
		$r  = kt_decode_row( $row );
		$pd = $r[ $which ] ?? array();
		$st = $r[ $scol ] ?? array();
		if ( empty( $pd['made_at'] ) || ! empty( $pd['backfill'] ) || ! empty( $st['backfill'] ) ) {
			continue;
		}
		$v = kt_verify_race( $r, $which );
		if ( ! $v || ! $v['winner'] ) {
			continue;
		}
		++$s['n'];
		$s['brier']  += $v['brier'];
		$s['base']   += $v['brier_base'];
		$s['logl']   += -log( max( 1e-6, $v['winner_prob'] ) );
		$s['win']    += $v['honmei'] === $v['winner'] ? 1 : 0;
		$s['top2']   += is_int( $v['honmei_pl'] ) && $v['honmei_pl'] <= 2 ? 1 : 0;
		$s['top3']   += is_int( $v['honmei_pl'] ) && $v['honmei_pl'] <= 3 ? 1 : 0;
		$s['marks3'] += $v['marks_top3'];
		$s['exact']  += $v['top3_exact'] ? 1 : 0;
		$s['niren']  += $v['nirentan'] ? 1 : 0;
		$s['hit']    += $v['bet_hit'] ? 1 : 0;
		$s['cost']   += $v['cost'];
		$s['ret']    += $v['ret'];
		$s['tanh']   += $v['simple']['tan_hit'] ? 1 : 0;
		$s['tanr']   += $v['simple']['tan'];
		$s['fukuh']  += $v['simple']['fuku_hit'] ? 1 : 0;
		$s['fukur']  += $v['simple']['fuku'];
		$tk = $v['tenkai'];
		if ( $tk && null !== $tk['course_ok'] ) {
			++$s['cn'];
			$s['cok'] += $tk['course_ok'] ? 1 : 0;
		}
		if ( $tk && '' !== $tk['kima_actual'] ) {
			++$s['kn'];
			$s['khit']   += $tk['kima_hit'] ? 1 : 0;
			$s['scen']   += $tk['scenario_hit'] ? 1 : 0;
			$s['kbrier'] += $tk['kima_brier'];
			$s['kbase']  += kt_kimarite_base_brier( $tk['kima_actual'] );
			foreach ( $tk['tenkai']['kimarite'] as $k => $p ) {
				$s['kact'][ $k ]['n'] = ( $s['kact'][ $k ]['n'] ?? 0 ) + 1;
				$s['kact'][ $k ]['p'] = ( $s['kact'][ $k ]['p'] ?? 0 ) + $p;
				$s['kact'][ $k ]['y'] = ( $s['kact'][ $k ]['y'] ?? 0 ) + ( $k === $tk['kima_actual'] ? 1 : 0 );
			}
			$bin                      = min( 9, (int) floor( $tk['nige'] * 10 ) );
			$s['calnige'][ $bin ]['n'] = ( $s['calnige'][ $bin ]['n'] ?? 0 ) + 1;
			$s['calnige'][ $bin ]['p'] = ( $s['calnige'][ $bin ]['p'] ?? 0 ) + $tk['nige'];
			$s['calnige'][ $bin ]['y'] = ( $s['calnige'][ $bin ]['y'] ?? 0 ) + ( $tk['nige_actual'] ? 1 : 0 );
		}
		foreach ( $v['prob'] as $b => $p ) {
			$y   = $b === $v['winner'] ? 1 : 0;
			$bin = min( 9, (int) floor( $p * 10 ) );
			foreach ( array( 'cal' => $bin, 'lane' => $b ) as $key => $k ) {
				$s[ $key ][ $k ]['n'] = ( $s[ $key ][ $k ]['n'] ?? 0 ) + 1;
				$s[ $key ][ $k ]['p'] = ( $s[ $key ][ $k ]['p'] ?? 0 ) + $p;
				$s[ $key ][ $k ]['y'] = ( $s[ $key ][ $k ]['y'] ?? 0 ) + $y;
			}
			$cls = $r['program']['entries'][ $b ]['class'] ?? '';
			if ( $cls ) {
				$s['class'][ $cls ]['n'] = ( $s['class'][ $cls ]['n'] ?? 0 ) + 1;
				$s['class'][ $cls ]['p'] = ( $s['class'][ $cls ]['p'] ?? 0 ) + $p;
				$s['class'][ $cls ]['y'] = ( $s['class'][ $cls ]['y'] ?? 0 ) + $y;
			}
			if ( $b === $v['honmei'] ) {
				$s['cal1'][ $bin ]['n'] = ( $s['cal1'][ $bin ]['n'] ?? 0 ) + 1;
				$s['cal1'][ $bin ]['p'] = ( $s['cal1'][ $bin ]['p'] ?? 0 ) + $p;
				$s['cal1'][ $bin ]['y'] = ( $s['cal1'][ $bin ]['y'] ?? 0 ) + $y;
			}
		}
	}
	ksort( $s['cal'] );
	ksort( $s['cal1'] );
	ksort( $s['calnige'] );
	ksort( $s['lane'] );
	ksort( $s['class'] );
	return $s;
}

/** 予想の%と実際の割合のずれが、偶然では説明しにくいか(標準誤差の何倍か) */
function kt_bias_z( array $c ) {
	$n = max( 1, $c['n'] );
	$p = $c['p'] / $n;
	$y = $c['y'] / $n;
	$se = sqrt( max( 1e-9, $p * ( 1 - $p ) / $n ) );
	return ( $y - $p ) / $se;
}

/** モデルの見直し候補(十分なデータがあるときだけ) */
function kt_verify_review( array $s ) {
	if ( $s['n'] < KT_VERIFY_MIN ) {
		return array( 'ready' => false, 'items' => array() );
	}
	$items = array();
	foreach ( array( 'lane' => '枠', 'class' => '級別', 'cal' => '見込み', 'kact' => '決まり手', 'calnige' => '逃げの見込み' ) as $key => $label ) {
		foreach ( $s[ $key ] as $k => $c ) {
			if ( $c['n'] < 100 ) {
				continue;
			}
			$z = kt_bias_z( $c );
			if ( abs( $z ) >= 3 ) {
				$name    = 'lane' === $key ? $k . '号艇' : ( in_array( $key, array( 'cal', 'calnige' ), true ) ? ( $k * 10 ) . '〜' . ( $k * 10 + 10 ) . '%' : $k );
				$items[] = sprintf(
					'%s %s: 予想 %.1f%% / 実際 %.1f%%(%s。%d件)',
					$label,
					$name,
					100 * $c['p'] / $c['n'],
					100 * $c['y'] / $c['n'],
					$z > 0 ? '低く見すぎ' : '高く見すぎ',
					$c['n']
				);
			}
		}
	}
	return array( 'ready' => true, 'items' => $items );
}

/* ------------------------------------------------------------------
 * 管理画面
 * ------------------------------------------------------------------ */

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'kyotei-tools', '結果検証', '結果検証', 'manage_options', 'kyotei-verify', 'kt_render_verify' );
	},
	20
);

function kt_vpct( $a, $b, $dec = 1 ) {
	return $b ? number_format( 100 * $a / $b, $dec ) . '%' : '-';
}

function kt_verify_cal_table( array $rows, $head, $binned = false ) {
	$out = '<table class="widefat striped" style="max-width:640px"><thead><tr><th>' . esc_html( $head ) . '</th><th>件数</th><th>予想の平均</th><th>実際の1着率</th><th>ずれ</th></tr></thead><tbody>';
	foreach ( $rows as $k => $c ) {
		$name = $binned ? ( $k * 10 ) . '〜' . ( $k * 10 + 10 ) . '%' : $k;
		$z    = kt_bias_z( $c );
		$flag = $c['n'] >= 100 && abs( $z ) >= 3 ? ( $z > 0 ? ' ▲低く見すぎ' : ' ▼高く見すぎ' ) : '';
		$out .= '<tr><td>' . esc_html( $name ) . '</td><td>' . (int) $c['n'] . '</td><td>' . kt_vpct( $c['p'], $c['n'] ) . '</td><td>' . kt_vpct( $c['y'], $c['n'] ) . '</td><td>' . esc_html( sprintf( '%+.1f', 100 * ( $c['y'] - $c['p'] ) / max( 1, $c['n'] ) ) . 'pt' . $flag ) . '</td></tr>';
	}
	return $out . '</tbody></table>';
}

function kt_verify_period_html( $from, $to ) {
	$out = '';
	$sum = array();
	foreach ( array( 'pred' => '朝の予想', 'pred2' => '直前予想' ) as $w => $label ) {
		$sum[ $w ] = kt_verify_period( $from, $to, $w );
	}
	$out .= '<h2>期間の集計(' . esc_html( $from . ' 〜 ' . $to ) . ')</h2>';
	$out .= '<table class="widefat striped" style="max-width:820px"><thead><tr><th></th><th>朝の予想</th><th>直前予想</th></tr></thead><tbody>';
	$rowsdef = array(
		'レース数'                   => fn( $s ) => number_format( $s['n'] ),
		'ブライアスコア(小さいほど良い)'      => fn( $s ) => $s['n'] ? number_format( $s['brier'] / $s['n'], 4 ) : '-',
		'　枠だけで予想した場合'            => fn( $s ) => $s['n'] ? number_format( $s['base'] / $s['n'], 4 ) : '-',
		'対数損失(小さいほど良い)'         => fn( $s ) => $s['n'] ? number_format( $s['logl'] / $s['n'], 4 ) : '-',
		'◎の1着率'                   => fn( $s ) => kt_vpct( $s['win'], $s['n'] ),
		'◎の2着以内率'                 => fn( $s ) => kt_vpct( $s['top2'], $s['n'] ),
		'◎の3着以内率'                 => fn( $s ) => kt_vpct( $s['top3'], $s['n'] ),
		'◎○▲のうち3着以内に入った数(平均)'   => fn( $s ) => $s['n'] ? number_format( $s['marks3'] / $s['n'], 2 ) . '艇' : '-',
		'着順どおり(◎-○-▲)'           => fn( $s ) => kt_vpct( $s['exact'], $s['n'] ),
		'2連単どおり(◎-○)'            => fn( $s ) => kt_vpct( $s['niren'], $s['n'] ),
		'3連単4点 的中率'               => fn( $s ) => kt_vpct( $s['hit'], $s['n'] ),
		'3連単4点 回収率'               => fn( $s ) => kt_vpct( $s['ret'], $s['cost'] ),
		'単勝◎ 的中率/回収率'             => fn( $s ) => kt_vpct( $s['tanh'], $s['n'] ) . ' / ' . kt_vpct( $s['tanr'], 100 * $s['n'] ),
		'複勝◎ 的中率/回収率'             => fn( $s ) => kt_vpct( $s['fukuh'], $s['n'] ) . ' / ' . kt_vpct( $s['fukur'], 100 * $s['n'] ),
		'展開: 進入が想定どおり'            => fn( $s ) => kt_vpct( $s['cok'], $s['cn'] ) . '(' . number_format( $s['cn'] ) . '件)',
		'展開: いちばん高い決まり手の的中率'     => fn( $s ) => kt_vpct( $s['khit'], $s['kn'] ),
		'展開: 本線(◯号艇の◯◯)どおり'       => fn( $s ) => kt_vpct( $s['scen'], $s['kn'] ),
		'展開: 決まり手のブライア'           => fn( $s ) => $s['kn'] ? number_format( $s['kbrier'] / $s['kn'], 4 ) : '-',
		'　決まり手の全体の割合だけの場合'      => fn( $s ) => $s['kn'] ? number_format( $s['kbase'] / $s['kn'], 4 ) : '-',
	);
	foreach ( $rowsdef as $label => $fn ) {
		$out .= '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $fn( $sum['pred'] ) ) . '</td><td>' . esc_html( $fn( $sum['pred2'] ) ) . '</td></tr>';
	}
	$out .= '</tbody></table>';
	$out .= '<p class="description">ブライアスコアは、6艇それぞれの見込みと結果(1着=1、それ以外=0)の差の二乗の合計。「枠だけで予想した場合」より小さければ、選手やモーターの材料が役に立っています。</p>';

	$s    = $sum['pred'];
	$out .= '<h2>較正(朝の予想)</h2><p>予想の見込みを10%ごとに分けて、実際の1着率と比べます。100件以上あって、ずれが偶然では説明しにくい大きさ(標準誤差の3倍以上)のときに印が付きます。</p>';
	$out .= '<h3>全艇の見込み</h3>' . kt_verify_cal_table( $s['cal'], '見込み', true );
	$out .= '<h3>◎の見込み</h3>' . kt_verify_cal_table( $s['cal1'], '◎の見込み', true );
	$out .= '<h2>偏り(朝の予想)</h2><h3>枠ごと</h3>' . kt_verify_cal_table( array_combine( array_map( fn( $b ) => $b . '号艇', array_keys( $s['lane'] ) ), $s['lane'] ), '枠' );
	$out .= '<h3>級別ごと</h3>' . kt_verify_cal_table( $s['class'], '級別' );
	$out .= '<h2>展開予測(朝の予想)</h2><p>決まり手ごとに、予想した%の平均と実際の割合を比べます。「逃げ」の見込みは10%ごとに分けて較正も見ます。</p>';
	$out .= '<h3>決まり手ごと</h3>' . kt_verify_cal_table( $s['kact'], '決まり手' );
	$out .= '<h3>逃げの見込み</h3>' . kt_verify_cal_table( $s['calnige'], '逃げの見込み', true );

	$rv   = kt_verify_review( $s );
	$out .= '<h2>モデルの見直し候補</h2>';
	if ( ! $rv['ready'] ) {
		$out .= '<p>まだ判断しません(この期間 ' . (int) $s['n'] . ' レース/目安 ' . KT_VERIFY_MIN . ' レース)。少ないレース数でのずれは偶然のことが多いため、重みはこのまま使います。</p>';
	} elseif ( ! $rv['items'] ) {
		$out .= '<p>偶然では説明しにくいずれは見つかりませんでした。重みはこのままで問題ありません。</p>';
	} else {
		$out .= '<p>次のずれが、偶然では説明しにくい大きさで出ています。重みは自動では変えていません。見直すときは、過去データで検証(scripts/kyotei-backtest.php)してから変えてください。</p><ul style="list-style:disc;padding-left:20px">';
		foreach ( $rv['items'] as $it ) {
			$out .= '<li>' . esc_html( $it ) . '</li>';
		}
		$out .= '</ul>';
	}
	return $out . kt_verify_ana_html( $from, $to ) . kt_verify_lanes_html();
}

/** 予想に使っている場ごとの枠の強さ */
function kt_verify_lanes_html() {
	if ( ! function_exists( 'kt_lane_rate' ) ) {
		return '';
	}
	$nat  = kt_lane_national( 'w' );
	$st   = kt_lane_stats();
	$out  = '<h2>予想に使っている場ごとの枠の強さ</h2>';
	$out .= '<p>過去の結果(同梱の ' . esc_html( '2026/10/4〜' . str_replace( '-', '/', substr( KT_LANE_SEED_END, 5 ) ) ) . ' の公式データ+その後に取り込んだ正式な結果)から、場ごとの枠番別の1着率を出し、全国の平均に ' . (int) KT_LANE_K . ' 走ぶん寄せて使っています。毎朝7時の前日分の取り込みのあとに集計し直します。直前予想で展示の進入が分かったときは、同じ方法で出した「コースごと」の値を使います。</p>';
	$out .= '<table class="widefat striped" style="max-width:900px"><thead><tr><th>場</th><th>出走</th>';
	foreach ( range( 1, 6 ) as $b ) {
		$out .= '<th>' . $b . '号艇<br><small>全国 ' . esc_html( number_format( 100 * $nat[ $b ], 1 ) ) . '%</small></th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( kt_venues() as $jcd => $name ) {
		$n    = (int) ( $st[ $jcd ]['w'][1][1] ?? 0 );
		$out .= '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( number_format( $n ) ) . '</td>';
		foreach ( range( 1, 6 ) as $b ) {
			$v    = $st[ $jcd ]['w'][ $b ] ?? array( 0, 0 );
			$out .= '<td>' . esc_html( number_format( 100 * kt_lane_rate( $jcd, $b, 'w' ), 1 ) ) . '%<br><small>実績 ' . esc_html( $v[1] ? number_format( 100 * $v[0] / $v[1], 1 ) . '%' : '-' ) . '</small></td>';
		}
		$out .= '</tr>';
	}
	return $out . '</tbody></table><p class="description">上の段が予想に使う値、下の段がその場の実績そのまま。出走数が少ない場ほど、全国の値に近くなります。</p>';
}

function kt_verify_day_html( $ymd, $which ) {
	$day = kt_get_day( $ymd );
	$out = '<h2>' . esc_html( kt_date_label( $ymd ) ) . 'のレースごとの答え合わせ(' . ( 'pred2' === $which ? '直前予想' : '朝の予想' ) . ')</h2>';
	if ( ! $day ) {
		return $out . '<p>この日のデータはありません。</p>';
	}
	$rows = '';
	$cnt  = array( 'n' => 0, 'win' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0 );
	foreach ( $day as $jcd => $races ) {
		foreach ( $races as $rno => $r ) {
			$pd = $r[ $which ] ?? array();
			if ( empty( $pd['made_at'] ) || ! empty( $pd['backfill'] ) ) {
				continue;
			}
			$v = kt_verify_race( $r, $which );
			if ( ! $v ) {
				continue;
			}
			++$cnt['n'];
			$cnt['win']  += $v['honmei'] === $v['winner'] ? 1 : 0;
			$cnt['hit']  += $v['bet_hit'] ? 1 : 0;
			$cnt['cost'] += $v['cost'];
			$cnt['ret']  += $v['ret'];
			$marks        = array();
			foreach ( array_slice( $v['order'], 0, 4 ) as $i => $b ) {
				$pl      = $v['places'][ $b ] ?? '-';
				$marks[] = array( '◎', '○', '▲', '△' )[ $i ] . $b . '(' . ( is_int( $pl ) ? $pl . '着' : $pl ) . ')';
			}
			$why = array();
			if ( $v['honmei'] !== $v['winner'] ) {
				if ( $v['over'] ) {
					$why[] = '過大: ' . implode( '・', array_keys( $v['over'] ) );
				}
				if ( $v['under'] ) {
					$why[] = '過小: ' . implode( '・', array_keys( $v['under'] ) );
				}
			}
			$why  = array_merge( $v['notes'], $why );
			$tk   = $v['tenkai'];
			$tkt  = $tk && $tk['tenkai']['scenarios'] ? '本線 ' . $tk['tenkai']['scenarios'][0]['boat'] . '号艇の' . $tk['tenkai']['scenarios'][0]['kimarite'] . ' → ' . ( '' !== $tk['kima_actual'] ? $v['winner'] . '号艇の' . $tk['kima_actual'] . ( $tk['scenario_hit'] ? ' ○' : ' ×' ) : '決まり手不明' ) : '-';
			$rows .= '<tr' . ( $v['bet_hit'] ? ' style="background:#eef8ee"' : '' ) . '><td>' . esc_html( kt_venues()[ $jcd ] . $rno . 'R' ) . '</td>'
				. '<td>' . esc_html( implode( ' ', $marks ) ) . '</td>'
				. '<td>' . esc_html( implode( '-', array_slice( $v['finish'], 0, 3 ) ) ) . '</td>'
				. '<td>' . esc_html( $v['winner_rank'] ? $v['winner_rank'] . '番手(' . round( 100 * $v['winner_prob'] ) . '%)' : '-' ) . '</td>'
				. '<td>' . esc_html( $v['bet_hit'] ? '的中 ' . number_format( $v['ret'] ) . '円' : ( $v['ret'] ? '外れ(返還 ' . number_format( $v['ret'] ) . '円)' : '外れ' ) ) . '</td>'
				. '<td>' . esc_html( ( $v['simple']['tan_hit'] ? '単○' : '単×' ) . ' ' . ( $v['simple']['fuku_hit'] ? '複○' : '複×' ) ) . '</td>'
				. '<td>' . esc_html( number_format( $v['brier'], 3 ) ) . '</td>'
				. '<td>' . esc_html( $tkt ) . '</td>'
				. '<td>' . esc_html( implode( '/', $why ) ) . '</td></tr>';
		}
	}
	if ( ! $cnt['n'] ) {
		return $out . '<p>結果が出ているレースはまだありません。</p>';
	}
	$out .= '<p>' . (int) $cnt['n'] . 'レース:◎1着 ' . kt_vpct( $cnt['win'], $cnt['n'] ) . '/3連単4点 的中 ' . kt_vpct( $cnt['hit'], $cnt['n'] ) . '・回収 ' . kt_vpct( $cnt['ret'], $cnt['cost'] ) . '。<b>1日分だけでモデルの良し悪しは判断できません。</b>期間の集計とあわせて見てください。</p>';
	$out .= '<table class="widefat striped"><thead><tr><th>レース</th><th>印と着順</th><th>結果</th><th>1着艇は何番手か</th><th>3連単4点</th><th>単複◎</th><th>ブライア</th><th>展開</th><th>外れた理由の手がかり</th></tr></thead><tbody>' . $rows . '</tbody></table>';
	$out .= '<p class="description">「過大」は◎を押し上げたが結果につながらなかった材料、「過小」は1着艇のほうが上だった材料(モデルの式で、◎と1着艇の差が大きいもの)。進入・スタート・事故は公式の結果の記録から。</p>';
	return $out;
}

function kt_render_verify() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$today = kt_today();
	$get   = fn( $k, $d ) => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $d; // phpcs:ignore WordPress.Security.NonceVerification
	$day   = preg_replace( '/\D/', '', $get( 'day', $today->modify( '-1 day' )->format( 'Y-m-d' ) ) );
	$from  = $get( 'from', $today->modify( '-30 day' )->format( 'Y-m-d' ) );
	$to    = $get( 'to', $today->format( 'Y-m-d' ) );
	$which = 'pred2' === $get( 'which', 'pred' ) ? 'pred2' : 'pred';
	$ok    = fn( $d ) => (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
	@set_time_limit( 120 ); // phpcs:ignore
	echo '<div class="wrap"><h1>結果検証</h1>';
	echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="kyotei-verify">';
	echo '<label>レースごと: <input type="date" name="day" value="' . esc_attr( substr( $day, 0, 4 ) . '-' . substr( $day, 4, 2 ) . '-' . substr( $day, 6, 2 ) ) . '"></label> ';
	echo '<select name="which"><option value="pred"' . selected( $which, 'pred', false ) . '>朝の予想</option><option value="pred2"' . selected( $which, 'pred2', false ) . '>直前予想</option></select> ';
	echo '<label style="margin-left:16px">期間: <input type="date" name="from" value="' . esc_attr( $from ) . '"> 〜 <input type="date" name="to" value="' . esc_attr( $to ) . '"></label> ';
	submit_button( '検証する', 'primary', '', false );
	echo '</form>';
	if ( 8 === strlen( $day ) ) {
		echo kt_verify_day_html( $day, $which ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $ok( $from ) && $ok( $to ) ) {
		echo kt_verify_period_html( $from, $to ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div>';
}
