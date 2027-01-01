<?php
/**
 * ページ(WordPressの固定ページは作らない)
 *   /day/{YYYYMMDD}/               その日の全レース
 *   /race/{YYYYMMDD}/{場}/{R}/      出走表・データ予想・結果
 *   /venue/{場コード}/             レース場の傾向
 *   /record/                       的中実績
 *   /racer/ /racer/{登録番号}/      選手(racers.php)
 *   /points/{場コード}/            今節の得点率ランキング(points.php)
 *   /challenge/                    仮想資金チャレンジ(challenge.php)
 * ほかのファイルでページを足すときは、フィルター kt_view_resolve / kt_view_url / kt_view_meta / kt_view_html を使う。
 * トップは [kyotei_today](今日のレース)
 */

defined( 'ABSPATH' ) || exit;

const KT_REWRITE_VERSION = '5'; // ページを増やしたら上げる(書き換えルールを作り直す)

add_action(
	'init',
	function () {
		add_rewrite_rule( '^day/([0-9]{8})/?$', 'index.php?kt_view=day&kt_a=$matches[1]', 'top' );
		add_rewrite_rule( '^race/([0-9]{8})/([0-9]{2})/([0-9]{1,2})/?$', 'index.php?kt_view=race&kt_a=$matches[1]&kt_b=$matches[2]&kt_c=$matches[3]', 'top' );
		add_rewrite_rule( '^venue/?$', 'index.php?kt_view=venues', 'top' );
		add_rewrite_rule( '^venue/([0-9]{2})/?$', 'index.php?kt_view=venue&kt_a=$matches[1]', 'top' );
		add_rewrite_rule( '^record/?$', 'index.php?kt_view=record', 'top' );
		if ( get_option( 'kt_rewrite_version' ) !== KT_REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'kt_rewrite_version', KT_REWRITE_VERSION );
		}
	}
);

add_filter( 'query_vars', fn( $v ) => array_merge( $v, array( 'kt_view', 'kt_a', 'kt_b', 'kt_c' ) ) );

function kt_day_url( $ymd ) {
	return home_url( '/day/' . $ymd . '/' );
}
function kt_race_url( $ymd, $jcd, $rno ) {
	return home_url( '/race/' . $ymd . '/' . $jcd . '/' . (int) $rno . '/' );
}
function kt_venue_url( $jcd ) {
	return home_url( '/venue/' . $jcd . '/' );
}

/** @return array|null 表示中のページ(404なら view=404) */
function kt_view() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$view = (string) get_query_var( 'kt_view' );
	$a    = (string) get_query_var( 'kt_a' );
	if ( '' === $view ) {
		return $cache = null;
	}
	$venues = kt_venues();
	switch ( $view ) {
		case 'day':
			$day = kt_get_day( $a );
			return $cache = $day ? array( 'view' => 'day', 'ymd' => $a, 'day' => $day ) : array( 'view' => '404' );
		case 'race':
			$jcd = (string) get_query_var( 'kt_b' );
			$rno = (int) get_query_var( 'kt_c' );
			$r   = isset( $venues[ $jcd ] ) ? kt_get_race( $a, $jcd, $rno ) : null;
			if ( $r && ! $r['pred2'] && kt_deadline_ts( $r ) > time() + 2 * MINUTE_IN_SECONDS && kt_deadline_ts( $r ) <= time() + 15 * MINUTE_IN_SECONDS && ! get_transient( 'kt_pre_' . $a . $jcd . $rno ) ) {
				set_transient( 'kt_pre_' . $a . $jcd . $rno, 1, 2 * MINUTE_IN_SECONDS );
				if ( kt_prerace_update( $r ) ) {
					$r = kt_get_race( $a, $jcd, $rno );
				}
			}
			if ( $r && ! $r['result'] && kt_deadline_ts( $r ) + 15 * MINUTE_IN_SECONDS < time() && kt_deadline_ts( $r ) > time() - DAY_IN_SECONDS ) {
				kt_import_results_live( true );
				$r = kt_get_race( $a, $jcd, $rno );
			}
			return $cache = $r ? array( 'view' => 'race', 'ymd' => $a, 'jcd' => $jcd, 'rno' => $rno, 'race' => $r ) : array( 'view' => '404' );
		case 'venue':
			return $cache = isset( $venues[ $a ] ) ? array( 'view' => 'venue', 'jcd' => $a ) : array( 'view' => '404' );
		case 'record':
			return $cache = array( 'view' => 'record' );
		case 'venues':
			return $cache = array( 'view' => 'venues' );
	}
	$x = apply_filters( 'kt_view_resolve', null, $view, $a );
	return $cache = $x ? $x : array( 'view' => '404' );
}

function kt_view_ok() {
	$v = kt_view();
	return $v && '404' !== $v['view'];
}

function kt_view_url( array $v ) {
	switch ( $v['view'] ) {
		case 'day':
			return kt_day_url( $v['ymd'] );
		case 'race':
			return kt_race_url( $v['ymd'], $v['jcd'], $v['rno'] );
		case 'venue':
			return kt_venue_url( $v['jcd'] );
		case 'venues':
			return home_url( '/venue/' );
		case 'record':
			return home_url( '/record/' );
		default:
			return apply_filters( 'kt_view_url', home_url( '/' ), $v );
	}
}

