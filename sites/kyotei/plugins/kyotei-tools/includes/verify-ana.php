<?php
/**
 * 結果検証: 大穴候補の分析
 *
 * 大穴候補(1号艇の見込みが30%未満で、◎が1号艇以外。トップページと同じ条件)のレースを、
 * - 予想の時点で分かる条件(◎の枠・級別、◎と○の差など)ごとの的中率・回収率
 * - レースで起きたこと(1号艇の着順、スタート、決まり手など)ごとの的中率
 * - 当たったレースの一覧(何が起きて当たったか)
 * に分けて集計する。条件を変えるかどうかの目安は、ほかの見直しと同じ
 * (両方の側に100件以上あり、差が標準誤差の3倍以上)。条件は自動では変えない。
 */

defined( 'ABSPATH' ) || exit;

/** 大穴候補か(トップページの条件と同じ) */
function kt_is_ana( array $pred ) {
	return ( $pred['prob'][1] ?? 1 ) < 0.30 && 1 !== (int) ( $pred['order'][0] ?? 1 );
}

/**
 * 1レースの要因
 * @return array{pre: array<string,string>, post: array<string,string>}|null
 */
function kt_ana_factors( array $r ) {
	$p   = $r['pred'] ?? null;
	$res = $r['result'] ?? null;
	$e   = $r['program']['entries'] ?? array();
	if ( ! $p || ! $res || empty( $res['order'] ) || empty( $p['order'] ) || ! isset( $e[1] ) ) {
		return null;
	}
	$h   = (int) $p['order'][0];
	$gap = $p['prob'][ $h ] - ( $p['prob'][ (int) ( $p['order'][1] ?? 0 ) ] ?? 0 );
	$m2  = (float) ( $e[ $h ]['motor_2'] ?? 0 );
	$wm  = (int) ( $res['wind']['m'] ?? 0 );
	$wv  = (int) ( $res['wave'] ?? 0 );
	$pre = array(
		'◎の枠'       => $h . '号艇',
		'◎の級別'      => (string) ( $e[ $h ]['class'] ?? '' ),
		'1号艇の級別'    => (string) ( $e[1]['class'] ?? '' ),
		'◎の見込み'     => $p['conf'] < 0.30 ? '30%未満' : ( $p['conf'] < 0.40 ? '30〜40%' : '40%以上' ),
		'◎と○の見込みの差' => $gap < 0.05 ? '5pt未満' : ( $gap < 0.15 ? '5〜15pt' : '15pt以上' ),
		'◎のモーター2連率' => $m2 < 30 ? '30%未満' : ( $m2 < 40 ? '30〜40%' : '40%以上' ),
		'1号艇の見込み'   => $p['prob'][1] < 0.20 ? '20%未満' : '20〜30%',
		'風速'         => $wm <= 2 ? '2m以下' : ( $wm <= 4 ? '3〜4m' : '5m以上' ),
		'波高'         => $wv <= 2 ? '2cm以下' : ( $wv <= 5 ? '3〜5cm' : '6cm以上' ),
	);

	$st     = array();
	$places = array();
	$moved  = false;
	$win    = 0;
	foreach ( $res['order'] as $o ) {
		$b            = (int) $o['boat'];
		$places[ $b ] = $o['place'];
		$st[ $b ]     = kt_st_value( $o['st'] ?? '' );
		$win          = 1 === $o['place'] ? $b : $win;
		$moved        = $moved || ( ! empty( $o['course'] ) && (int) $o['course'] !== $b );
	}
	$sts = array_filter( $st, fn( $x ) => null !== $x && $x >= 0 );
	$avg = $sts ? array_sum( $sts ) / count( $sts ) : 0;
	$p1  = $places[1] ?? null;
	$s1  = $st[1] ?? null;
	$sh  = $st[ $h ] ?? null;
	$post = array(
		'1着の艇'      => $win === $h ? '◎' : ( 1 === $win ? '1号艇' : 'その他の艇' ),
		'1号艇の着順'    => is_int( $p1 ) ? ( $p1 <= 3 ? $p1 . '着' : '4着以下' ) : '事故・欠場など',
		'1号艇のスタート'  => null === $s1 || ! $sts ? '不明' : ( $s1 >= $avg + 0.05 ? '平均より0.05以上遅い' : ( $s1 <= $avg - 0.03 ? '平均より速い' : '平均並み' ) ),
		'◎のスタート'    => null === $sh || ! $sts ? '不明' : ( $sh <= min( $sts ) ? 'トップスタート' : ( $sh <= $avg ? '平均より速い' : '平均より遅い' ) ),
		'進入'         => $moved ? '枠なりでない' : '枠なり',
		'1着の決まり手'   => '' !== (string) ( $res['kimarite'] ?? '' ) ? (string) $res['kimarite'] : '不明',
	);
	return array( 'pre' => $pre, 'post' => $post );
}

