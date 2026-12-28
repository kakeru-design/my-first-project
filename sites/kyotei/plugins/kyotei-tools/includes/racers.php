<?php
/**
 * 選手のページ /racer/{登録番号}/ と 選手一覧 /racer/
 *
 * テーブル {prefix}kt_racers に、選手ごとの集計(取り込んだレースの番組と結果から)を保存する。
 * 毎朝、前日の結果を取り込んだあとに作り直す(kt_racers_rebuild)。
 * - プロフィール(名前・級別・支部・年齢・勝率など)は、いちばん新しい番組表の値
 * - コース別の成績・平均ST・決まり手・場ごとの成績・最近のレースは、このサイトが記録したレースから
 * 記録したレースが少ない選手(KT_RACER_MIN 走未満)は、検索結果に出さない(noindex)。
 */

defined( 'ABSPATH' ) || exit;

const KT_RACER_MIN = 10;
/** 検索結果に出す選手(A1級で、記録した出走がこれ以上)。ほかの選手のページは見られるが noindex・サイトマップに入れない(自動ページを増やしすぎない) */
const KT_RACER_INDEX_MIN = 30;

function kt_racers_table() {
	global $wpdb;
	return $wpdb->prefix . 'kt_racers';
}

function kt_racers_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = kt_racers_table();
	dbDelta(
		"CREATE TABLE {$t} (
  toban char(4) NOT NULL,
  name varchar(32) NOT NULL,
  class char(2) NOT NULL DEFAULT '',
  branch varchar(16) NOT NULL DEFAULT '',
  starts int(10) unsigned NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (toban),
  KEY class_starts (class,starts)
) {$wpdb->get_charset_collate()};"
	);
}
add_action( 'kt_installed', 'kt_racers_install' );

function kt_racer_url( $toban ) {
	return home_url( '/racer/' . rawurlencode( (string) $toban ) . '/' );
}

add_action(
	'init',
	function () {
		add_rewrite_rule( '^racer/?$', 'index.php?kt_view=racers', 'top' );
		add_rewrite_rule( '^racer/([0-9]{4})/?$', 'index.php?kt_view=racer&kt_a=$matches[1]', 'top' );
	},
	9
);

/** 選手の行(なければ null) */
function kt_racer_get( $toban ) {
	global $wpdb;
	static $cache = array();
	$toban = (string) $toban;
	if ( ! array_key_exists( $toban, $cache ) ) {
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . kt_racers_table() . ' WHERE toban = %s', $toban ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $row ) {
			$row['data'] = json_decode( $row['data'], true );
		}
		$cache[ $toban ] = $row ? $row : null;
	}
	return $cache[ $toban ];
}

/** 選手ページがあるか(1ページで何度も呼ばれるので、まとめて調べる) */
function kt_racer_exists( $toban ) {
	global $wpdb;
	static $all = null;
	if ( null === $all ) {
		$all = get_transient( 'kt_racer_tobans' );
		if ( false === $all ) {
			$all = array_flip( (array) $wpdb->get_col( 'SELECT toban FROM ' . kt_racers_table() ) ); // phpcs:ignore WordPress.DB
			set_transient( 'kt_racer_tobans', $all, HOUR_IN_SECONDS );
		}
	}
	return isset( $all[ (string) $toban ] );
}

/**
 * 1レースを選手ごとの集計に足す
 * @param array $acc 集計(参照で更新)
 */
