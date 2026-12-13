<?php
/**
 * 今節の得点率ランキング /points/{場コード}/
 *
 * その場の、いちばん新しい開催(同じ節名で日が続いているレース)の予選の成績から、
 * 選手ごとの得点率(得点の合計 ÷ 出走回数)を出して並べる。
 * - 着順点: KT_POINTS(1着10点〜6着1点。公式の「ボートレーサーの勝率」ガイドの一般戦の点数)。
 *   欠場・失格(フライング・出遅れを含む)は公式の扱いどおり「そのレースの最下位」として数える。
 *   事故の減点、SG(+2点)・G1/G2(+1点)・優勝戦の加点は入れていない
 * - 準優勝戦・優勝戦・特別選抜などは数えない(予選の得点率)
 * 公式の得点率(事故の減点、場や大会ごとの決まり)とは違うことがあるので、ページにその旨を書く。
 */

defined( 'ABSPATH' ) || exit;

const KT_POINTS = array( 1 => 10, 2 => 8, 3 => 6, 4 => 4, 5 => 2, 6 => 1 );

function kt_points_url( $jcd ) {
	return home_url( '/points/' . $jcd . '/' );
}

add_action(
	'init',
	function () {
		add_rewrite_rule( '^points/([0-9]{2})/?$', 'index.php?kt_view=points&kt_a=$matches[1]', 'top' );
	},
	9
);

/** 予選の得点に数えないレース(レース名で判断) */
function kt_points_excluded( $name ) {
	return (bool) preg_match( '/準優|優勝|選抜|順位決定/u', (string) $name );
}

/**
 * 場のいちばん新しい節の、レース一覧
 * @return array{event: string, days: string[], races: array}|null
 */