/** 期間の集計 */
function kt_verify_ana( $from, $to ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . ' WHERE settle IS NOT NULL AND race_date BETWEEN %s AND %s ORDER BY race_key DESC', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
	$s    = array( 'n' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0, 'pre' => array(), 'post' => array(), 'hits' => array() );
	foreach ( (array) $rows as $row ) {
		$r = kt_decode_row( $row );
		if ( empty( $r['pred'] ) || empty( $r['settle'] ) || ! kt_is_ana( $r['pred'] ) ) {
			continue;
		}
		$f = kt_ana_factors( $r );
		if ( ! $f ) {
			continue;
		}
		$hit  = ! empty( $r['settle']['bet_hit'] );
		$cost = (int) ( $r['settle']['cost'] ?? 0 );
		$ret  = (int) ( $r['settle']['return'] ?? 0 );
		++$s['n'];
		$s['hit']  += $hit ? 1 : 0;
		$s['cost'] += $cost;
		$s['ret']  += $ret;
		foreach ( array( 'pre', 'post' ) as $kind ) {
			foreach ( $f[ $kind ] as $k => $v ) {
				$c = &$s[ $kind ][ $k ][ $v ];
				$c = array(
					'n' => ( $c['n'] ?? 0 ) + 1,
					'h' => ( $c['h'] ?? 0 ) + ( $hit ? 1 : 0 ),
					'c' => ( $c['c'] ?? 0 ) + $cost,
					'r' => ( $c['r'] ?? 0 ) + $ret,
				);
				unset( $c );
			}
		}
		if ( $hit ) {
			$s['hits'][] = array( 'r' => $r, 'ret' => $ret, 'f' => $f );
		}
	}
	foreach ( array( 'pre', 'post' ) as $kind ) {
		foreach ( $s[ $kind ] as $k => $vals ) {
			ksort( $vals );
			$s[ $kind ][ $k ] = $vals;
		}
	}
	return $s;
}

/** ある条件のレースと、それ以外の大穴候補との的中率の差(標準誤差の何倍か) */
function kt_ana_z( array $c, array $all ) {
	$n1 = $c['n'];
	$n2 = $all['n'] - $c['n'];
	if ( $n1 < 1 || $n2 < 1 ) {
		return 0;
	}
	$p1 = $c['h'] / $n1;
	$p2 = ( $all['hit'] - $c['h'] ) / $n2;
	$p  = $all['hit'] / $all['n'];
	$se = sqrt( max( 1e-9, $p * ( 1 - $p ) * ( 1 / $n1 + 1 / $n2 ) ) );
	return ( $p1 - $p2 ) / $se;
}