function kt_racers_add_race( array &$acc, array $r ) {
	$entries = $r['program']['entries'] ?? array();
	$res     = $r['result'] ?? null;
	$ymd     = $r['ymd'];
	foreach ( $entries as $b => $e ) {
		$t = (string) $e['toban'];
		if ( ! isset( $acc[ $t ] ) ) {
			$acc[ $t ] = array(
				'profile' => array(),
				'pymd'    => '',
				'course'  => array(),
				'kima'    => array(),
				'venue'   => array(),
				'recent'  => array(),
				'starts'  => 0,
			);
		}
		$a = &$acc[ $t ];
		if ( $ymd >= $a['pymd'] ) {
			$a['pymd']    = $ymd;
			$a['profile'] = array_intersect_key( $e, array_flip( array( 'name', 'class', 'branch', 'age', 'weight', 'nat_win', 'nat_2', 'loc_win', 'loc_2' ) ) );
		}
		if ( ! $res || empty( $res['order'] ) || ! empty( $res['live'] ) ) {
			unset( $a );
			continue;
		}
		foreach ( $res['order'] as $o ) {
			if ( (int) $o['boat'] !== (int) $b ) {
				continue;
			}
			$c  = ! empty( $o['course'] ) ? (int) $o['course'] : (int) $b;
			$pl = $o['place'];
			$st = kt_st_value( $o['st'] ?? '' );
			++$a['starts'];
			$k                         = &$a['course'][ $c ];
			$k['n']                    = ( $k['n'] ?? 0 ) + 1;
			$k['w1']                   = ( $k['w1'] ?? 0 ) + ( 1 === $pl ? 1 : 0 );
			$k['w2']                   = ( $k['w2'] ?? 0 ) + ( is_int( $pl ) && $pl <= 2 ? 1 : 0 );
			$k['w3']                   = ( $k['w3'] ?? 0 ) + ( is_int( $pl ) && $pl <= 3 ? 1 : 0 );
			if ( null !== $st && $st > 0 ) {
				$k['st_sum'] = ( $k['st_sum'] ?? 0 ) + $st;
				$k['st_n']   = ( $k['st_n'] ?? 0 ) + 1;
			}
			unset( $k );
			if ( 1 === $pl && ! empty( $res['kimarite'] ) ) {
				$a['kima'][ $res['kimarite'] ] = ( $a['kima'][ $res['kimarite'] ] ?? 0 ) + 1;
			}
			$jcd                     = (string) $r['jcd'];
			$a['venue'][ $jcd ]['n'] = ( $a['venue'][ $jcd ]['n'] ?? 0 ) + 1;
			$a['venue'][ $jcd ]['w'] = ( $a['venue'][ $jcd ]['w'] ?? 0 ) + ( 1 === $pl ? 1 : 0 );
			$a['recent'][]           = array( $ymd, $jcd, (int) $r['rno'], (int) $b, $c, is_int( $pl ) ? $pl : (string) $pl, $o['st'] ?? '', (string) ( $r['program']['name'] ?? '' ) );
		}
		unset( $a );
	}
}

/**
 * 全選手の集計を作り直す(取り込んだ全レースから。2000レースずつ読む)
 * @return int 選手数
 */
function kt_racers_rebuild() {
	global $wpdb;
	kt_racers_install();
	$acc = array();
	for ( $off = 0; ; $off += 2000 ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT race_key, race_date, jcd, rno, program, result FROM ' . kt_table() . ' ORDER BY race_key LIMIT %d, 2000', $off ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			break;
		}
		foreach ( $rows as $row ) {
			$r = array(
				'ymd'     => str_replace( '-', '', $row['race_date'] ),
				'jcd'     => $row['jcd'],
				'rno'     => (int) $row['rno'],
				'program' => json_decode( (string) $row['program'], true ),
				'result'  => $row['result'] ? json_decode( (string) $row['result'], true ) : null,
			);
			if ( is_array( $r['program'] ) ) {
				kt_racers_add_race( $acc, $r );
			}
		}
	}
	$now = current_time( 'mysql' );
	foreach ( $acc as $t => $a ) {
		usort( $a['recent'], fn( $x, $y ) => array( $y[0], $y[2] ) <=> array( $x[0], $x[2] ) );
		$a['recent'] = array_slice( $a['recent'], 0, 12 );
		ksort( $a['course'] );
		arsort( $a['kima'] );
		$wpdb->replace(
			kt_racers_table(),
			array(
				'toban'      => (string) $t,
				'name'       => (string) ( $a['profile']['name'] ?? '' ),
				'class'      => (string) ( $a['profile']['class'] ?? '' ),
				'branch'     => (string) ( $a['profile']['branch'] ?? '' ),
				'starts'     => (int) $a['starts'],
				'data'       => wp_json_encode( $a ),
				'updated_at' => $now,
			)
		);
	}
	delete_transient( 'kt_racer_tobans' );
	if ( function_exists( 'kt_racer_hist_build' ) ) {
		update_option( 'kt_racer_hist', kt_racer_hist_build(), false ); // 予想に使う選手の記録(model2.php)
	}
	return count( $acc );
}
add_action( 'kt_cron_results_yesterday', fn() => kt_log( '選手ページの集計', kt_racers_rebuild() ), 30 );