add_action(
	'template_redirect',
	function () {
		$v = kt_view();
		if ( $v && '404' === $v['view'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	},
	5
);
add_filter( 'redirect_canonical', fn( $u ) => kt_view_ok() ? false : $u );
add_filter(
	'template_include',
	function ( $t ) {
		if ( ! kt_view_ok() ) {
			return $t;
		}
		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_home = false;
		status_header( 200 );
		return dirname( __DIR__ ) . '/templates/view.php';
	}
);
add_filter(
	'body_class',
	function ( $c ) {
		if ( kt_view_ok() ) {
			$c[] = 'kt-page';
			$c[] = 'kt-page-' . kt_view()['view'];
		}
		return $c;
	}
);

function kt_view_meta( array $v ) {
	$venues = kt_venues();
	switch ( $v['view'] ) {
		case 'day':
			$dl = kt_date_label( $v['ymd'] );
			$vn = implode( '・', array_map( fn( $j ) => $venues[ $j ], array_keys( $v['day'] ) ) );
			return array(
				'title' => $dl . 'の競艇予想・結果|全' . count( $v['day'] ) . '場のデータ予想',
				'desc'  => $dl . '開催の' . $vn . 'の全レースを、公式データ(勝率・当地成績・モーター)から予想。結果と払戻金、予想の的中も毎日更新します。',
				'crumb' => array( array( '', $dl ) ),
			);
		case 'race':
			$p  = $v['race']['program'];
			$vn = $venues[ $v['jcd'] ];
			$dl = kt_date_label( $v['ymd'] );
			if ( kt_is_yusho( $v['race'] ) ) {
				return array(
					'title' => $p['event'] . ' 優勝戦 予想|' . $vn . $v['rno'] . 'R(' . $dl . ')の出走表・データ予想' . ( $v['race']['result'] ? '・結果' : '' ),
					'desc'  => $dl . ' ' . $vn . '「' . $p['event'] . '」優勝戦(' . $v['rno'] . 'R・締切' . $p['deadline'] . ')の出走表と、勝率・当地成績・モーターから計算したデータ予想。偏差値と予想の根拠、展開予測' . ( $v['race']['result'] ? '、結果と払戻金' : '' ) . 'も掲載。',
					'crumb' => array( array( home_url( '/yusho/' ), '優勝戦' ), array( kt_venue_url( $v['jcd'] ), $vn ), array( '', $dl . ' ' . $v['rno'] . 'R' ) ),
				);
			}
			return array(
				'title' => $vn . $v['rno'] . 'R 予想・出走表(' . $dl . ')|' . $p['name'],
				'desc'  => $dl . ' ' . $vn . $v['rno'] . 'R(' . $p['name'] . '・締切' . $p['deadline'] . ')の出走表と、勝率・当地成績・モーターから計算したデータ予想。' . ( $v['race']['result'] ? '結果と払戻金も掲載。' : '' ),
				'crumb' => array( array( kt_day_url( $v['ymd'] ), $dl ), array( kt_venue_url( $v['jcd'] ), $vn ), array( '', $v['rno'] . 'R' ) ),
			);
		case 'venue':
			$vn = $venues[ $v['jcd'] ];
			$st = kt_venue_stats( $v['jcd'] );
			$c1 = $st['course_n'][1] >= 100 ? '1コースの1着率は' . kt_pct( $st['course_win'][1], $st['course_n'][1] ) . '。' : '';
			return array(
				'title' => $vn . '競艇の特徴と予想|1コースの強さ・コース別成績・高配当の傾向',
				'desc'  => $vn . '競艇(ボートレース' . $vn . ')の特徴を公式データで解説。' . $c1 . 'コース別の成績、3連単の平均配当と高配当の出やすさに加え、開催日は全レースのデータ予想を掲載しています。',
				'crumb' => array( array( '', $vn ) ),
			);
		case 'venues':
			return array(
				'title' => '全国24競艇場の特徴|イン(1コース)の強さ・水質・配当の傾向',
				'desc'  => '全国24の競艇場(ボートレース場)の特徴を一覧にしました。1コースの1着率、3連単の平均配当、水質・干満差など、レース場ごとの特徴を公式データから集計しています。',
				'crumb' => array( array( '', '競艇場の特徴' ) ),
			);
		case 'record':
			return array(
				'title' => '予想の的中実績|的中率・回収率を全レース公開',
				'desc'  => '競艇解析のデータ予想の成績を、外れも含めた全レースで公開しています。本命(◎)の1着率、3連単の的中率と回収率を月ごとに集計しています。',
				'crumb' => array( array( '', '的中実績' ) ),
			);
		default:
			return (array) apply_filters( 'kt_view_meta', array( 'title' => '', 'desc' => '', 'crumb' => array() ), $v );
	}
}

const KT_FRONT_TITLE = '競艇予想|今日の全レースをデータ解析で無料予想・的中実績も全公開';
const KT_FRONT_DESC  = '今日の競艇(ボートレース)全レースを、公式データ(勝率・当地成績・モーター・展示)から解析して無料で予想。本命・買い目・展開予測に加え、外れも含めた全レースの的中率と回収率を公開しています。';

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( kt_view_ok() ) {
			$parts['title'] = kt_view_meta( kt_view() )['title'];
		} elseif ( is_front_page() ) {
			$parts = array(
				'title' => KT_FRONT_TITLE,
				'site'  => get_bloginfo( 'name' ),
			);
		}
		return $parts;
	}
);
add_filter( 'affiliate_base_meta_description', fn( $d ) => kt_view_ok() ? kt_view_meta( kt_view() )['desc'] : ( is_front_page() ? KT_FRONT_DESC : $d ) );

/* 構造化データ: パンくず(表示しているパンくずと同じ内容)、トップはサイト名 */
add_action(
	'wp_head',
	function () {
		$data = null;
		if ( kt_view_ok() ) {
			$v     = kt_view();
			$items = array( array( home_url( '/' ), 'ホーム' ) );
			foreach ( kt_view_meta( $v )['crumb'] as $c ) {
				$items[] = array( $c[0] ? $c[0] : kt_view_url( $v ), $c[1] );
			}
			$list = array();
			foreach ( $items as $i => $it ) {
				$list[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $it[1],
					'item'     => $it[0],
				);
			}
			$data = array(
				'@context'        => 'https://schema.org',
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $list,
			);
		} elseif ( is_front_page() ) {
			$data = array(
				'@context'    => 'https://schema.org',
				'@type'       => 'WebSite',
				'name'        => get_bloginfo( 'name' ),
				'url'         => home_url( '/' ),
				'description' => KT_FRONT_DESC,
			);
		}
		if ( $data ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
		}
	}
);
/* データの少ないページ(選手ページなど)は検索結果に出さない(kt_view_meta の 'noindex') */
add_filter(
	'wp_robots',
	function ( $r ) {
		if ( kt_view_ok() && ! empty( kt_view_meta( kt_view() )['noindex'] ) ) {
			$r['noindex'] = true;
			$r['follow']  = true;
		}
		return $r;
	}
);
add_action(
	'wp_head',
	function () {
		if ( kt_view_ok() ) {
			echo '<link rel="canonical" href="' . esc_url( kt_view_url( kt_view() ) ) . '">' . "\n";
		}
	}
);

/* ==================================================================
 * 部品
 * ================================================================== */

function kt_boat_html( $b ) {
	return '<span class="kt-boat kt-boat-' . (int) $b . '">' . (int) $b . '</span>';
}

function kt_pct( $n, $d ) {
	return $d ? number_format( 100 * $n / $d, 1 ) . '%' : '-';
}

/** 1位の艇(結果) */
function kt_winner( $result ) {
	foreach ( (array) ( $result['order'] ?? array() ) as $o ) {
		if ( 1 === $o['place'] ) {
			return (int) $o['boat'];
		}
	}
	return 0;
}

/** 3連単の結果と払戻 */
function kt_trifecta( $result ) {
	$p = $result['payouts']['sanrentan'][0] ?? null;
	return $p ? array( $p['combo'], $p['yen'] ) : array( '', 0 );
}

/* ==================================================================
 * 本文
 * ================================================================== */

function kt_view_html( array $v ) {
	switch ( $v['view'] ) {
		case 'day':
			return kt_day_html( $v['ymd'], $v['day'] );
		case 'race':
			return kt_race_html( $v['race'] );
		case 'venue':
			return kt_venue_html( $v['jcd'] );
		case 'venues':
			return kt_venues_index_html();
		case 'record':
			return kt_record_html();
		default:
			return (string) apply_filters( 'kt_view_html', '', $v );
	}
}

