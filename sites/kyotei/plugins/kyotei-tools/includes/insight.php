<?php
/**
 * 予想の読みやすさと検証(競馬の分析サイトを参考にした4つの機能)
 *
 * 1. 勝負度(A〜D): ◎の1着の見込みから、そのレースの「堅さ」をランクで出す。区切りは過去の公式データで確かめた値。
 * 2. 偏差値と強さの内訳: 1着の見込みを、同じレースの中での偏差値(50が平均)に直す。
 *    見込みの材料(枠・勝率・当地・モーター・級別・展示)ごとに、平均より上か下かを「++ / + / − / −−」で見せる。
 * 3. 期待値プラスの候補: 直前予想(締切の約10分前)で、見込み5%以上かつ期待値1.20以上の3連単。今日の一覧と、これまでの成績。
 * 4. 成績の公開: 勝負度別・偏差値帯別・期待値プラスの成績(/record/ に追加)と、優勝戦の予想と結果の一覧(/yusho/)。
 *
 * どれも保存済みの予想と結果から計算するだけで、予想そのもの(kt_predict)は変えない。
 */

defined( 'ABSPATH' ) || exit;

/** 勝負度の区切り(◎の1着の見込みがこれ以上なら、そのランク) */
const KT_GRADE_CUTS = array(
	'A' => 0.70,
	'B' => 0.55,
	'C' => 0.40,
);
/** 偏差値: 50 + 10 ×(その艇の見込みの対数 − レースの平均)÷ この値(全レースの標準的なばらつき) */
const KT_HENSA_SD = 1.2;
/** 期待値プラスの候補とする基準 */
const KT_EV_MIN   = 1.2;
const KT_EV_PROB  = 0.05;

/* ==================================================================
 * 1. 勝負度
 * ================================================================== */

function kt_grade( $pred ) {
	$c = (float) ( $pred['conf'] ?? 0 );
	foreach ( KT_GRADE_CUTS as $g => $cut ) {
		if ( $c >= $cut ) {
			return $g;
		}
	}
	return 'D';
}

function kt_grade_label( $g ) {
	return array(
		'A' => '本命が堅い',
		'B' => 'やや堅い',
		'C' => '混戦気味',
		'D' => '波乱含み',
	)[ $g ] ?? '';
}

function kt_grade_badge( $pred, $with_label = false ) {
	$g = kt_grade( $pred );
	return '<span class="kt-grade kt-grade-' . esc_attr( strtolower( $g ) ) . '" title="勝負度' . esc_attr( $g . ':' . kt_grade_label( $g ) ) . '">' . esc_html( $g ) . '</span>'
		. ( $with_label ? '<span class="kt-grade-label">' . esc_html( kt_grade_label( $g ) ) . '</span>' : '' );
}

/* ==================================================================
 * 2. 偏差値と強さの内訳
 * ================================================================== */

/** @return array<int,int> 艇番 => 偏差値 */
function kt_hensachi( $pred ) {
	$p = (array) ( $pred['prob'] ?? array() );
	if ( count( $p ) < 2 ) {
		return array();
	}
	$l    = array_map( fn( $x ) => log( max( 1e-6, (float) $x ) ), $p );
	$mean = array_sum( $l ) / count( $l );
	$out  = array();
	foreach ( $l as $b => $v ) {
		$out[ (int) $b ] = (int) round( max( 20, min( 85, 50 + 10 * ( $v - $mean ) / KT_HENSA_SD ) ) );
	}
	return $out;
}

/** 内訳の記号(対数スケールの効き → ++ / + / − / −−) */
function kt_factor_sign( $v ) {
	if ( $v >= 0.35 ) {
		return array( '++', 'is-pp' );
	}
	if ( $v >= 0.08 ) {
		return array( '+', 'is-p' );
	}
	if ( $v <= -0.35 ) {
		return array( '−−', 'is-mm' );
	}
	if ( $v <= -0.08 ) {
		return array( '−', 'is-m' );
	}
	return array( '・', 'is-z' );
}

/**
 * 材料ごとの効き(レースの平均との差。kt_predict と同じ式を分解したもの)
 * @return array<int, array<string, float>>
 */
