<?php
/**
 * 展開予測(進入と決まり手)
 *
 * - 進入: 朝の予想は枠なり(1〜6号艇がそのまま1〜6コース)と想定。直前予想は、スタート展示の進入を使う。
 * - 決まり手: 各艇の1着の見込み × 「そのコースから勝つときの決まり手の割合」の合計。
 *   割合は公式の競走成績 約9,100レース(2026年10〜12月・全場)の実績。
 * - 展開のシナリオ: 「何号艇の、どの決まり手」の組み合わせを見込みの高い順に。
 *
 * 予想の材料(勝率・モーターなど)は kt_predict() と同じ。展開予測はその見込みを、
 * レースの形(誰がどう勝つか)に言い換えたもので、別の材料を足しているわけではない。
 */

defined( 'ABSPATH' ) || exit;

/** 決まり手の並び(表示順) */
function kt_kimarite_list() {
	return array( '逃げ', '差し', 'まくり', 'まくり差し', '抜き', '恵まれ' );
}

/** コースごとの、勝つときの決まり手の割合 */
function kt_kimarite_by_course() {
	return apply_filters(
		'kt_kimarite_by_course',
		array(
			1 => array( '逃げ' => 0.957, '抜き' => 0.042, '恵まれ' => 0.001 ),
			2 => array( '差し' => 0.633, 'まくり' => 0.275, '抜き' => 0.072, '恵まれ' => 0.020 ),
			3 => array( 'まくり' => 0.440, 'まくり差し' => 0.360, '差し' => 0.107, '抜き' => 0.082, '恵まれ' => 0.011 ),
			4 => array( 'まくり' => 0.463, 'まくり差し' => 0.261, '差し' => 0.186, '抜き' => 0.078, '恵まれ' => 0.012 ),
			5 => array( 'まくり差し' => 0.606, 'まくり' => 0.224, '抜き' => 0.091, '差し' => 0.060, '恵まれ' => 0.019 ),
			6 => array( 'まくり差し' => 0.460, 'まくり' => 0.270, '差し' => 0.123, '抜き' => 0.104, '恵まれ' => 0.043 ),
		)
	);
}

/** 決まり手の全体の割合(艇を見ずに予想した場合の比較用) */
function kt_kimarite_share() {
	return array( '逃げ' => 0.533, '差し' => 0.124, 'まくり' => 0.160, 'まくり差し' => 0.116, '抜き' => 0.059, '恵まれ' => 0.008 );
}

/** 全体の割合だけで予想した場合の、決まり手のブライアスコア */
function kt_kimarite_base_brier( $actual ) {
	$b = 0;
	foreach ( kt_kimarite_share() as $k => $p ) {
		$b += ( $p - ( $k === $actual ? 1 : 0 ) ) ** 2;
	}
	return $b;
}

/**
 * 展開予測
 * @param array $pred    kt_predict() / kt_predict_prerace() の結果
 * @param array $courses 艇番 => 進入コース(空なら枠なり)
 * @return array{courses: array, source: string, kimarite: array, scenarios: array, nige: float}
 */
function kt_tenkai( array $pred, array $courses = array() ) {
	$table  = kt_kimarite_by_course();
	$source = $courses ? 'exhibit' : 'waku';
	$kima   = array_fill_keys( kt_kimarite_list(), 0.0 );
	$scen   = array();
	foreach ( (array) ( $pred['prob'] ?? array() ) as $b => $p ) {
		$b = (int) $b;
		$c = (int) ( $courses[ $b ] ?? $b );
		foreach ( $table[ $c ] ?? array() as $k => $q ) {
			$kima[ $k ] += $p * $q;
			$scen[]      = array( 'boat' => $b, 'course' => $c, 'kimarite' => $k, 'prob' => $p * $q );
		}
	}
	usort( $scen, fn( $x, $y ) => $y['prob'] <=> $x['prob'] );
	$seen = array(); // 1艇につき、いちばん高い決まり手だけ
	$scen = array_values(
		array_filter(
			$scen,
			function ( $x ) use ( &$seen ) {
				if ( isset( $seen[ $x['boat'] ] ) ) {
					return false;
				}
				return $seen[ $x['boat'] ] = true;
			}
		)
	);
	if ( ! $courses ) {
		foreach ( array_keys( (array) ( $pred['prob'] ?? array() ) ) as $b ) {
			$courses[ (int) $b ] = (int) $b;
		}
	}
	ksort( $courses );
	return array(
		'courses'   => $courses,
		'source'    => $source,
		'kimarite'  => $kima,
		'scenarios' => array_slice( $scen, 0, 4 ),
		'nige'      => $kima['逃げ'],
	);
}