/** 今日(またはデータのある直近の日)のトップ */
function kt_today_html() {
	$today = kt_today()->format( 'Ymd' );
	$day   = kt_get_day( $today );
	if ( ! $day ) {
		$days = kt_days( 1 );
		if ( ! $days ) {
			return current_user_can( 'manage_options' ) ? '<p class="kt-notice">まだデータがありません。管理画面の「競艇解析」で「今日の番組表を取り込む」を押してください。</p>' : '';
		}
		$today = $days[0];
		$day   = kt_get_day( $today );
	}
	return kt_day_html( $today, $day, true );
}
add_shortcode( 'kyotei_today', 'kt_today_html' );

/** 1日分(注目レース+場ごとのレース一覧) */
function kt_day_html( $ymd, array $day, $is_top = false ) {
	if ( kt_today()->format( 'Ymd' ) === $ymd && kt_maybe_refresh_results( $day ) ) {
		$day = kt_get_day( $ymd ); // 取り込んだ結果で表示し直す
	}
	$venues = kt_venues();
	$out    = '<div class="kt-day">';
	$h      = $is_top && 'h1' === apply_filters( 'affiliate_base_site_title_tag', 'h1' ) ? 'h2' : 'h1'; // トップはテーマがサイト名をh1にしない場合だけh1
	$label  = $is_top && kt_today()->format( 'Ymd' ) === $ymd ? '今日の競艇予想<small>' . esc_html( kt_date_label( $ymd ) ) . '・全' . count( $day ) . '場</small>' : esc_html( kt_date_label( $ymd ) ) . 'の競艇予想<small>全' . count( $day ) . '場</small>';
	$out   .= '<' . $h . ' class="kt-title">' . $label . '</' . $h . '>';

	// 今日の的中(上に流れる帯)
	if ( $is_top ) {
		$out .= kt_hits_ticker_html( $day );
	}
	// 的中実績(いちばん上。集計前でも出す)
	$out .= kt_record_card_html();
	if ( $is_top && function_exists( 'kt_challenge_card_html' ) ) {
		$out .= kt_challenge_card_html();
	}

	$all = array();
	foreach ( $day as $jcd => $races ) {
		foreach ( $races as $rno => $r ) {
			$all[] = $r;
		}
	}
	// これから締切のレースを先に(終わったレースは後ろへ)
	$now      = time();
	$upcoming = fn( $r ) => ! $r['result'] && kt_deadline_ts( $r ) > $now;

	// まもなく締切(次に締切が来る3レース)
	$soon = array_values( array_filter( $all, $upcoming ) );
	usort( $soon, fn( $a, $b ) => kt_deadline_ts( $a ) <=> kt_deadline_ts( $b ) );
	if ( $soon ) {
		$out .= kt_fold( kt_soon_html( array_slice( $soon, 0, 3 ) ), true );
	}

	// おすすめの買い目: ◎の1着の見込みが高い順
	$best = $all;
	usort( $best, fn( $a, $b ) => array( $upcoming( $b ), $b['pred']['conf'] ) <=> array( $upcoming( $a ), $a['pred']['conf'] ) );
	$out .= kt_fold( kt_bets_section_html( 'おすすめの買い目', '本命◎の1着の見込みが高いレース(3連単4点)', array_slice( $best, 0, 3 ), 'best' ), true );

	// 大穴候補: 1号艇の見込みが30%未満で、◎が1号艇以外
	$ana = array_values( array_filter( $all, fn( $r ) => ( $r['pred']['prob'][1] ?? 1 ) < 0.30 && 1 !== $r['pred']['order'][0] ) );
	usort( $ana, fn( $a, $b ) => array( $upcoming( $b ), $a['pred']['prob'][1] ) <=> array( $upcoming( $a ), $b['pred']['prob'][1] ) );
	if ( $ana ) {
		$out .= kt_fold( kt_bets_section_html( '大穴候補', 'インの1号艇が弱く、外の艇に1着の見込みがあるレース', array_slice( $ana, 0, 3 ), 'ana' ), false, '<p class="kt-note">配当は高くなりやすい一方、的中しにくいレースです(過去約400レースで3連単4点の的中率は約14%)。</p>' );
	}

	// 場ごと(折りたたみ。閉じているときは次のレースだけ見せる)
	$out .= '<section class="kt-section"><h2 class="kt-h2">レース場ごとの予想<small>押すと全レースが開きます</small></h2>';
	$out .= '<p class="kt-grade-legend">勝負度: ' . kt_grade_badge( array( 'conf' => 1 ) ) . '本命が堅い ' . kt_grade_badge( array( 'conf' => KT_GRADE_CUTS['B'] ) ) . 'やや堅い ' . kt_grade_badge( array( 'conf' => KT_GRADE_CUTS['C'] ) ) . '混戦気味 ' . kt_grade_badge( array( 'conf' => 0 ) ) . '波乱含み <a href="' . esc_url( home_url( '/record/#kt-grade' ) ) . '">成績 ›</a></p>';
	foreach ( $day as $jcd => $races ) {
		$first = reset( $races );
		$next  = null;
		$hits  = 0;
		foreach ( $races as $r ) {
			if ( ! $next && ! $r['result'] && kt_deadline_ts( $r ) > $now ) {
				$next = $r;
			}
			$hits += ! empty( $r['settle']['bet_hit'] ) ? 1 : 0;
		}
		$summary = $next
			? '次は' . (int) $next['rno'] . 'R ' . esc_html( $next['program']['deadline'] ) . ' ◎' . kt_boat_html( $next['pred']['order'][0] ) . kt_grade_badge( kt_shown_pred( $next ) )
			: '本日のレースは終了' . ( $hits ? '(3連単 的中' . $hits . 'R)' : '' );
		$out .= '<details class="kt-venue-day"><summary><b>' . esc_html( $venues[ $jcd ] ) . '</b><span class="kt-venue-next">' . $summary . '</span></summary>';
		$out .= '<p class="kt-venue-event">' . esc_html( $first['program']['event'] . ' ' . $first['program']['day'] . '日目' ) . ' / <a href="' . esc_url( kt_venue_url( $jcd ) ) . '">' . esc_html( $venues[ $jcd ] ) . 'の傾向 ›</a></p><ol class="kt-races">';
		foreach ( $races as $rno => $r ) {
			$top  = $r['pred']['order'][0];
			$win  = $r['result'] ? kt_winner( $r['result'] ) : 0;
			$hit  = $r['settle']['bet_hit'] ?? false;
			$out .= '<li><a href="' . esc_url( kt_race_url( $ymd, $jcd, $rno ) ) . '" class="' . ( $r['result'] ? ( $hit ? 'is-hit' : 'is-done' ) : '' ) . '"><b>' . (int) $rno . 'R' . kt_grade_badge( kt_shown_pred( $r ) ) . '</b><span>' . esc_html( $r['program']['deadline'] ) . '</span>◎' . kt_boat_html( $top )
				. ( $win ? '<em>' . ( $hit ? '3連単 的中' : '1着は' . $win . '号艇' ) . '</em>' : '' ) . '</a></li>';
		}
		$out .= '</ol></details>';
	}
	$out .= '</section>';

	// 期待値プラスの候補(今日、または候補がある日)。トップをすっきりさせるため場の一覧の後ろに3件だけ
	if ( kt_today()->format( 'Ymd' ) === $ymd || array_filter( $all, 'kt_ev_picks_of' ) ) {
		$out .= kt_fold( ( ! function_exists( 'kt_is_member' ) || kt_is_member() || kt_today()->format( 'Ymd' ) !== $ymd ) ? kt_ev_box_html( $all ) : '<section class="kt-section kt-ev"><h2 class="kt-h2">期待値の高い買い目</h2>' . kt_member_lock_html( '期待値の高い買い目' ) . '</section>', false );
	}

	// 前後の日
	$days = kt_days( 400 );
	$i    = array_search( $ymd, $days, true );
	$out .= '<nav class="kt-pager">';
	if ( false !== $i && isset( $days[ $i + 1 ] ) ) {
		$out .= '<a href="' . esc_url( kt_day_url( $days[ $i + 1 ] ) ) . '">‹ ' . esc_html( kt_date_label( $days[ $i + 1 ] ) ) . '</a>';
	}
	$out .= '<a href="' . esc_url( home_url( '/record/' ) ) . '">的中実績</a><a href="' . esc_url( home_url( '/yusho/' ) ) . '">優勝戦</a>';
	if ( false !== $i && $i > 0 ) {
		$out .= '<a href="' . esc_url( kt_day_url( $days[ $i - 1 ] ) ) . '">' . esc_html( kt_date_label( $days[ $i - 1 ] ) ) . ' ›</a>';
	}
	$out .= '</nav>';
	return $out . '</div>';
}