/** これからのレース(今日・明日)に出る予定 */
function kt_racer_upcoming( $toban ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . ' WHERE race_date >= %s AND program LIKE %s ORDER BY race_key', kt_today()->format( 'Y-m-d' ), '%"toban":"' . $wpdb->esc_like( (string) $toban ) . '"%' ), ARRAY_A ); // phpcs:ignore WordPress.DB
	return array_map( 'kt_decode_row', (array) $rows );
}

/* ---------------- ページ ---------------- */

add_filter(
	'kt_view_resolve',
	function ( $x, $view, $a ) {
		if ( 'racers' === $view ) {
			return array( 'view' => 'racers' );
		}
		if ( 'racer' === $view ) {
			$r = kt_racer_get( $a );
			return $r ? array( 'view' => 'racer', 'toban' => $a, 'racer' => $r ) : array( 'view' => '404' );
		}
		return $x;
	},
	10,
	3
);
add_filter(
	'kt_view_url',
	function ( $u, $v ) {
		if ( 'racer' === $v['view'] ) {
			return kt_racer_url( $v['toban'] );
		}
		return 'racers' === $v['view'] ? home_url( '/racer/' ) : $u;
	},
	10,
	2
);
add_filter(
	'kt_view_meta',
	function ( $m, $v ) {
		if ( 'racers' === $v['view'] ) {
			return array(
				'title' => '競艇選手一覧|名前・登録番号で検索、コース別成績',
				'desc'  => 'ボートレーサー(競艇選手)を名前・登録番号で検索できます。選手ごとに、コース別の1着率・2連対率・平均スタート、決まり手、最近のレースと今日の出走予定をまとめています。',
				'crumb' => array( array( '', '選手' ) ),
			);
		}
		if ( 'racer' !== $v['view'] ) {
			return $m;
		}
		$r  = $v['racer'];
		$pf = $r['data']['profile'] ?? array();
		$c1 = $r['data']['course'][1] ?? null;
		return array(
			'title'   => $r['name'] . '(競艇選手・' . $r['class'] . '・' . $r['branch'] . ')のコース別成績と出走予定',
			'desc'    => 'ボートレーサー ' . $r['name'] . '(登録番号' . $r['toban'] . '・' . $r['class'] . '級・' . $r['branch'] . '支部)の成績。全国勝率' . number_format( (float) ( $pf['nat_win'] ?? 0 ), 2 ) . ( $c1 && $c1['n'] >= 10 ? '、1コースの1着率' . kt_pct( $c1['w1'], $c1['n'] ) . '(' . $c1['n'] . '走)' : '' ) . '。コース別の成績・平均スタート・決まり手・最近のレースと、今日の出走予定を掲載。',
			'crumb'   => array( array( home_url( '/racer/' ), '選手' ), array( '', $r['name'] ) ),
			'noindex' => 'A1' !== (string) $r['class'] || (int) $r['starts'] < KT_RACER_INDEX_MIN,
		);
	},
	10,
	2
);
add_filter(
	'kt_view_html',
	function ( $h, $v ) {
		if ( 'racer' === $v['view'] ) {
			return kt_racer_html( $v['racer'] );
		}
		return 'racers' === $v['view'] ? kt_racers_index_html() : $h;
	},
	10,
	2
);