function kt_factors( array $r ) {
	$entries = $r['program']['entries'] ?? array();
	if ( ! $entries || ! function_exists( 'kt_factor_parts' ) ) {
		return array();
	}
	$parts = kt_factor_parts( $entries );
	$jcd   = (string) $r['jcd'];
	// 枠: 場ごとの枠の強さ(直前予想で展示の進入があればコース)
	$courses = array();
	if ( ! empty( $r['pred2']['before'] ) && function_exists( 'kt_exhibit_courses' ) ) {
		$courses = kt_exhibit_courses( $r['pred2']['before'], $entries );
	}
	$lane = array();
	foreach ( $entries as $b => $e ) {
		$lane[ $b ] = function_exists( 'kt_lane_rate' ) ? log( max( 1e-6, isset( $courses[ $b ] ) ? kt_lane_rate( $jcd, $courses[ $b ], 'c' ) : kt_lane_rate( $jcd, $b, 'w' ) ) ) : $parts[ $b ]['枠'];
	}
	$lm = array_sum( $lane ) / max( 1, count( $lane ) );
	// 展示タイム(直前予想のとき)
	$ex = array();
	foreach ( (array) ( $r['pred2']['before']['boats'] ?? array() ) as $b => $x ) {
		if ( isset( $entries[ $b ] ) && ! empty( $x['exhibit'] ) ) {
			$ex[ (int) $b ] = (float) $x['exhibit'];
		}
	}
	$ex_z = array();
	if ( $r['pred2'] && count( $ex ) === count( $entries ) && count( $ex ) > 1 ) {
		$m  = array_sum( $ex ) / count( $ex );
		$sd = sqrt( array_sum( array_map( fn( $v ) => ( $v - $m ) ** 2, $ex ) ) / count( $ex ) );
		foreach ( $ex as $b => $v ) {
			$ex_z[ $b ] = $sd > 0 ? - KT_EXHIBIT_W * ( $v - $m ) / $sd : 0;
		}
	}
	$out = array();
	foreach ( $entries as $b => $e ) {
		$out[ $b ] = array(
			'枠'   => $lane[ $b ] - $lm,
			'勝率'  => $parts[ $b ]['勝率'],
			'当地'  => $parts[ $b ]['当地成績'],
			'モーター' => $parts[ $b ]['モーター'],
			'級別'  => $parts[ $b ]['級別'],
		);
		if ( $ex_z ) {
			$out[ $b ]['展示'] = $ex_z[ $b ] ?? 0;
		}
	}
	return $out;
}