/**
 * 見出しを押すと開閉できる項目にする(<section><h2>…</h2>…</section> → <details><summary><h2>…</h2></summary>…</details>)
 * $open: 最初から開いておくか。$extra: 中身の最後に足すHTML
 */
function kt_fold( $html, $open = true, $extra = '' ) {
	if ( ! preg_match( '#^<section class="([^"]*)">(<h2 class="kt-h2">.*?</h2>)#s', $html, $m ) || '</section>' !== substr( $html, -10 ) ) {
		return $html . $extra;
	}
	$body = substr( $html, strlen( $m[0] ), -10 );
	return '<details class="' . $m[1] . ' kt-fold"' . ( $open ? ' open' : '' ) . '><summary>' . $m[2] . '</summary>' . $body . $extra . '</details>';
}

/** 締切の時刻(タイムスタンプ) */
function kt_deadline_ts( array $r ) {
	$d = DateTimeImmutable::createFromFormat( 'Ymd H:i', $r['ymd'] . ' ' . $r['program']['deadline'], new DateTimeZone( 'Asia/Tokyo' ) );
	return $d ? $d->getTimestamp() : 0;
}

/** 的中実績のカード(トップの一番上) */
function kt_record_card_html() {
	$from = kt_today()->modify( '-30 day' )->format( 'Y-m-d' );
	$rec  = kt_record( $from );
	$pre  = kt_record( $from, '', 'pred2' );
	$out  = '<a class="kt-record-card" href="' . esc_url( home_url( '/record/' ) ) . '"><span class="kt-record-label">的中実績(直近30日・外れも含む全レース)</span>';
	if ( $rec['n'] ) {
		$line = fn( $label, $r ) => '<span class="kt-record-row"><em>' . esc_html( $label ) . '</em><span><b>' . kt_pct( $r['win'], $r['n'] ) . '</b>◎1着率</span><span><b>' . kt_pct( $r['hit'], $r['n'] ) . '</b>的中率</span><span><b>' . kt_pct( $r['ret'], $r['cost'] ) . '</b>回収率</span></span>';
		$out .= $line( '朝の予想', $rec ) . ( $pre['n'] ? $line( '直前予想', $pre ) : '' )
			. '<span class="kt-record-foot">朝' . number_format( $rec['n'] ) . 'レース' . ( $pre['n'] ? '・直前' . number_format( $pre['n'] ) . 'レース' : '' ) . 'の集計 / 詳しく見る ›</span>';
	} else {
		$out .= '<span class="kt-record-foot">集計を始めたところです。レースが終わるたびに自動で増えていきます ›</span>';
	}
	return $out . '</a>';
}

/** まもなく締切のレース(あと◯分は画面で毎分更新) */
function kt_soon_html( array $list ) {
	$venues = kt_venues();
	$o      = '<section class="kt-section kt-soon"><h2 class="kt-h2">まもなく締切<small>次に締切が来るレース</small></h2><ul class="kt-bet-list">';
	foreach ( $list as $r ) {
		$pd  = kt_shown_pred( $r );
		$dl  = kt_deadline_ts( $r );
		$o  .= '<li><a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ) ) . '">'
			. '<span class="kt-bet-head"><b>' . esc_html( $venues[ $r['jcd'] ] . ' ' . $r['rno'] . 'R' ) . '</b><span class="kt-countdown" data-deadline="' . (int) $dl . '">締切 ' . esc_html( $r['program']['deadline'] ) . '(あと' . max( 0, (int) ceil( ( $dl - time() ) / 60 ) ) . '分)</span>'
			. ( $r['pred2'] ? '<span class="kt-pre-badge">直前</span>' : '' )
			. '<span class="kt-pick-mark">' . kt_grade_badge( $pd ) . ' ◎' . kt_boat_html( $pd['order'][0] ) . ' ' . esc_html( number_format( 100 * $pd['conf'] ) ) . '%</span></span>'
			. '<span class="kt-bet-combos">' . implode( '', array_map( fn( $b ) => '<em>' . esc_html( $b ) . ( isset( $pd['ev'][ $b ]['odds'] ) ? '<small>' . esc_html( number_format( $pd['ev'][ $b ]['odds'], 1 ) ) . '倍</small>' : '' ) . '</em>', $pd['bets'] ) ) . '<em class="kt-simple">単複 ◎' . (int) $pd['order'][0] . '</em>' . '</span>'
			. '</a></li>';
	}
	$o .= '</ul></section>';
	$o .= '<script>(function(){function t(){var n=Date.now()/1000;document.querySelectorAll(".kt-countdown").forEach(function(e){var d=+e.dataset.deadline,m=Math.ceil((d-n)/60);e.textContent=e.textContent.replace(/(あと\d+分|締切済み)/,m>0?"あと"+m+"分":"締切済み");});}setInterval(t,30000);})();</script>';
	return $o;
}

/** テレボートの始め方の記事への案内(記事が公開されていれば) */
function kt_guide_link_html() {
	$post = get_page_by_path( 'teleboat-hajimekata', OBJECT, 'post' );
	if ( ! $post || 'publish' !== $post->post_status ) {
		return '';
	}
	return '<a class="kt-vote-guide" href="' . esc_url( get_permalink( $post ) ) . '">はじめての方へ:テレボートの始め方と、必要な指定銀行の口座 ›</a>';
}