function kt_racer_html( array $r ) {
	$d   = $r['data'];
	$pf  = $d['profile'] ?? array();
	$vn  = kt_venues();
	$out = '<article class="kt-racer-page"><h1 class="kt-title">' . esc_html( $r['name'] ) . '<small>' . esc_html( $r['class'] . '級 / ' . $r['branch'] . '支部 / 登録番号' . $r['toban'] ) . '</small></h1>';

	// 今日・明日の出走予定
	$up = kt_racer_upcoming( $r['toban'] );
	if ( $up ) {
		$out .= '<section class="kt-section"><h2 class="kt-h2">出走予定</h2><ul class="kt-racer-up">';
		foreach ( $up as $x ) {
			$b = 0;
			foreach ( $x['program']['entries'] as $bb => $e ) {
				$b = (string) $e['toban'] === (string) $r['toban'] ? (int) $bb : $b;
			}
			$mark  = $x['pred']['marks'][ $b ] ?? '';
			$out  .= '<li><a href="' . esc_url( kt_race_url( $x['ymd'], $x['jcd'], $x['rno'] ) ) . '">' . esc_html( kt_date_label( $x['ymd'] ) . ' ' . $vn[ $x['jcd'] ] . (int) $x['rno'] . 'R(締切 ' . $x['program']['deadline'] . ')' ) . '</a> ' . kt_boat_html( $b ) . ' ' . esc_html( $mark ? '予想 ' . $mark : '' ) . '</li>';
		}
		$out .= '</ul></section>';
	}

	$out .= '<section class="kt-section"><h2 class="kt-h2">プロフィールと勝率<small>' . esc_html( $d['pymd'] ? kt_date_label( $d['pymd'] ) . 'の番組表から' : '' ) . '</small></h2><dl class="kt-stats">'
		. '<div><dt>全国勝率</dt><dd>' . esc_html( number_format( (float) ( $pf['nat_win'] ?? 0 ), 2 ) ) . '</dd></div>'
		. '<div><dt>全国2連対率</dt><dd>' . esc_html( number_format( (float) ( $pf['nat_2'] ?? 0 ), 1 ) ) . '%</dd></div>'
		. '<div><dt>年齢</dt><dd>' . esc_html( (int) ( $pf['age'] ?? 0 ) ) . '歳</dd></div>'
		. '<div><dt>体重</dt><dd>' . esc_html( (int) ( $pf['weight'] ?? 0 ) ) . 'kg</dd></div></dl></section>';

	$n = (int) $r['starts'];
	if ( $n ) {
		$out .= '<section class="kt-section"><h2 class="kt-h2">コース別の成績<small>当サイトが記録した' . $n . '走</small></h2><div class="kt-table-wrap"><table class="kt-entries"><thead><tr><th>コース</th><th>出走</th><th>1着率</th><th>2連対率</th><th>3連対率</th><th>平均ST</th></tr></thead><tbody>';
		foreach ( range( 1, 6 ) as $c ) {
			$k = $d['course'][ $c ] ?? null;
			if ( ! $k ) {
				$out .= '<tr><td>' . kt_boat_html( $c ) . ' ' . $c . 'コース</td><td>0</td><td>-</td><td>-</td><td>-</td><td>-</td></tr>';
				continue;
			}
			$out .= '<tr><td>' . kt_boat_html( $c ) . ' ' . $c . 'コース</td><td>' . (int) $k['n'] . '</td><td>' . esc_html( kt_pct( $k['w1'], $k['n'] ) ) . '</td><td>' . esc_html( kt_pct( $k['w2'], $k['n'] ) ) . '</td><td>' . esc_html( kt_pct( $k['w3'], $k['n'] ) ) . '</td><td>' . esc_html( ! empty( $k['st_n'] ) ? number_format( $k['st_sum'] / $k['st_n'], 2 ) : '-' ) . '</td></tr>';
		}
		$out .= '</tbody></table></div><p class="kt-note">出走回数が少ないコースの%は、たまたまの結果で大きく動きます。</p></section>';

		if ( ! empty( $d['kima'] ) ) {
			$out .= '<section class="kt-section"><h2 class="kt-h2">1着のときの決まり手</h2><ul class="kt-kima">';
			$sum  = array_sum( $d['kima'] );
			foreach ( $d['kima'] as $k => $c ) {
				$out .= '<li><span>' . esc_html( $k ) . '</span><i style="width:' . esc_attr( number_format( 100 * $c / $sum, 1, '.', '' ) ) . '%"></i><b>' . (int) $c . '回</b></li>';
			}
			$out .= '</ul></section>';
		}

		if ( ! empty( $d['venue'] ) ) {
			$vs = $d['venue'];
			uasort( $vs, fn( $a, $b ) => $b['n'] <=> $a['n'] );
			$out .= '<section class="kt-section"><h2 class="kt-h2">レース場ごとの成績</h2><div class="kt-table-wrap"><table class="kt-entries"><thead><tr><th>レース場</th><th>出走</th><th>1着</th><th>1着率</th></tr></thead><tbody>';
			foreach ( array_slice( $vs, 0, 8, true ) as $j => $x ) {
				$j    = sprintf( '%02d', $j );
				$out .= '<tr><td><a href="' . esc_url( kt_venue_url( $j ) ) . '">' . esc_html( $vn[ $j ] ?? $j ) . '</a></td><td>' . (int) $x['n'] . '</td><td>' . (int) $x['w'] . '</td><td>' . esc_html( kt_pct( $x['w'], $x['n'] ) ) . '</td></tr>';
			}
			$out .= '</tbody></table></div></section>';
		}

		if ( ! empty( $d['recent'] ) ) {
			$out .= '<section class="kt-section"><h2 class="kt-h2">最近のレース</h2><div class="kt-table-wrap"><table class="kt-entries"><thead><tr><th>日付・レース</th><th>枠</th><th>進入</th><th>ST</th><th>着順</th></tr></thead><tbody>';
			foreach ( $d['recent'] as $x ) {
				[ $ymd, $j, $rno, $b, $c, $pl, $st, $name ] = $x;
				$j    = sprintf( '%02d', $j );
				$out .= '<tr><td><a href="' . esc_url( kt_race_url( $ymd, $j, $rno ) ) . '">' . esc_html( kt_date_label( $ymd ) . ' ' . ( $vn[ $j ] ?? $j ) . $rno . 'R' ) . '</a><br><small>' . esc_html( $name ) . '</small></td><td>' . kt_boat_html( $b ) . '</td><td>' . (int) $c . '</td><td>' . esc_html( $st ) . '</td><td><b>' . esc_html( is_int( $pl ) ? $pl . '着' : $pl ) . '</b></td></tr>';
			}
			$out .= '</tbody></table></div></section>';
		}
	} else {
		$out .= '<p class="kt-lead">このサイトでは、まだこの選手のレース結果を記録していません。レースに出走すると、コース別の成績などを自動で集計します。</p>';
	}
	$out .= '<p class="kt-note">プロフィール・勝率は公式の番組表、コース別の成績などは当サイトが記録したレース結果からの集計です。公式の期別成績とは、期間が違うため数字が一致しません。</p>';
	return $out . '</article>';
}