function kt_ana_table( array $groups, array $s, $flag ) {
	$out = '<table class="widefat striped" style="max-width:760px"><thead><tr><th>条件</th><th></th><th>件数</th><th>的中率</th><th>回収率</th>' . ( $flag ? '<th>ほかとの差</th>' : '' ) . '</tr></thead><tbody>';
	foreach ( $groups as $k => $vals ) {
		$first = true;
		foreach ( $vals as $v => $c ) {
			$note = '';
			if ( $flag ) {
				$z    = kt_ana_z( $c, $s );
				$ok   = $c['n'] >= 100 && $s['n'] - $c['n'] >= 100;
				$note = $ok && abs( $z ) >= 3 ? ( $z > 0 ? '▲当たりやすい' : '▼当たりにくい' ) : ( $ok ? '差なし' : '件数不足' );
			}
			$out  .= '<tr><th>' . ( $first ? esc_html( $k ) : '' ) . '</th><td>' . esc_html( $v ) . '</td><td>' . (int) $c['n'] . '</td><td>' . kt_vpct( $c['h'], $c['n'] ) . '</td><td>' . kt_vpct( $c['r'], $c['c'] ) . '</td>' . ( $flag ? '<td>' . esc_html( $note ) . '</td>' : '' ) . '</tr>';
			$first = false;
		}
	}
	return $out . '</tbody></table>';
}

function kt_verify_ana_html( $from, $to ) {
	$s   = kt_verify_ana( $from, $to );
	$out = '<h2>大穴候補の分析</h2>';
	if ( ! $s['n'] ) {
		return $out . '<p>この期間に、結果が出た大穴候補のレースはありません。</p>';
	}
	$out .= '<p>大穴候補(1号艇の見込みが30%未満で、◎が1号艇以外)の ' . (int) $s['n'] . ' レース:3連単4点 的中 ' . (int) $s['hit'] . ' レース(' . kt_vpct( $s['hit'], $s['n'] ) . ')・回収率 ' . kt_vpct( $s['ret'], $s['cost'] ) . '。朝の予想で集計しています(あとから取り込んだ日も含む)。回収率は数回の高配当で大きく動くため、良し悪しは的中率を中心に見てください。</p>';
	$out .= '<h3>予想の時点で分かる条件</h3><p>「▲当たりやすい/▼当たりにくい」は、その条件とそれ以外の両方に100件以上あり、的中率の差が偶然では説明しにくい大きさ(標準誤差の3倍以上)のときだけ付きます。大穴候補の条件は自動では変えません。</p>';
	$out .= kt_ana_table( $s['pre'], $s, true );
	$out .= '<h3>レースで起きたこと</h3><p>当たった・外れたレースで、実際に何が起きていたか。次の予想に直接は使えませんが、どんな展開のときに大穴候補が当たるかが分かります。</p>';
	$out .= kt_ana_table( $s['post'], $s, false );
	$out .= '<h3>当たったレース(新しい順・最大50件)</h3><table class="widefat striped"><thead><tr><th>日付</th><th>レース</th><th>◎</th><th>払戻</th><th>何が起きたか</th></tr></thead><tbody>';
	foreach ( array_slice( $s['hits'], 0, 50 ) as $x ) {
		$r    = $x['r'];
		$po   = $x['f']['post'];
		$why  = '1号艇 ' . $po['1号艇の着順'] . '(スタート ' . $po['1号艇のスタート'] . ')/◎のスタート ' . $po['◎のスタート'] . '/決まり手 ' . $po['1着の決まり手'] . '/' . $po['進入'];
		$out .= '<tr><td>' . esc_html( kt_date_label( $r['ymd'] ) ) . '</td><td>' . esc_html( ( kt_venues()[ $r['jcd'] ] ?? $r['jcd'] ) . (int) $r['rno'] . 'R' ) . '</td><td>' . esc_html( (int) $r['pred']['order'][0] . '号艇(' . ( $x['f']['pre']['◎の級別'] ) . '・' . round( 100 * $r['pred']['conf'] ) . '%)' ) . '</td><td>' . esc_html( number_format( $x['ret'] ) . '円' ) . '</td><td>' . esc_html( $why ) . '</td></tr>';
	}
	return $out . '</tbody></table>';
}