/** 公式サイト(オッズ)と投票サイトへのボタン */
function kt_vote_links_html( array $r ) {
	if ( kt_deadline_ts( $r ) <= time() ) {
		return '';
	}
	$args = array( 'rno' => (int) $r['rno'], 'jcd' => $r['jcd'], 'hd' => $r['ymd'] );
	$odds = add_query_arg( $args, 'https://www.boatrace.jp/owpc/pc/race/odds3t' );
	$vote = apply_filters( 'kt_vote_url', 'https://www.boatrace.jp/owpc/VoteConfirm.xhtml?authAfterTrans=stay&voteTagId=commonHead', $r ); // 公式サイトの「投票」(テレボートのログイン)
	return '<div class="kt-vote"><a class="kt-vote-btn is-sub" href="' . esc_url( $odds ) . '" target="_blank" rel="noopener nofollow">公式サイトで最新オッズを見る</a>'
		. '<a class="kt-vote-btn" href="' . esc_url( $vote ) . '" target="_blank" rel="noopener nofollow">テレボート(公式のネット投票)へ</a>'
		. kt_guide_link_html()
		. '<p class="kt-note">テレボートを使うには、公式サイトでの<a href="https://www.boatrace.jp/bosyu/pc/apply/" target="_blank" rel="noopener nofollow">ネット投票会員登録</a>が必要です。舟券の購入は20歳以上の方に限られます。投票は公式サイトで、ご自身の判断で、無理のない範囲で行ってください。</p></div>';
}

/** 買い目つきのレース一覧 */
function kt_bets_section_html( $title, $sub, array $list, $kind ) {
	$venues = kt_venues();
	$o      = '<section class="kt-section kt-bets-box kt-bets-' . esc_attr( $kind ) . '"><h2 class="kt-h2">' . esc_html( $title ) . '<small>' . esc_html( $sub ) . '</small></h2><ul class="kt-bet-list">';
	foreach ( $list as $r ) {
		$pd   = kt_shown_pred( $r );
		$top  = $pd['order'][0];
		$s    = kt_shown_settle( $r );
		$o   .= '<li><a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ) ) . '">'
			. '<span class="kt-bet-head"><b>' . esc_html( $venues[ $r['jcd'] ] . ' ' . $r['rno'] . 'R' ) . '</b><span>締切 ' . esc_html( $r['program']['deadline'] ) . '</span>'
			. ( $r['pred2'] ? '<span class="kt-pre-badge">直前</span>' : '' )
			. '<span class="kt-pick-mark">' . kt_grade_badge( $pd ) . ' ◎' . kt_boat_html( $top ) . ' ' . esc_html( number_format( 100 * $pd['conf'] ) ) . '%</span></span>'
			. '<span class="kt-bet-combos">' . implode( '', array_map( fn( $b ) => '<em>' . esc_html( $b ) . ( isset( $pd['ev'][ $b ]['odds'] ) ? '<small>' . esc_html( number_format( $pd['ev'][ $b ]['odds'], 1 ) ) . '倍</small>' : '' ) . '</em>', $pd['bets'] ) ) . '<em class="kt-simple">単複 ◎' . (int) $pd['order'][0] . '</em>' . '</span>'
			. ( $s ? '<span class="kt-pick-res ' . ( $s['bet_hit'] ? 'is-hit' : '' ) . '">' . ( $s['bet_hit'] ? '的中 ' . esc_html( number_format( $s['return'] ) ) . '円' : '不的中' ) . '</span>' : '' )
			. '</a></li>';
	}
	return $o . '</ul></section>';
}