function kt_racers_index_html() {
	global $wpdb;
	$q   = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$out = '<article class="kt-racers"><h1 class="kt-title">競艇選手一覧</h1>';
	$out .= '<form class="kt-racer-search" method="get" action="' . esc_url( home_url( '/racer/' ) ) . '"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="選手名または登録番号" aria-label="選手を検索"><button type="submit">検索</button></form>';
	$t = kt_racers_table();
	if ( '' !== $q ) {
		$like = '%' . $wpdb->esc_like( preg_replace( '/\s+/u', '', $q ) ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT toban, name, class, branch, starts FROM {$t} WHERE name LIKE %s OR toban LIKE %s ORDER BY starts DESC LIMIT 50", $like, $like ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out .= '<h2 class="kt-h2">「' . esc_html( $q ) . '」の検索結果</h2>';
		$out .= $rows ? kt_racers_list_html( $rows ) : '<p>見つかりませんでした。名前は番組表の表記(例: 姓と名のあいだに空白なし)で探しています。</p>';
	}
	$out .= '<h2 class="kt-h2">A1級の選手<small>当サイトの記録が多い順</small></h2>';
	$rows = $wpdb->get_results( "SELECT toban, name, class, branch, starts FROM {$t} WHERE class = 'A1' ORDER BY starts DESC LIMIT 100", ARRAY_A ); // phpcs:ignore WordPress.DB
	$out .= $rows ? kt_racers_list_html( $rows ) : '<p>選手の集計はまだありません(毎朝7時ごろに作ります)。</p>';
	return $out . '</article>';
}

function kt_racers_list_html( array $rows ) {
	$out = '<ul class="kt-racer-list">';
	foreach ( $rows as $x ) {
		$out .= '<li><a href="' . esc_url( kt_racer_url( $x['toban'] ) ) . '">' . esc_html( $x['name'] ) . '</a><small>' . esc_html( $x['class'] . ' / ' . $x['branch'] . ' / ' . $x['toban'] ) . '</small></li>';
	}
	return $out . '</ul>';
}

add_filter(
	'kt_sitemap_urls',
	function ( $urls ) {
		global $wpdb;
		$urls[] = home_url( '/racer/' );
		$rows   = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT toban FROM ' . kt_racers_table() . " WHERE class = 'A1' AND starts >= %d ORDER BY starts DESC LIMIT 500", KT_RACER_INDEX_MIN ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $t ) {
			$urls[] = kt_racer_url( $t );
		}
		return $urls;
	}
);