/** 行から展開予測(直前予想があれば展示の進入を使う) */
function kt_tenkai_for( array $r, $which = '' ) {
	$which = $which ? $which : ( ! empty( $r['pred2'] ) ? 'pred2' : 'pred' );
	$pred  = $r[ $which ] ?? null;
	if ( ! $pred || empty( $pred['prob'] ) ) {
		return null;
	}
	$courses = array();
	if ( 'pred2' === $which ) {
		foreach ( (array) ( $pred['before']['boats'] ?? array() ) as $b => $x ) {
			if ( ! empty( $x['course'] ) ) {
				$courses[ (int) $b ] = (int) $x['course'];
			}
		}
		if ( count( $courses ) !== count( $pred['prob'] ) ) {
			$courses = array(); // 展示の進入が読めなかったときは枠なり
		}
	}
	return kt_tenkai( $pred, $courses ) + array( 'which' => $which );
}

/** 展開の文章(例: 本線は1号艇の逃げ(54%)。崩れるなら2号艇の差し(9%)、3号艇のまくり(6%)) */
function kt_tenkai_text( array $t ) {
	$s = $t['scenarios'];
	if ( ! $s ) {
		return '';
	}
	$f    = fn( $x ) => $x['boat'] . '号艇の' . $x['kimarite'] . '(' . round( 100 * $x['prob'] ) . '%)';
	$text = '本線は' . $f( $s[0] ) . '。';
	$rest = array_slice( $s, 1, 2 );
	if ( $rest ) {
		$text .= '崩れるなら' . implode( '、', array_map( $f, $rest ) ) . '。';
	}
	return $text;
}

/** 進入の並び(1コースから) */
function kt_tenkai_courses_text( array $t ) {
	$by = array_flip( $t['courses'] );
	ksort( $by );
	return implode( '', array_map( 'intval', $by ) );
}

/** レースページの「展開予測」 */
function kt_tenkai_html( array $r ) {
	$t = kt_tenkai_for( $r );
	if ( ! $t ) {
		return '';
	}
	$out  = '<section class="kt-section kt-tenkai"><h2 class="kt-h2">展開予測<small>' . ( 'pred2' === $t['which'] ? '直前予想(展示の進入)から' : '朝の予想から' ) . '</small></h2>';
	$out .= '<p class="kt-tenkai-main">' . esc_html( kt_tenkai_text( $t ) ) . '</p>';
	$out .= function_exists( 'kt_chara_tenkai_html' ) ? kt_chara_tenkai_html( $r, $t ) : '';
	$out .= kt_tenkai_anim_html( $r, $t );
	$out .= '<p class="kt-tenkai-course"><b>進入の想定</b>' . esc_html( implode( ' ', str_split( kt_tenkai_courses_text( $t ) ) ) ) . ( 'exhibit' === $t['source'] ? '(スタート展示の進入)' : '(枠なり)' ) . '</p>';
	$out .= '<ul class="kt-kima">';
	foreach ( $t['kimarite'] as $k => $p ) {
		if ( $p < 0.005 ) {
			continue;
		}
		$out .= '<li><span>' . esc_html( $k ) . '</span><i style="width:' . esc_attr( number_format( max( 1, 100 * $p ), 1, '.', '' ) ) . '%"></i><b>' . esc_html( round( 100 * $p ) ) . '%</b></li>';
	}
	$out .= '</ul>';
	$out .= '<p class="kt-note">決まり手の%は、各艇の1着の見込みに「そのコースから勝つときの決まり手の割合」(公式の競走成績 約9,100レースの実績)を掛けて出しています。本番の進入は、展示や本番で変わることがあります。</p>';
	if ( ! empty( $r['result']['kimarite'] ) ) {
		$win = 0;
		foreach ( $r['result']['order'] ?? array() as $o ) {
			if ( 1 === $o['place'] ) {
				$win = (int) $o['boat'];
			}
		}
		$out .= '<p class="kt-tenkai-res"><b>結果</b>' . esc_html( ( $win ? $win . '号艇の' : '' ) . $r['result']['kimarite'] ) . '</p>';
	}
	return $out . '</section>';
}

/**
 * 1レースの展開の答え合わせ
 * @return array|null
 */
function kt_tenkai_verify( array $r, $which = 'pred' ) {
	$t   = kt_tenkai_for( $r, $which );
	$res = $r['result'] ?? null;
	if ( ! $t || ! $res || empty( $res['order'] ) ) {
		return null;
	}
	$actual_course = array();
	$winner        = 0;
	foreach ( $res['order'] as $o ) {
		if ( ! empty( $o['course'] ) ) {
			$actual_course[ (int) $o['boat'] ] = (int) $o['course'];
		}
		if ( 1 === $o['place'] ) {
			$winner = (int) $o['boat'];
		}
	}
	$kima = (string) ( $res['kimarite'] ?? '' );
	$top  = $t['kimarite'];
	arsort( $top );
	$brier = null;
	if ( '' !== $kima ) {
		$brier = 0;
		foreach ( $t['kimarite'] as $k => $p ) {
			$brier += ( $p - ( $k === $kima ? 1 : 0 ) ) ** 2;
		}
	}
	$sc = $t['scenarios'][0] ?? null;
	return array(
		'course_ok'    => count( $actual_course ) === count( $t['courses'] ) ? $actual_course == $t['courses'] : null, // phpcs:ignore Universal.Operators.StrictComparisons
		'kima_actual'  => $kima,
		'kima_top'     => (string) array_key_first( $top ),
		'kima_hit'     => '' !== $kima && array_key_first( $top ) === $kima,
		'kima_prob'    => '' !== $kima ? ( $t['kimarite'][ $kima ] ?? 0 ) : null,
		'kima_brier'   => $brier,
		'nige'         => $t['nige'],
		'nige_actual'  => '逃げ' === $kima,
		'scenario_hit' => $sc && $winner === $sc['boat'] && $kima === $sc['kimarite'],
		'tenkai'       => $t,
	);
}