/** レースのページ */
function kt_race_html( array $r ) {
	$venues = kt_venues();
	$p      = $r['program'];
	$pred   = $r['pred'];
	$out    = '<article class="kt-race">';
	$out   .= '<h1 class="kt-title">' . esc_html( $venues[ $r['jcd'] ] . ' ' . (int) $r['rno'] . 'R' ) . '<small>' . esc_html( kt_date_label( $r['ymd'] ) . ' / ' . $p['name'] . ' / ' . $p['distance'] . 'm / 締切 ' . $p['deadline'] ) . '</small></h1>';
	$out   .= '<p class="kt-event">' . esc_html( $p['event'] . ' ' . $p['day'] . '日目' ) . ( kt_is_yusho( $r ) ? ' <span class="kt-yusho-tag">優勝戦</span>' : '' ) . '</p>';
	$out   .= '<p class="kt-reason-grade kt-race-grade">勝負度 ' . kt_grade_badge( kt_shown_pred( $r ), true ) . '<a href="#kt-reason">予想の根拠 ›</a></p>';
	$out   .= kt_race_strip_html( $r ) . kt_race_conditions_html( $r ) . kt_race_tabs_nav_html( $r );

	// ===== タブ: 予想 =====
	$out .= '<div class="kt-panel" data-panel="yosou" id="tab-yosou">';
	// 出走表+予想(各項目で6艇の中でいちばん良い数字に印)
	$col  = fn( $k ) => array_map( fn( $e ) => $e[ $k ] ?? null, $p['entries'] );
	$bnat = kt_best_boats( $col( 'nat_win' ) );
	$bloc = kt_best_boats( $col( 'loc_win' ) );
	$bmot = kt_best_boats( $col( 'motor_2' ) );
	$bpr  = kt_best_boats( $pred['prob'] ?? array() );
	$out .= '<section class="kt-section"><h2 class="kt-h2">出走表とデータ予想<small><span class="kt-best-key">○</span>は6艇の中でいちばん</small></h2><div class="kt-table-wrap"><table class="kt-entries"><thead><tr><th>枠</th><th>選手</th><th>全国<br>勝率</th><th>当地<br>勝率</th><th>モーター<br>2連率</th><th>予想</th></tr></thead><tbody>';
	foreach ( $p['entries'] as $b => $e ) {
		$mark = $pred['marks'][ $b ] ?? '';
		$out .= '<tr class="' . ( $mark ? 'has-mark' : '' ) . '"><td>' . kt_boat_html( $b ) . '</td>'
			. '<td class="kt-racer"><b>' . kt_racer_link( $e['toban'], $e['name'] ) . '</b><span>' . esc_html( $e['class'] . ' / ' . $e['branch'] . ' / ' . $e['age'] . '歳 / ' . $e['toban'] ) . '</span></td>'
			. kt_best_td( esc_html( number_format( $e['nat_win'], 2 ) ), in_array( $b, $bnat, true ) )
			. kt_best_td( esc_html( $e['loc_win'] > 0 ? number_format( $e['loc_win'], 2 ) : '-' ), in_array( $b, $bloc, true ) )
			. kt_best_td( esc_html( number_format( $e['motor_2'], 1 ) ), in_array( $b, $bmot, true ), '<small>No.' . (int) $e['motor_no'] . '</small>' )
			. '<td class="kt-mark"><b>' . esc_html( $mark ) . '</b><small' . ( in_array( $b, $bpr, true ) ? ' class="kt-bv"' : '' ) . '>' . esc_html( number_format( 100 * ( $pred['prob'][ $b ] ?? 0 ) ) ) . '%</small></td></tr>';
	}
	$out .= '</tbody></table></div>';
	$out .= '<p class="kt-bets"><b>データ上の買い目(3連単4点)</b>' . esc_html( implode( ' / ', $pred['bets'] ) ) . '</p>';
	$out .= '<p class="kt-bets kt-bets-simple"><b>堅く行くなら(単勝・複勝)</b>単勝 ◎' . (int) $pred['order'][0] . '号艇 / 複勝 ◎' . (int) $pred['order'][0] . '号艇</p>';
	$out .= '<p class="kt-note">%は、その場の枠ごとの強さ(過去の結果から。データが少ない場は全国平均に寄せています)・全国と当地の勝率・級別・モーターの2連対率から計算した1着の見込みです(朝の予想)。展示航走や当日の気象は含みません。的中や利益を保証するものではありません。</p></section>';
	$out .= str_replace( '<section class="kt-section kt-reason">', '<section class="kt-section kt-reason" id="kt-reason">', kt_reason_html( $r ) );
	$out .= kt_tenkai_html( $r );
	$mv   = function_exists( 'kt_mv_html' ) ? kt_mv_html( $r ) : '';
	$out .= ( $r['result'] ? '' : $mv ) . '</div>';

	// ===== タブ: 直前・展示 =====
	$bp   = kt_prerace_html( $r ) . kt_st_chart_html( $r );
	$out .= '<div class="kt-panel" data-panel="before" id="tab-before">' . ( '' !== $bp ? $bp : '<p class="kt-note">このレースは、展示の情報を取り込めなかったため直前予想がありません。</p>' ) . '</div>';
	$vote = kt_vote_links_html( $r );

	// ===== タブ: 結果 =====
	$out .= '<div class="kt-panel" data-panel="result" id="tab-result">';
	if ( ! $r['result'] ) {
		$out .= '<p class="kt-note">レースが終わると、着順・決まり手・払戻金と、予想が当たったかどうかをここに出します。</p>';
	}
	if ( $r['result'] ) {
		$res  = $r['result'];
		$s    = $r['settle'] ?? array();
		[ $combo, $yen ] = kt_trifecta( $res );
		$out .= '<section class="kt-section"><h2 class="kt-h2">結果</h2><p class="kt-weather">' . esc_html( $res['weather'] . ' / 風 ' . $res['wind']['dir'] . ' ' . $res['wind']['m'] . 'm / 波 ' . $res['wave'] . 'cm' ) . '</p>';
		$out .= '<div class="kt-table-wrap"><table class="kt-result"><thead><tr><th>着</th><th>艇</th><th>進入</th><th>ST</th><th>展示</th></tr></thead><tbody>';
		foreach ( $res['order'] as $o ) {
			$out .= '<tr><td>' . esc_html( $o['place'] ) . '</td><td>' . kt_boat_html( $o['boat'] ) . ' ' . esc_html( $p['entries'][ $o['boat'] ]['name'] ?? '' ) . '</td><td>' . esc_html( $o['course'] ?? '-' ) . '</td><td>' . esc_html( $o['st'] ) . '</td><td>' . esc_html( null !== ( $o['exhibit'] ?? null ) ? number_format( $o['exhibit'], 2 ) : '-' ) . '</td></tr>';
		}
		$out .= '</tbody></table></div>';
		$names = array( 'sanrentan' => '3連単', 'sanrenpuku' => '3連複', 'nirentan' => '2連単', 'nirenpuku' => '2連複', 'tansho' => '単勝' );
		$out  .= '<dl class="kt-payouts">';
		foreach ( $names as $k => $label ) {
			foreach ( (array) ( $res['payouts'][ $k ] ?? array() ) as $pp ) {
				$out .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $pp['combo'] ) . '<b>' . esc_html( number_format( $pp['yen'] ) ) . '円</b></dd></div>';
			}
		}
		$out .= '</dl>';
		$out .= '<p class="kt-verdict ' . ( ! empty( $s['bet_hit'] ) ? 'is-hit' : '' ) . '">' . ( ! empty( $s['bet_hit'] ) ? '3連単 的中(' . esc_html( $combo ) . ' ' . esc_html( number_format( $yen ) ) . '円)' : 'データ予想の3連単は不的中' ) . ' / 本命◎は' . ( ! empty( $s['win_hit'] ) ? '1着' : '1着ならず' ) . '</p>' . kt_chara_result_html( $r ) . '</section>';
	}
	$out .= ( $r['result'] ? $mv : '' ) . '</div>' . $vote . kt_race_tabs_js();

	// 同じ場のほかのレース(上の帯と同じ。下まで読んだ人向け)
	$out .= kt_race_strip_html( $r ) . '<p class="kt-more"><a href="' . esc_url( kt_venue_url( $r['jcd'] ) ) . '">' . esc_html( $venues[ $r['jcd'] ] ) . 'の傾向を見る ›</a> <a href="' . esc_url( kt_day_url( $r['ymd'] ) ) . '">この日の全レース ›</a></p>';
	return $out . '</article>';
}

/** レース場の紹介文(docs/kyotei/venues/{場}.md → venue-data.php) */
function kt_venue_intro( $jcd ) {
	static $data = null;
	if ( null === $data ) {
		$f    = dirname( __DIR__ ) . '/venue-data.php';
		$data = is_readable( $f ) ? (array) include $f : array();
	}
	return $data[ $jcd ] ?? null;
}

/** レース場の傾向(保存している結果から集計) */
function kt_venue_stats( $jcd ) {
	global $wpdb;
	$key    = 'kt_venue_' . $jcd;
	$cached = get_transient( $key );
	if ( false !== $cached ) {
		return $cached;
	}
	$rows = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT result FROM ' . kt_table() . ' WHERE jcd = %s AND result IS NOT NULL', $jcd ) ); // phpcs:ignore WordPress.DB
	$st   = array( 'n' => 0, 'course_win' => array_fill( 1, 6, 0 ), 'course_n' => array_fill( 1, 6, 0 ), 'tri_sum' => 0, 'tri_n' => 0, 'tri_big' => 0 );
	foreach ( $rows as $json ) {
		$res = json_decode( $json, true );
		if ( empty( $res['order'] ) ) {
			continue;
		}
		++$st['n'];
		foreach ( $res['order'] as $o ) {
			if ( ! empty( $o['course'] ) ) {
				++$st['course_n'][ $o['course'] ];
				if ( 1 === $o['place'] ) {
					++$st['course_win'][ $o['course'] ];
				}
			}
		}
		[ , $yen ] = kt_trifecta( $res );
		if ( $yen ) {
			$st['tri_sum'] += $yen;
			++$st['tri_n'];
			if ( $yen >= 10000 ) {
				++$st['tri_big'];
			}
		}
	}
	set_transient( $key, $st, 6 * HOUR_IN_SECONDS );
	return $st;
}