/** レースのページ: 偏差値・内訳・予想の根拠 */
function kt_reason_html( array $r ) {
	$pd = kt_shown_pred( $r );
	$hs = kt_hensachi( $pd );
	$fs = kt_factors( $r );
	if ( ! $hs || ! $fs ) {
		return '';
	}
	$g     = kt_grade( $pd );
	$keys  = array_keys( reset( $fs ) );
	$order = $pd['order'];
	$out   = '<section class="kt-section kt-reason"><h2 class="kt-h2">予想の根拠<small>' . ( $r['pred2'] ? '直前予想' : '朝の予想' ) . 'の偏差値と強さの内訳</small></h2>';
	$out  .= '<p class="kt-reason-grade">勝負度 ' . kt_grade_badge( $pd, true ) . '<span>◎の1着の見込み ' . esc_html( number_format( 100 * $pd['conf'] ) ) . '%</span></p>';
	$out  .= '<div class="kt-table-wrap"><table class="kt-factors"><thead><tr><th>枠</th><th>偏差値</th>';
	foreach ( $keys as $k ) {
		$out .= '<th>' . esc_html( $k ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( $order as $b ) {
		$out .= '<tr><td>' . kt_boat_html( $b ) . '<b class="kt-f-mark">' . esc_html( $pd['marks'][ $b ] ?? '' ) . '</b></td><td class="kt-hensa"><b>' . (int) $hs[ $b ] . '</b><span class="kt-hensa-bar" style="width:' . esc_attr( max( 0, min( 100, ( $hs[ $b ] - 20 ) * 100 / 60 ) ) ) . '%"></span></td>';
		foreach ( $keys as $k ) {
			[ $sign, $cls ] = kt_factor_sign( $fs[ $b ][ $k ] ?? 0 );
			$out           .= '<td class="kt-f ' . $cls . '">' . esc_html( $sign ) . '</td>';
		}
		$out .= '</tr>';
	}
	$out .= '</tbody></table></div>';

	// 文章の根拠(上位2艇の、効いている材料)
	$names = array( '枠' => '枠(コース)の有利', '勝率' => '全国勝率の高さ', '当地' => 'この場での成績の良さ', 'モーター' => 'モーターの良さ', '級別' => '級別の高さ', '展示' => '展示タイムの速さ' );
	$weak  = array( '枠' => '枠(コース)の不利', '勝率' => '全国勝率の低さ', '当地' => 'この場での成績の悪さ', 'モーター' => 'モーターの弱さ', '級別' => '級別の低さ', '展示' => '展示タイムの遅さ' );
	$lines = array();
	foreach ( array_slice( $order, 0, 2 ) as $i => $b ) {
		$f = $fs[ $b ];
		arsort( $f );
		$plus  = array_keys( array_filter( $f, fn( $v ) => $v >= 0.08 ) );
		$minus = array_keys( array_filter( $f, fn( $v ) => $v <= -0.08 ) );
		$name  = $r['program']['entries'][ $b ]['name'] ?? '';
		$s     = ( 0 === $i ? '◎' : '○' ) . $b . '号艇 ' . $name . '(偏差値' . $hs[ $b ] . ')は、';
		$s    .= $plus ? implode( '・', array_map( fn( $k ) => $names[ $k ], array_slice( $plus, 0, 3 ) ) ) . 'が強み' : '目立った強みはないものの平均以上';
		asort( $f );
		$minus = array_keys( array_filter( $f, fn( $v ) => $v <= -0.08 ) ); // 弱い順
		$s    .= $minus ? '。弱みは' . implode( '・', array_map( fn( $k ) => $weak[ $k ], array_slice( $minus, 0, 2 ) ) ) . '。' : '。';
		$lines[] = $s;
	}
	$gap = ( $hs[ $order[0] ] ?? 50 ) - ( $hs[ $order[1] ] ?? 50 );
	$conf    = number_format( 100 * $pd['conf'] );
	if ( 'A' === $g ) {
		$lines[] = '◎の1着の見込みは' . $conf . '%で、データ上は◎が抜けています。';
	} elseif ( 'B' === $g ) {
		$lines[] = '◎の1着の見込みは' . $conf . '%で優勢ですが、2番手以下にもチャンスがあります。';
	} elseif ( $gap >= 8 ) {
		$lines[] = '偏差値では◎が上位ですが、1着の見込みは' . $conf . '%で、ほかの艇が勝つ余地も大きいレースです。';
	} else {
		$lines[] = '◎の1着の見込みは' . $conf . '%で上位の差も小さく、どの艇にもチャンスがある混戦です。';
	}
	$out    .= '<ul class="kt-reason-text">';
	foreach ( $lines as $l ) {
		$out .= '<li>' . esc_html( $l ) . '</li>';
	}
	$out .= '</ul>';
	$out .= '<p class="kt-note">偏差値は、同じレースの6艇の中での1着の見込みの位置です(50が平均。別のレースの偏差値とは比べられません)。内訳は、見込みを計算した材料ごとに、6艇の平均より有利なら「+」、不利なら「−」(大きいほど「++」「−−」)です。勝負度は◎の1着の見込みで分けたランクで、Aほど本命が堅いレースです(<a href="' . esc_url( home_url( '/record/#kt-grade' ) ) . '">勝負度ごとの成績</a>)。</p>';
	return $out . '</section>';
}

/* ==================================================================
 * 3. 期待値プラスの候補
 * ================================================================== */

/** 直前予想の「期待値の高い組み合わせ」のうち、基準を満たすもの */
function kt_ev_picks_of( array $r ) {
	$out = array();
	foreach ( (array) ( $r['pred2']['value'] ?? array() ) as $combo => $v ) {
		if ( ( $v['ev'] ?? 0 ) >= KT_EV_MIN && ( $v['prob'] ?? 0 ) >= KT_EV_PROB ) {
			$out[ $combo ] = $v;
		}
	}
	return $out;
}

/** トップ: 今日の期待値プラスの候補 */
function kt_ev_box_html( array $all ) {
	$venues = kt_venues();
	$items  = array();
	foreach ( $all as $r ) {
		foreach ( kt_ev_picks_of( $r ) as $combo => $v ) {
			$items[] = array( $r, $combo, $v );
		}
	}
	$now = time();
	usort(
		$items,
		function ( $a, $b ) use ( $now ) {
			$ua = ! $a[0]['result'] && kt_deadline_ts( $a[0] ) > $now;
			$ub = ! $b[0]['result'] && kt_deadline_ts( $b[0] ) > $now;
			return array( $ub, $ua ? -kt_deadline_ts( $b[0] ) : kt_deadline_ts( $b[0] ) ) <=> array( $ua, $ua ? -kt_deadline_ts( $a[0] ) : kt_deadline_ts( $a[0] ) );
		}
	);
	$st  = kt_insight_record()['ev30'];
	$out = '<section class="kt-section kt-ev-box"><h2 class="kt-h2">期待値プラスの候補<small>直前予想で 見込み' . (int) ( 100 * KT_EV_PROB ) . '%以上 × 期待値' . esc_html( number_format( KT_EV_MIN, 2 ) ) . '以上の3連単</small></h2>';
	if ( $st['n'] ) {
		$out .= '<p class="kt-ev-sum">直近30日の成績: ' . number_format( $st['n'] ) . '点 / 的中率 <b>' . esc_html( kt_pct( $st['hit'], $st['n'] ) ) . '</b> / 回収率 <b>' . esc_html( kt_pct( $st['ret'], 100 * $st['n'] ) ) . '</b>(各100円)</p>';
	}
	if ( ! $items ) {
		$out .= '<p class="kt-lead">今日はまだ候補がありません。各レースの締切の約10分前(展示航走のあと)にオッズを読み取り、基準を満たした買い目をここに出します。</p>';
	} else {
		$out .= '<ul class="kt-ev-list">';
		foreach ( array_slice( $items, 0, 8 ) as $i => [ $r, $combo, $v ] ) {
			if ( 3 === $i ) {
				$out .= '</ul><details class="kt-ev-more"><summary>ほかの候補(' . ( min( 8, count( $items ) ) - 3 ) . '件)</summary><ul class="kt-ev-list">';
			}
			[ $win, $yen ] = $r['result'] ? kt_trifecta( $r['result'] ) : array( '', 0 );
			$res           = $r['result'] ? ( $win === $combo ? '<span class="kt-ev-res is-hit">的中 ' . esc_html( number_format( $yen ) ) . '円</span>' : '<span class="kt-ev-res">不的中(' . esc_html( $win ) . ')</span>' ) : '<span class="kt-ev-res is-wait">締切 ' . esc_html( $r['program']['deadline'] ) . '</span>';
			$out          .= '<li><a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ) ) . '"><span class="kt-ev-race">' . esc_html( $venues[ $r['jcd'] ] . ' ' . $r['rno'] . 'R' ) . '</span>'
				. '<b class="kt-ev-combo">' . esc_html( $combo ) . '</b>'
				. '<span class="kt-ev-nums"><span>' . esc_html( number_format( $v['odds'], 1 ) ) . '倍</span><span>見込み' . esc_html( number_format( 100 * $v['prob'], 1 ) ) . '%</span><span class="kt-ev-val">期待値' . esc_html( number_format( $v['ev'], 2 ) ) . '</span></span>'
				. $res . '</a></li>';
		}
		$out .= count( $items ) > 3 ? '</ul></details>' : '</ul>';
	}
	$out .= '<p class="kt-note">期待値=見込み×締切約10分前のオッズ。オッズは締切まで変わります。利益を保証するものではありません。<a href="' . esc_url( home_url( '/record/#kt-ev' ) ) . '">これまでの成績 ›</a></p>';
	return $out . '</section>';
}

/* ==================================================================
 * 4. 成績の集計(1時間ごとに計算し直す)
 * ================================================================== */

function kt_insight_record() {
	$cached = get_transient( 'kt_insight_rec' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$from30 = kt_today()->modify( '-30 day' )->format( 'Y-m-d' );
	$blank  = fn() => array( 'n' => 0, 'win' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0, 'tan' => 0 );
	$out    = array(
		'grade'  => array( 'pred' => array(), 'pred2' => array() ),
		'hensa'  => array(),
		'ev'     => array( 'n' => 0, 'hit' => 0, 'ret' => 0, 'races' => 0 ),
		'ev30'   => array( 'n' => 0, 'hit' => 0, 'ret' => 0, 'races' => 0 ),
		'made'   => time(),
	);
	foreach ( array( 'A', 'B', 'C', 'D' ) as $g ) {
		$out['grade']['pred'][ $g ]  = $blank();
		$out['grade']['pred2'][ $g ] = $blank();
	}
	foreach ( array( '70以上', '60〜69', '50〜59', '40〜49', '39以下' ) as $band ) {
		$out['hensa'][ $band ] = array( 'n' => 0, 'win' => 0, 'top2' => 0 );
	}
	for ( $off = 0; ; $off += 2000 ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT race_date, pred, result, settle, pred2, settle2 FROM ' . kt_table() . ' WHERE settle IS NOT NULL ORDER BY race_key LIMIT %d, 2000', $off ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			break;
		}
		foreach ( $rows as $row ) {
			$res = json_decode( (string) $row['result'], true );
			if ( ! is_array( $res ) || empty( $res['order'] ) ) {
				continue;
			}
			foreach ( array( 'pred' => 'settle', 'pred2' => 'settle2' ) as $pc => $sc ) {
				$pd = json_decode( (string) $row[ $pc ], true );
				$s  = json_decode( (string) $row[ $sc ], true );
				if ( ! is_array( $pd ) || ! is_array( $s ) || ! empty( $pd['backfill'] ) || ! empty( $s['backfill'] ) || empty( $pd['made_at'] ) ) {
					continue; // 締切後に作った予想は数えない(的中実績と同じ基準)
				}
				$g  = kt_grade( $pd );
				$t  = &$out['grade'][ $pc ][ $g ];
				$sr = kt_simple_return( $pd['order'][0] ?? 0, $res );
				++$t['n'];
				$t['win']  += ! empty( $s['win_hit'] ) ? 1 : 0;
				$t['hit']  += ! empty( $s['bet_hit'] ) ? 1 : 0;
				$t['cost'] += (int) $s['cost'];
				$t['ret']  += (int) $s['return'];
				$t['tan']  += $sr['tan'];
				unset( $t );
				if ( 'pred' === $pc ) {
					$places = kt_result_places( $res );
					foreach ( kt_hensachi( $pd ) as $b => $h ) {
						$band = $h >= 70 ? '70以上' : ( $h >= 60 ? '60〜69' : ( $h >= 50 ? '50〜59' : ( $h >= 40 ? '40〜49' : '39以下' ) ) );
						$pl   = $places[ $b ] ?? null;
						++$out['hensa'][ $band ]['n'];
						$out['hensa'][ $band ]['win']  += 1 === $pl ? 1 : 0;
						$out['hensa'][ $band ]['top2'] += ( 1 === $pl || 2 === $pl ) ? 1 : 0;
					}
				}
			}
			// 期待値プラスの候補(直前予想)
			$pd2 = json_decode( (string) $row['pred2'], true );
			if ( is_array( $pd2 ) && ! empty( $pd2['made_at'] ) ) {
				$picks = kt_ev_picks_of( array( 'pred2' => $pd2 ) );
				if ( $picks ) {
					[ $win, $yen ] = kt_trifecta( $res );
					foreach ( array( 'ev', 'ev30' ) as $k ) {
						if ( 'ev30' === $k && $row['race_date'] < $from30 ) {
							continue;
						}
						++$out[ $k ]['races'];
						foreach ( array_keys( $picks ) as $combo ) {
							++$out[ $k ]['n'];
							if ( (string) $combo === (string) $win ) {
								++$out[ $k ]['hit'];
								$out[ $k ]['ret'] += (int) $yen;
							}
						}
					}
				}
			}
		}
	}
	set_transient( 'kt_insight_rec', $out, HOUR_IN_SECONDS );
	return $out;
}

/** /record/ に足す成績(勝負度別・偏差値帯別・期待値プラス) */
function kt_insight_record_html() {
	$rec = kt_insight_record();
	$out = '<section class="kt-section" id="kt-grade"><h2 class="kt-h2">勝負度ごとの成績<small>◎の1着の見込みで分けたランク</small></h2>';
	$out .= '<p class="kt-lead">勝負度は、◎の1着の見込みが' . (int) ( 100 * KT_GRADE_CUTS['A'] ) . '%以上ならA、' . (int) ( 100 * KT_GRADE_CUTS['B'] ) . '%以上ならB、' . (int) ( 100 * KT_GRADE_CUTS['C'] ) . '%以上ならC、それ未満はDです。Aほど本命が堅く、Dほど波乱の余地があるレースです。</p>';
	foreach ( array( 'pred' => '朝の予想', 'pred2' => '直前予想' ) as $pc => $label ) {
		$rows = $rec['grade'][ $pc ];
		if ( ! array_sum( array_column( $rows, 'n' ) ) ) {
			continue;
		}
		$out .= '<div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>' . esc_html( $label ) . '</th><th>レース</th><th>◎1着率</th><th>単勝回収率</th><th>3連単的中率</th><th>3連単回収率</th></tr></thead><tbody>';
		foreach ( $rows as $g => $t ) {
			$out .= '<tr><th>' . kt_grade_badge( array( 'conf' => 'A' === $g ? 1 : ( 'B' === $g ? KT_GRADE_CUTS['B'] : ( 'C' === $g ? KT_GRADE_CUTS['C'] : 0 ) ) ) ) . '</th><td>' . number_format( $t['n'] ) . '</td><td>' . esc_html( kt_pct( $t['win'], $t['n'] ) ) . '</td><td>' . esc_html( kt_pct( $t['tan'], 100 * $t['n'] ) ) . '</td><td>' . esc_html( kt_pct( $t['hit'], $t['n'] ) ) . '</td><td>' . esc_html( kt_pct( $t['ret'], $t['cost'] ) ) . '</td></tr>';
		}
		$out .= '</tbody></table></div>';
	}
	$out .= '</section>';

	$hn = array_sum( array_column( $rec['hensa'], 'n' ) );
	if ( $hn ) {
		$out .= '<section class="kt-section" id="kt-hensa"><h2 class="kt-h2">偏差値帯ごとの成績<small>朝の予想・全艇</small></h2><div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>偏差値</th><th>艇の数</th><th>1着率</th><th>2着以内率</th></tr></thead><tbody>';
		foreach ( $rec['hensa'] as $band => $t ) {
			$out .= '<tr><th>' . esc_html( $band ) . '</th><td>' . number_format( $t['n'] ) . '</td><td>' . esc_html( kt_pct( $t['win'], $t['n'] ) ) . '</td><td>' . esc_html( kt_pct( $t['top2'], $t['n'] ) ) . '</td></tr>';
		}
		$out .= '</tbody></table></div><p class="kt-note">偏差値が高い艇ほど1着になりやすいかを確かめるための表です。偏差値は同じレースの中での位置なので、レースごとの強さの差は含みません。</p></section>';
	}

	$out .= '<section class="kt-section" id="kt-ev"><h2 class="kt-h2">期待値プラスの候補の成績<small>見込み' . (int) ( 100 * KT_EV_PROB ) . '%以上 × 期待値' . esc_html( number_format( KT_EV_MIN, 2 ) ) . '以上の3連単を各100円</small></h2>';
	if ( $rec['ev']['n'] ) {
		$line = fn( $label, $t ) => '<tr><th>' . esc_html( $label ) . '</th><td>' . number_format( $t['races'] ) . '</td><td>' . number_format( $t['n'] ) . '</td><td>' . esc_html( kt_pct( $t['hit'], $t['n'] ) ) . '</td><td><b>' . esc_html( kt_pct( $t['ret'], 100 * $t['n'] ) ) . '</b></td></tr>';
		$out .= '<div class="kt-table-wrap"><table class="kt-months"><thead><tr><th></th><th>レース</th><th>点数</th><th>的中率</th><th>回収率</th></tr></thead><tbody>' . $line( '直近30日', $rec['ev30'] ) . $line( '全期間', $rec['ev'] ) . '</tbody></table></div>';
	} else {
		$out .= '<p class="kt-lead">集計中です。直前予想ができたレースが終わるたびに増えていきます。</p>';
	}
	$out .= '<p class="kt-note">期待値は締切の約10分前のオッズで計算しており、最終オッズとは異なります。過去の成績で、これからの成績を保証するものではありません。</p></section>';
	$out .= '<p class="kt-more"><a href="' . esc_url( home_url( '/yusho/' ) ) . '">優勝戦の予想と結果の一覧 ›</a></p>';
	return $out;
}

/* ==================================================================
 * 4. 優勝戦の予想と結果の一覧(/yusho/)
 * ================================================================== */

function kt_is_yusho( array $r ) {
	return false !== mb_strpos( (string) ( $r['program']['name'] ?? '' ), '優勝戦' ) && false === mb_strpos( (string) $r['program']['name'], '準優勝戦' );
}

/**
 * 優勝戦のレース(新しい順)
 * 番組表はJSON(日本語はエスケープ済み)で保存しているので、9R以降の行を読んでレース名で選ぶ。見つけたレースのキーは6時間覚えておく。
 */
function kt_yusho_races( $limit = 300 ) {
	global $wpdb;
	$keys = get_transient( 'kt_yusho_keys' );
	if ( ! is_array( $keys ) ) {
		$keys = array();
		for ( $off = 0; count( $keys ) < 1000; $off += 3000 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT race_key, program FROM ' . kt_table() . ' WHERE rno >= 9 ORDER BY race_date DESC, jcd LIMIT %d, 3000', $off ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$p = json_decode( (string) $row['program'], true );
				if ( is_array( $p ) && kt_is_yusho( array( 'program' => $p ) ) ) {
					$keys[] = $row['race_key'];
				}
			}
		}
		set_transient( 'kt_yusho_keys', $keys, 6 * HOUR_IN_SECONDS );
	}
	$keys = array_slice( $keys, 0, $limit );
	if ( ! $keys ) {
		return array();
	}
	$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . " WHERE race_key IN ($in) ORDER BY race_date DESC, jcd", ...$keys ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return array_map( 'kt_decode_row', $rows );
}

add_action(
	'init',
	function () {
		add_rewrite_rule( '^yusho/?$', 'index.php?kt_view=yusho', 'top' );
	},
	9 // pages.php の書き換えルールの作り直し(優先度10)より先に登録する
);
add_filter( 'kt_view_resolve', fn( $x, $view ) => 'yusho' === $view ? array( 'view' => 'yusho' ) : $x, 10, 2 );
add_filter( 'kt_view_url', fn( $u, $v ) => 'yusho' === $v['view'] ? home_url( '/yusho/' ) : $u, 10, 2 );
add_filter(
	'kt_view_meta',
	function ( $m, $v ) {
		if ( 'yusho' !== $v['view'] ) {
			return $m;
		}
		return array(
			'title' => '競艇 優勝戦の予想と結果一覧|全国の優勝戦をデータ予想・的中を全公開',
			'desc'  => '全国24場の優勝戦(各開催の最終日の決勝)のデータ予想と結果の一覧です。本命・勝負度・3連単の配当と、予想が当たったかどうかを外れも含めてすべて公開しています。',
			'crumb' => array( array( '', '優勝戦の予想と結果' ) ),
		);
	},
	10,
	2
);
add_filter(
	'kt_view_html',
	function ( $h, $v ) {
		return 'yusho' === $v['view'] ? kt_yusho_html() : $h;
	},
	10,
	2
);
add_filter(
	'kt_sitemap_urls',
	function ( $urls ) {
		$urls[] = home_url( '/yusho/' );
		foreach ( kt_yusho_races( 200 ) as $r ) {
			$urls[] = kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ); // 優勝戦のページは古くてもサイトマップに残す
		}
		return $urls;
	}
);