/* ---------------- 過去のレースの取り込み(選手ページ・場の傾向を厚くするため) ----------------
 * 15分ごとに1日ずつ、KT_HISTORY_DAYS 日前までさかのぼって番組表と結果を取り込む。
 * 取り込んだ過去分の予想は「あとから作った予想」の印が付くので、的中実績には入らない。
 * 終わったら選手の集計を作り直す。 */
const KT_HISTORY_DAYS = 90;

function kt_history_step() {
	$cur = get_option( 'kt_history_cursor', '' );
	$min = kt_today()->modify( '-' . KT_HISTORY_DAYS . ' day' );
	$d   = $cur ? new DateTimeImmutable( $cur, new DateTimeZone( 'Asia/Tokyo' ) ) : kt_today()->modify( '-1 day' );
	if ( $d < $min ) {
		if ( ! get_option( 'kt_history_rebuilt' ) ) {
			update_option( 'kt_history_rebuilt', 1, false );
			kt_log( '選手ページの集計(過去分の取り込み後)', kt_racers_rebuild() );
		}
		return;
	}
	$p = kt_import_program( $d, true );
	$r = is_wp_error( $p ) ? $p : kt_import_results( $d );
	if ( is_wp_error( $p ) && false === strpos( $p->get_error_message(), 'まだ公開' ) ) {
		kt_log( $d->format( 'n/j' ) . 'の過去分', $p ); // 通信エラーなどは次の回にやり直す
		return;
	}
	update_option( 'kt_history_cursor', $d->modify( '-1 day' )->format( 'Y-m-d' ), false );
}
add_action( 'kt_cron_results_live', 'kt_history_step', 20 );