function kt_venue_html( $jcd ) {
	$vn  = kt_venues()[ $jcd ];
	$st  = kt_venue_stats( $jcd );
	$out = '<article class="kt-venue"><h1 class="kt-title">' . esc_html( $vn ) . '競艇の特徴と予想<small>ボートレース' . esc_html( $vn ) . '</small></h1>';
	// 開催中・直近のレースの予想(いちばん上に。「◯◯ 競艇 予想」で来た人向け)
	foreach ( kt_days( 3 ) as $ymd ) {
		$races = kt_get_day( $ymd )[ $jcd ] ?? array();
		if ( $races ) {
			$out .= '<section class="kt-section"><h2 class="kt-h2">' . esc_html( kt_date_label( $ymd ) ) . 'の' . esc_html( $vn ) . 'の予想</h2><nav class="kt-race-nav">';
			foreach ( $races as $rno => $r ) {
				$out .= '<a href="' . esc_url( kt_race_url( $ymd, $jcd, $rno ) ) . '">' . (int) $rno . 'R</a>';
			}
			$out .= '</nav></section>';
		}
	}
	$out  .= kt_points_preview_html( $jcd );
	$intro = kt_venue_intro( $jcd );
	if ( $intro && $intro['feature'] ) {
		$out .= '<section class="kt-section kt-venue-intro"><h2 class="kt-h2">' . esc_html( $vn ) . 'の特徴</h2>' . wp_kses_post( $intro['feature'] );
		if ( $intro['points'] ) {
			$out .= '<p class="kt-points-label">予想のポイント</p><ul class="kt-points">';
			foreach ( $intro['points'] as $pt ) {
				$out .= '<li>' . esc_html( $pt ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</section>';
	}
	if ( $st['n'] ) {
		$out .= '<p class="kt-lead">当サイトが記録した' . number_format( $st['n'] ) . 'レースの結果から集計しています(記録期間が長くなるほど、数字は安定します)。</p>';
		$out .= '<section class="kt-section"><h2 class="kt-h2">コース別の1着率</h2><table class="kt-course"><tbody>';
		for ( $c = 1; $c <= 6; $c++ ) {
			$rate = $st['course_n'][ $c ] ? $st['course_win'][ $c ] / $st['course_n'][ $c ] : 0;
			$out .= '<tr><th>' . kt_boat_html( $c ) . ' ' . $c . 'コース</th><td><span class="kt-bar" style="width:' . esc_attr( round( 100 * $rate ) ) . '%"></span></td><td>' . esc_html( kt_pct( $st['course_win'][ $c ], $st['course_n'][ $c ] ) ) . '</td></tr>';
		}
		$out .= '</tbody></table></section>';
		$out .= '<section class="kt-section"><h2 class="kt-h2">配当の傾向</h2><dl class="kt-stats"><div><dt>3連単の平均配当</dt><dd>' . esc_html( $st['tri_n'] ? number_format( $st['tri_sum'] / $st['tri_n'] ) . '円' : '-' ) . '</dd></div>'
			. '<div><dt>3連単が1万円以上になった割合</dt><dd>' . esc_html( kt_pct( $st['tri_big'], $st['tri_n'] ) ) . '</dd></div></dl></section>';
		$rec  = kt_record( '', $jcd );
		$out .= '<section class="kt-section"><h2 class="kt-h2">' . esc_html( $vn ) . 'でのデータ予想の成績</h2><dl class="kt-stats"><div><dt>本命◎の1着率</dt><dd>' . esc_html( kt_pct( $rec['win'], $rec['n'] ) ) . '</dd></div><div><dt>3連単4点の回収率</dt><dd>' . esc_html( kt_pct( $rec['ret'], $rec['cost'] ) ) . '</dd></div></dl></section>';
	} else {
		$out .= '<p class="kt-lead">まだ結果のデータがありません。開催が始まると、毎日自動で集計します。</p>';
	}
	$out .= '<section class="kt-section"><h2 class="kt-h2">ほかのレース場</h2><p class="kt-more"><a href="' . esc_url( home_url( '/venue/' ) ) . '">24場の一覧で比べる ›</a></p><nav class="kt-venue-nav">';
	foreach ( kt_venues() as $j => $n ) {
		if ( $j !== $jcd ) {
			$out .= '<a href="' . esc_url( kt_venue_url( $j ) ) . '">' . esc_html( $n ) . '</a>';
		}
	}
	return $out . '</nav></section></article>';
}

function kt_venues_index_html() {
	$out  = '<article class="kt-venues"><h1 class="kt-title">全国24競艇場の特徴と傾向</h1>';
	$out .= '<p class="kt-lead">当サイトが記録したレース結果から、レース場ごとの1コースの1着率と3連単の平均配当を集計しています。場名を押すと、コース別の成績や特徴を見られます。</p>';
	$out .= '<div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>レース場</th><th>1コース1着率</th><th>3連単平均</th><th>記録数</th></tr></thead><tbody>';
	foreach ( kt_venues() as $jcd => $vn ) {
		$st   = kt_venue_stats( $jcd );
		$out .= '<tr><td><a href="' . esc_url( kt_venue_url( $jcd ) ) . '">' . esc_html( $vn ) . '</a></td><td>' . esc_html( kt_pct( $st['course_win'][1], $st['course_n'][1] ) ) . '</td><td>' . esc_html( $st['tri_n'] ? number_format( $st['tri_sum'] / $st['tri_n'] ) . '円' : '-' ) . '</td><td>' . number_format( $st['n'] ) . '</td></tr>';
	}
	return $out . '</tbody></table></div></article>';
}

function kt_record_html() {
	$all  = kt_record();
	$m30  = kt_record( kt_today()->modify( '-30 day' )->format( 'Y-m-d' ) );
	$out  = '<article class="kt-record"><h1 class="kt-title">予想の的中実績</h1>';
	$out .= '<p class="kt-lead">競艇解析のデータ予想は、番組表が出た時点で計算して保存し、あとから書き換えません。下の数字は、<b>締切前に予想を保存したレースすべて(外れも含む)</b>の集計です。展示タイムとオッズを加えた「直前予想」(締切の約10分前)も、締切前に保存したものだけを別に集計しています。3連単は予想の4点(2026年12月28日までは「◎-○▲-○▲△」、それ以降は見込みの高い順の4点)を各100円で、単勝・複勝は◎を各100円で買った場合として計算しています。</p>';
	$box  = function ( $title, $r ) {
		return '<section class="kt-section"><h2 class="kt-h2">' . esc_html( $title ) . '<small>' . number_format( $r['n'] ) . 'レース</small></h2><dl class="kt-stats">'
			. '<div><dt>本命◎の1着率</dt><dd>' . esc_html( kt_pct( $r['win'], $r['n'] ) ) . '</dd></div>'
			. '<div><dt>3連単4点の的中率</dt><dd>' . esc_html( kt_pct( $r['hit'], $r['n'] ) ) . '</dd></div>'
			. '<div><dt>3連単4点の回収率</dt><dd>' . esc_html( kt_pct( $r['ret'], $r['cost'] ) ) . '</dd></div>'
			. ( isset( $r['tan_ret'] ) ? '<div><dt>単勝◎の的中率</dt><dd>' . esc_html( kt_pct( $r['tan_hit'], $r['n'] ) ) . '</dd></div>'
				. '<div><dt>単勝◎の回収率</dt><dd>' . esc_html( kt_pct( $r['tan_ret'], 100 * $r['n'] ) ) . '</dd></div>'
				. '<div><dt>複勝◎の的中率</dt><dd>' . esc_html( kt_pct( $r['fuku_hit'], $r['n'] ) ) . '</dd></div>'
				. '<div><dt>複勝◎の回収率</dt><dd>' . esc_html( kt_pct( $r['fuku_ret'], 100 * $r['n'] ) ) . '</dd></div>' : '' )
			. '</dl></section>';
	};
	if ( ! $all['n'] ) {
		$out .= '<p class="kt-notice">集計中です。レースが終わると、毎日自動で増えていきます。</p>';
	}
	$out .= $box( '直近30日', $m30 );
	$out .= $box( '全期間', $all );
	// 朝の予想と直前予想の比べ表
	$from  = kt_today()->modify( '-30 day' )->format( 'Y-m-d' );
	$pre30 = kt_record( $from, '', 'pred2' );
	$preal = kt_record( '', '', 'pred2' );
	$row   = fn( $label, $r ) => '<tr><th>' . esc_html( $label ) . '</th><td>' . number_format( $r['n'] ) . '</td><td>' . esc_html( kt_pct( $r['win'], $r['n'] ) ) . '</td><td>' . esc_html( kt_pct( $r['hit'], $r['n'] ) ) . '</td><td><b>' . esc_html( kt_pct( $r['ret'], $r['cost'] ) ) . '</b></td></tr>';
	$out  .= '<section class="kt-section"><h2 class="kt-h2">朝の予想と直前予想の比べ<small>3連単4点・各100円</small></h2><div class="kt-table-wrap"><table class="kt-months kt-compare"><thead><tr><th></th><th>レース</th><th>◎1着率</th><th>的中率</th><th>回収率</th></tr></thead><tbody>'
		. '<tr class="kt-compare-head"><td colspan="5">直近30日</td></tr>' . $row( '朝の予想', $m30 ) . $row( '直前予想', $pre30 )
		. '<tr class="kt-compare-head"><td colspan="5">全期間</td></tr>' . $row( '朝の予想', $all ) . $row( '直前予想', $preal )
		. '</tbody></table></div><p class="kt-note">朝の予想は前日の夜〜当日の朝に、直前予想は締切の約10分前(展示航走のあと)に保存したものです。直前予想ができなかったレースは、直前予想の数に入りません。</p></section>';
	$srow  = fn( $label, $r ) => '<tr><th>' . esc_html( $label ) . '</th><td>' . number_format( $r['n'] ) . '</td><td>' . esc_html( kt_pct( $r['tan_hit'] ?? 0, $r['n'] ) ) . '</td><td><b>' . esc_html( kt_pct( $r['tan_ret'] ?? 0, 100 * $r['n'] ) ) . '</b></td><td>' . esc_html( kt_pct( $r['fuku_hit'] ?? 0, $r['n'] ) ) . '</td><td><b>' . esc_html( kt_pct( $r['fuku_ret'] ?? 0, 100 * $r['n'] ) ) . '</b></td></tr>';
	$out  .= '<section class="kt-section"><h2 class="kt-h2">単勝・複勝(◎を各100円)<small>堅く行く買い方の成績</small></h2><div class="kt-table-wrap"><table class="kt-months kt-compare"><thead><tr><th></th><th>レース</th><th>単勝的中率</th><th>単勝回収率</th><th>複勝的中率</th><th>複勝回収率</th></tr></thead><tbody>'
		. '<tr class="kt-compare-head"><td colspan="6">直近30日</td></tr>' . $srow( '朝の予想', $m30 ) . $srow( '直前予想', $pre30 )
		. '<tr class="kt-compare-head"><td colspan="6">全期間</td></tr>' . $srow( '朝の予想', $all ) . $srow( '直前予想', $preal )
		. '</tbody></table></div><p class="kt-note">複勝は、◎が2着までに入れば的中です。</p></section>';
	$out .= kt_insight_record_html();
	$nr = kt_note_record();
	if ( $nr['n'] ) {
		$out .= $box( 'note掲載レース(全期間)', $nr );
	}
		if ( ! empty( $all['ana']['n'] ) ) {
		$out .= $box( '大穴候補のレースだけ(全期間)', $all['ana'] );
	}
	if ( $all['months'] ) {
		$out .= '<section class="kt-section"><h2 class="kt-h2">月ごとの成績</h2><div class="kt-table-wrap"><table class="kt-months"><thead><tr><th>月</th><th>レース</th><th>◎1着率</th><th>3連単的中率</th><th>回収率</th></tr></thead><tbody>';
		foreach ( $all['months'] as $m => $r ) {
			$out .= '<tr><td>' . esc_html( str_replace( '-', '年', $m ) . '月' ) . '</td><td>' . number_format( $r['n'] ) . '</td><td>' . esc_html( kt_pct( $r['win'], $r['n'] ) ) . '</td><td>' . esc_html( kt_pct( $r['hit'], $r['n'] ) ) . '</td><td>' . esc_html( kt_pct( $r['ret'], $r['cost'] ) ) . '</td></tr>';
		}
		$out .= '</tbody></table></div></section>';
	}
	$out .= '<section class="kt-section"><h2 class="kt-h2">日ごとの予想と結果</h2><nav class="kt-venue-nav">';
	foreach ( kt_days( 30 ) as $ymd ) {
		$out .= '<a href="' . esc_url( kt_day_url( $ymd ) ) . '">' . esc_html( kt_date_label( $ymd ) ) . '</a>';
	}
	$out .= '</nav></section>';
	$out .= '<p class="kt-note">回収率は過去の結果で、これからの成績を保証するものではありません。舟券の購入は20歳以上の方に限られます。</p>';
	return $out . '</article>';
}

/* ==================================================================
 * サイトマップ
 * ================================================================== */

function kt_sitemap_urls() {
	$urls = array( home_url( '/record/' ), home_url( '/venue/' ) );
	foreach ( array_keys( kt_venues() ) as $j ) {
		$urls[] = kt_venue_url( $j );
	}
	$urls = array_merge( $urls, (array) apply_filters( 'kt_sitemap_urls', array() ) );
	foreach ( kt_days( 30 ) as $i => $ymd ) {
		$urls[] = kt_day_url( $ymd );
		if ( $i < 1 ) { // レースのページは直近の1日分だけ(古い日は日別ページからたどれる。自動ページを増やしすぎない)
			foreach ( kt_get_day( $ymd ) as $jcd => $races ) {
				foreach ( array_keys( $races ) as $rno ) {
					$urls[] = kt_race_url( $ymd, $jcd, $rno );
				}
			}
		}
	}
	return $urls;
}

add_action(
	'init',
	function () {
		if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		$provider = new class() extends WP_Sitemaps_Provider {
			public function __construct() {
				$this->name        = 'kyotei';
				$this->object_type = 'kyotei';
			}
			public function get_url_list( $page_num, $object_subtype = '' ) {
				return array_map( fn( $u ) => array( 'loc' => $u ), kt_sitemap_urls() );
			}
			public function get_max_num_pages( $object_subtype = '' ) {
				return 1;
			}
		};
		wp_register_sitemap_provider( 'kyotei', $provider );
	},
	20
);