function kt_points_event_races( $jcd ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . ' WHERE jcd = %s AND race_date >= %s ORDER BY race_date DESC, rno ASC', $jcd, kt_today()->modify( '-12 day' )->format( 'Y-m-d' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
	if ( ! $rows ) {
		return null;
	}
	$event = null;
	$prev  = null;
	$days  = array();
	$races = array();
	foreach ( $rows as $row ) {
		$r  = kt_decode_row( $row );
		$ev = (string) ( $r['program']['event'] ?? '' );
		if ( null === $event ) {
			$event = $ev;
		}
		if ( $ev !== $event ) {
			break;
		}
		if ( $prev !== $r['ymd'] ) {
			// 日が空いたら別の節
			if ( null !== $prev && ( new DateTimeImmutable( $r['ymd'] ) )->modify( '+1 day' )->format( 'Ymd' ) !== $prev ) {
				break;
			}
			$prev   = $r['ymd'];
			$days[] = $r['ymd'];
		}
		$races[] = $r;
	}
	return array( 'event' => (string) $event, 'days' => array_reverse( $days ), 'races' => $races );
}

/**
 * 得点率ランキング
 * @return array{event: string, days: string[], rows: array, done: int, total: int}|null
 */
function kt_points_ranking( $jcd ) {
	$key    = 'kt_points_' . $jcd;
	$cached = get_transient( $key );
	if ( false !== $cached ) {
		return $cached;
	}
	$ev = kt_points_event_races( $jcd );
	if ( ! $ev ) {
		return null;
	}
	$p     = array();
	$done  = 0;
	$total = 0;
	foreach ( $ev['races'] as $r ) {
		if ( kt_points_excluded( $r['program']['name'] ?? '' ) ) {
			continue;
		}
		++$total;
		$entries = $r['program']['entries'] ?? array();
		foreach ( $entries as $b => $e ) {
			$t = (string) $e['toban'];
			if ( ! isset( $p[ $t ] ) ) {
				$p[ $t ] = array( 'toban' => $t, 'name' => $e['name'], 'class' => $e['class'], 'branch' => $e['branch'], 'pt' => 0, 'n' => 0, 'places' => array(), 'left' => 0 );
			}
		}
		if ( empty( $r['result']['order'] ) ) {
			foreach ( $entries as $e ) {
				++$p[ (string) $e['toban'] ]['left']; // これから走るレース
			}
			continue;
		}
		++$done;
		foreach ( $r['result']['order'] as $o ) {
			$e = $entries[ (int) $o['boat'] ] ?? null;
			if ( ! $e ) {
				continue;
			}
			$t                   = (string) $e['toban'];
			$pt                  = is_int( $o['place'] ) ? ( KT_POINTS[ $o['place'] ] ?? 0 ) : KT_POINTS[ count( $entries ) ] ?? 1; // 欠場・失格などは最下位の点
			$p[ $t ]['pt']      += $pt;
			$p[ $t ]['n']       += 1;
			$p[ $t ]['places'][] = (string) $o['place'];
		}
	}
	foreach ( $p as &$x ) {
		$x['rate'] = $x['n'] ? $x['pt'] / $x['n'] : 0;
	}
	unset( $x );
	$rows = array_values( array_filter( $p, fn( $x ) => $x['n'] > 0 ) );
	// 走る予定の数が、ほかの選手の半分以下で、もう出番がない選手(途中帰郷など)は、順位の外にする
	$most = $rows ? max( array_map( fn( $x ) => $x['n'] + $x['left'], $rows ) ) : 0;
	foreach ( $rows as &$x ) {
		$x['few'] = ! $x['left'] && $x['n'] * 2 <= $most;
	}
	unset( $x );
	usort( $rows, fn( $a, $b ) => array( $a['few'], $b['rate'], $b['pt'], $b['n'] ) <=> array( $b['few'], $a['rate'], $a['pt'], $a['n'] ) );
	$out = array( 'event' => $ev['event'], 'days' => $ev['days'], 'rows' => $rows, 'done' => $done, 'total' => $total );
	set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}

add_filter(
	'kt_view_resolve',
	function ( $x, $view, $a ) {
		if ( 'points' === $view ) {
			return isset( kt_venues()[ $a ] ) ? array( 'view' => 'points', 'jcd' => $a ) : array( 'view' => '404' );
		}
		return $x;
	},
	10,
	3
);
add_filter( 'kt_view_url', fn( $u, $v ) => 'points' === $v['view'] ? kt_points_url( $v['jcd'] ) : $u, 10, 2 );
add_filter(
	'kt_view_meta',
	function ( $m, $v ) {
		if ( 'points' !== $v['view'] ) {
			return $m;
		}
		$vn = kt_venues()[ $v['jcd'] ];
		$rk = kt_points_ranking( $v['jcd'] );
		$ev = $rk && $rk['event'] ? $rk['event'] : '';
		return array(
			'title'   => $vn . '競艇 得点率ランキング' . ( $ev ? '|' . $ev : '(今節)' ),
			'desc'    => $vn . '競艇(ボートレース' . $vn . ')の今節' . ( $ev ? '「' . $ev . '」' : '' ) . 'の予選の得点率ランキング。選手ごとの得点・出走回数・着順を、公式のレース結果から自動で集計しています。',
			'crumb'   => array( array( kt_venue_url( $v['jcd'] ), $vn ), array( '', '得点率ランキング' ) ),
			'noindex' => ! $rk || ! $rk['rows'],
		);
	},
	10,
	2
);
add_filter( 'kt_view_html', fn( $h, $v ) => 'points' === $v['view'] ? kt_points_html( $v['jcd'] ) : $h, 10, 2 );

/** 選手のページへのリンク(選手ページがあるときだけ) */
function kt_racer_link( $toban, $name ) {
	if ( function_exists( 'kt_racer_exists' ) && kt_racer_exists( $toban ) ) {
		return '<a href="' . esc_url( kt_racer_url( $toban ) ) . '">' . esc_html( $name ) . '</a>';
	}
	return esc_html( $name );
}

function kt_points_html( $jcd ) {
	$vn  = kt_venues()[ $jcd ];
	$rk  = kt_points_ranking( $jcd );
	$out = '<article class="kt-points"><h1 class="kt-title">' . esc_html( $vn ) . '競艇 得点率ランキング<small>' . esc_html( $rk && $rk['event'] ? $rk['event'] : '今節' ) . '</small></h1>';
	if ( ! $rk || ! $rk['rows'] ) {
		return $out . '<p class="kt-lead">今節のレース結果がまだありません。開催が始まると、レースが終わるたびに自動で更新します。</p><p><a href="' . esc_url( kt_venue_url( $jcd ) ) . '">' . esc_html( $vn ) . '競艇の特徴と予想へ</a></p></article>';
	}
	$first = reset( $rk['days'] );
	$last  = end( $rk['days'] );
	$out  .= '<p class="kt-lead">' . esc_html( kt_date_label( $first ) . ( $first !== $last ? '〜' . kt_date_label( $last ) : '' ) ) . 'の予選 ' . (int) $rk['done'] . 'レース' . ( $rk['total'] > $rk['done'] ? '(全' . (int) $rk['total'] . 'レースのうち)' : '' ) . 'の結果から集計しています。レースが終わるたびに更新します。</p>';
	$out  .= '<div class="kt-table-wrap"><table class="kt-points-table"><thead><tr><th>順位</th><th>選手</th><th>得点率</th><th>得点</th><th>出走</th><th>着順</th></tr></thead><tbody>';
	foreach ( $rk['rows'] as $i => $x ) {
		$out .= '<tr' . ( $i < 18 && ! $x['few'] ? ' class="is-top"' : '' ) . '><td>' . ( $x['few'] ? '−' : ( $i + 1 ) ) . '</td><td class="kt-racer"><b>' . kt_racer_link( $x['toban'], $x['name'] ) . '</b><span>' . esc_html( $x['class'] . ' / ' . $x['branch'] . ( $x['left'] ? ' / 残り' . $x['left'] . '走' : '' ) . ( $x['few'] ? ' / 出走が少ない' : '' ) ) . '</span></td><td><b>' . esc_html( number_format( $x['rate'], 2 ) ) . '</b></td><td>' . (int) $x['pt'] . '</td><td>' . (int) $x['n'] . '</td><td class="kt-places">' . esc_html( implode( ' ', $x['places'] ) ) . '</td></tr>';
	}
	$out .= '</tbody></table></div>';
	$out .= '<p class="kt-note">得点は、公式の一般戦の着順点(1着10点・2着8点・3着6点・4着4点・5着2点・6着1点)で、欠場・失格などはそのレースの最下位として計算した、当サイトの集計です。ほかの選手の半分以下しか走らず、もう出番のない選手(途中帰郷など)は、順位の外(−)にしています。フライングなどの事故の減点や、SG・G1・G2の加点は入っていないため、公式の得点率とは違うことがあります。準優勝戦などへの進出は、必ず公式の発表で確認してください。</p>';
	$out .= '<p><a href="' . esc_url( kt_venue_url( $jcd ) ) . '">' . esc_html( $vn ) . '競艇の特徴と今日の予想へ</a></p>';
	return $out . '</article>';
}

/** 場のページに出す、上位6人の抜粋 */
function kt_points_preview_html( $jcd ) {
	$rk = kt_points_ranking( $jcd );
	if ( ! $rk || ! $rk['rows'] || $rk['days'] && end( $rk['days'] ) < kt_today()->modify( '-1 day' )->format( 'Ymd' ) ) {
		return ''; // 開催中・前日まで開催していた節だけ
	}
	$out = '<section class="kt-section"><h2 class="kt-h2">今節の得点率ランキング<small>' . esc_html( $rk['event'] ) . '</small></h2><ol class="kt-points-mini">';
	foreach ( array_slice( $rk['rows'], 0, 6 ) as $x ) {
		$out .= '<li>' . kt_racer_link( $x['toban'], $x['name'] ) . ' <small>' . esc_html( $x['class'] ) . '</small><b>' . esc_html( number_format( $x['rate'], 2 ) ) . '</b></li>';
	}
	return $out . '</ol><p><a href="' . esc_url( kt_points_url( $jcd ) ) . '">全員のランキングを見る ›</a></p></section>';
}

add_filter(
	'kt_sitemap_urls',
	function ( $urls ) {
		foreach ( array_keys( kt_venues() ) as $j ) {
			$rk = kt_points_ranking( $j );
			if ( $rk && $rk['rows'] && end( $rk['days'] ) >= kt_today()->modify( '-3 day' )->format( 'Ymd' ) ) {
				$urls[] = kt_points_url( $j );
			}
		}
		return $urls;
	}
);