/**
 * 展開のアニメーション(assets/tenkai.js が描く)のデータ
 * 筋書き: 展開予測の上位3つ+結果が出ていれば実際の決まり手
 */
function kt_tenkai_anim_html( array $r, array $t ) {
	$pred = $r[ $t['which'] ] ?? array();
	$prob = (array) ( $pred['prob'] ?? array() );
	if ( count( $prob ) < 2 || ! $t['scenarios'] ) {
		return '';
	}
	$st = array();
	foreach ( (array) ( $r['pred2']['before']['boats'] ?? array() ) as $b => $x ) {
		$v = function_exists( 'kt_st_value' ) ? kt_st_value( $x['st'] ?? '' ) : null;
		if ( null !== $v ) {
			$st[ (int) $b ] = $v;
		}
	}
	$boats = array();
	foreach ( $t['courses'] as $b => $c ) {
		$boats[] = array( 'b' => (int) $b, 'c' => (int) $c, 'st' => $st[ (int) $b ] ?? null );
	}
	arsort( $prob );
	$order_for = function ( $w ) use ( $prob ) {
		$o = array( (int) $w );
		foreach ( array_keys( $prob ) as $b ) {
			if ( (int) $b !== (int) $w ) {
				$o[] = (int) $b;
			}
		}
		return $o;
	};
	$sc = array();
	foreach ( array_slice( $t['scenarios'], 0, 3 ) as $i => $x ) {
		$pct  = round( 100 * $x['prob'] );
		$sc[] = array(
			'boat'     => (int) $x['boat'],
			'kimarite' => $x['kimarite'],
			'order'    => $order_for( $x['boat'] ),
			'short'    => $x['boat'] . '号艇 ' . $x['kimarite'] . ' ' . $pct . '%',
			'label'    => ( 0 === $i ? '本線' : '崩れるなら' ) . ': ' . $x['boat'] . '号艇の' . $x['kimarite'] . '(見込み' . $pct . '%)',
		);
	}
	$start = 0;
	$res   = $r['result'] ?? null;
	if ( $res && ! empty( $res['kimarite'] ) && ! empty( $res['order'] ) ) {
		$order = array();
		$rc    = array();
		$rst   = array();
		foreach ( $res['order'] as $o ) {
			$b = (int) $o['boat'];
			if ( is_numeric( $o['place'] ) ) {
				$order[] = $b;
			}
			if ( ! empty( $o['course'] ) ) {
				$rc[ $b ] = (int) $o['course'];
			}
			$v = function_exists( 'kt_st_value' ) ? kt_st_value( $o['st'] ?? '' ) : null;
			if ( null !== $v ) {
				$rst[ $b ] = $v;
			}
		}
		foreach ( $order_for( $order[0] ?? 1 ) as $b ) {
			if ( ! in_array( $b, $order, true ) ) {
				$order[] = $b;
			}
		}
		if ( $order ) {
			$sc[]  = array(
				'boat'     => $order[0],
				'kimarite' => $res['kimarite'],
				'order'    => $order,
				'courses'  => count( $rc ) === count( $boats ) ? (object) $rc : null,
				'st'       => $rst ? (object) $rst : null,
				'short'    => '結果 ' . $order[0] . '号艇 ' . $res['kimarite'],
				'label'    => '実際の結果: ' . $order[0] . '号艇の' . $res['kimarite'] . '(進入とSTは本番のもの)',
				'result'   => true,
			);
			$start = count( $sc ) - 1;
		}
	}
	$data = array( 'boats' => $boats, 'scenarios' => $sc, 'start' => $start );
	return '<div class="kt-anim" data-anim="' . esc_attr( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) . '">'
		. '<div class="kt-anim-stage"></div>'
		. '<p class="kt-anim-cap" aria-live="polite"></p>'
		. '<div class="kt-anim-btns"></div>'
		. '<p class="kt-anim-foot"><button type="button" class="kt-anim-again">もう一度再生</button><span>動きはイメージです(決まり手の型に、進入・ST・見込みをあてはめて自動で描いています)。</span></p>'
		. '</div>';
}