function kt_yusho_html() {
	$venues = kt_venues();
	$races  = kt_yusho_races();
	$out    = '<article class="kt-yusho"><h1 class="kt-title">優勝戦の予想と結果<small>全国24場・各開催の最終日の決勝</small></h1>';
	$out   .= '<p class="kt-lead">各開催の優勝戦について、締切前に保存したデータ予想(本命◎・勝負度・3連単の買い目)と結果を一覧にしています。外れたレースも含めてすべて載せています。レースを押すと、出走表・予想の根拠・展開予測・払戻金を見られます。</p>';
	if ( ! $races ) {
		return $out . '<p class="kt-notice">まだ優勝戦のデータがありません。開催の最終日が来ると、自動で増えていきます。</p></article>';
	}
	$n   = 0;
	$win = 0;
	$hit = 0;
	foreach ( $races as $r ) {
		$s = kt_shown_settle( $r );
		if ( ! empty( $s ) && empty( $s['backfill'] ) && ! empty( kt_shown_pred( $r )['made_at'] ) ) {
			++$n;
			$win += ! empty( $s['win_hit'] ) ? 1 : 0;
			$hit += ! empty( $s['bet_hit'] ) ? 1 : 0;
		}
	}
	if ( $n ) {
		$out .= '<dl class="kt-stats"><div><dt>優勝戦の数</dt><dd>' . number_format( $n ) . '</dd></div><div><dt>本命◎の優勝率</dt><dd>' . esc_html( kt_pct( $win, $n ) ) . '</dd></div><div><dt>3連単4点の的中率</dt><dd>' . esc_html( kt_pct( $hit, $n ) ) . '</dd></div></dl>';
	}
	$month = '';
	foreach ( $races as $r ) {
		$m = substr( $r['ymd'], 0, 4 ) . '年' . (int) substr( $r['ymd'], 4, 2 ) . '月';
		if ( $m !== $month ) {
			$out  .= ( $month ? '</ul>' : '' ) . '<h2 class="kt-h2">' . esc_html( $m ) . '</h2><ul class="kt-yusho-list">';
			$month = $m;
		}
		$pd             = kt_shown_pred( $r );
		$top            = $pd['order'][0];
		[ $combo, $yen ] = $r['result'] ? kt_trifecta( $r['result'] ) : array( '', 0 );
		$s              = kt_shown_settle( $r );
		$winner         = $r['result'] ? kt_winner( $r['result'] ) : 0;
		$wname          = $winner ? ( $r['program']['entries'][ $winner ]['name'] ?? '' ) : '';
		$out           .= '<li><a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ) ) . '">'
			. '<span class="kt-yusho-head"><b>' . esc_html( $venues[ $r['jcd'] ] ) . '</b><span>' . esc_html( kt_date_label( $r['ymd'] ) ) . '</span>' . kt_grade_badge( $pd ) . '</span>'
			. '<span class="kt-yusho-event">' . esc_html( $r['program']['event'] ) . '</span>'
			. '<span class="kt-yusho-pick">◎' . kt_boat_html( $top ) . ' ' . esc_html( $r['program']['entries'][ $top ]['name'] ?? '' ) . '</span>'
			. ( $r['result']
				? '<span class="kt-yusho-res ' . ( ! empty( $s['bet_hit'] ) ? 'is-hit' : '' ) . '">優勝 ' . kt_boat_html( $winner ) . ' ' . esc_html( $wname ) . ' / 3連単 ' . esc_html( $combo ) . ' ' . esc_html( number_format( $yen ) ) . '円' . ( ! empty( $s['bet_hit'] ) ? ' 的中' : '' ) . '</span>'
				: '<span class="kt-yusho-res is-wait">締切 ' . esc_html( $r['program']['deadline'] ) . '</span>' )
			. '</a></li>';
	}
	$out .= '</ul><p class="kt-note">予想はデータにもとづく目安で、的中や利益を保証するものではありません。舟券の購入は20歳以上の方に限られます。</p>';
	return $out . '</article>';
}
