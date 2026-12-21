<?php
/**
 * 見やすさ・使いやすさのための機能
 *   /search/   絞り込み検索(価格を記録している作品から、割引率・価格・収録時間・評価・ジャンルで絞る)
 *   /mylist/   お気に入りと最近見た作品(ブラウザの中だけに保存。会員登録なし)
 *   作品ページのサンプル動画(FANZA公式のサンプル動画プレイヤー。押したときだけ読み込む)
 *   「よく見られている作品」(作品ページの閲覧とFANZAへのクリックを日ごとに数える)
 *   作品カードのお気に入りボタン・収録時間・サンプル動画の印
 */

defined( 'ABSPATH' ) || exit;

const FZ_HITS_DAYS = 3; // 「よく見られている」の集計日数

/* ------------------------------------------------------------------
 * 共通
 * ------------------------------------------------------------------ */

/** 収録時間(分)。動画以外・不明は 0 */
function fz_item_minutes( $item ) {
	$v = trim( (string) ( $item['volume'] ?? '' ) );
	if ( '' === $v || 'videoa' !== fz_item_floor_key( $item ) ) {
		return 0;
	}
	if ( preg_match( '/^(\d+):(\d{2})(?::\d{2})?$/', $v, $m ) ) {
		return (int) $m[1] * 60 + (int) $m[2];
	}
	return ctype_digit( $v ) ? (int) $v : 0;
}

/** FANZA公式のサンプル動画プレイヤーのURL(なければ空) */
function fz_item_movie_url( $item ) {
	$m = $item['sampleMovieURL'] ?? null;
	if ( ! is_array( $m ) ) {
		return '';
	}
	foreach ( array( 'size_720_480', 'size_644_414', 'size_560_360', 'size_476_306' ) as $k ) {
		if ( ! empty( $m[ $k ] ) ) {
			return preg_replace( '#^http://#', 'https://', (string) $m[ $k ] );
		}
	}
	return '';
}

/** お気に入りボタン(カードと作品ページ) */
function fz_fav_button_html( $item, $page_url, $big = false ) {
	$cid = (string) ( $item['content_id'] ?? '' );
	if ( '' === $cid ) {
		return '';
	}
	$img = $item['imageURL']['large'] ?? ( $item['imageURL']['list'] ?? '' );
	return '<button type="button" class="fz-fav' . ( $big ? ' fz-fav-big' : '' ) . '" aria-pressed="false" aria-label="お気に入りに追加"'
		. ' data-cid="' . esc_attr( $cid ) . '" data-title="' . esc_attr( wp_trim_words( $item['title'] ?? '', 40, '…' ) ) . '"'
		. ' data-img="' . esc_attr( $img ) . '" data-url="' . esc_attr( $page_url ) . '">'
		. '<span class="fz-fav-icon" aria-hidden="true">♡</span>' . ( $big ? '<span class="fz-fav-label">お気に入り</span>' : '' ) . '</button>';
}

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_script( 'fanza-connector', plugins_url( 'assets/fanza.js', FZ_PLUGIN_FILE ), array(), FZ_VERSION, true );
		wp_localize_script(
			'fanza-connector',
			'fzConf',
			array(
				'hit'    => rest_url( 'fanza/v1/hit' ),
				'mylist' => home_url( '/mylist/' ),
			)
		);
	}
);

/* ------------------------------------------------------------------
 * ページ(/search/ /mylist/)
 * ------------------------------------------------------------------ */

add_action(
	'init',
	function () {
		add_rewrite_rule( '^search/?$', 'index.php?fz_view=search', 'top' );
		add_rewrite_rule( '^mylist/?$', 'index.php?fz_view=mylist', 'top' );
	},
	9 // pages.php の書き換えルールの反映(優先度10)より前に登録する
);

function fz_extra_view( $view ) {
	if ( 'goods' === $view ) {
		return array( 'view' => 'goods', 'indexed' => true );
	}
	if ( 'mylist' === $view ) {
		return array( 'view' => 'mylist', 'indexed' => false );
	}
	if ( 'search' === $view ) {
		// 条件なしの /search/ だけを検索エンジンに登録する
		$q = array_filter( fz_search_args(), fn( $v ) => '' !== $v && 0 !== $v );
		unset( $q['sort'] );
		return array( 'view' => 'search', 'indexed' => ! $q );
	}
	return null;
}

function fz_extra_view_url( array $v ) {
	return in_array( $v['view'], array( 'search', 'mylist', 'goods' ), true ) ? home_url( '/' . $v['view'] . '/' ) : null;
}

function fz_extra_view_meta( array $v ) {
	switch ( $v['view'] ) {
		case 'search':
			return array(
				'title' => '作品を絞り込んで探す|割引率・価格・収録時間・評価で検索',
				'desc'  => 'FANZAの人気作品・新作を、割引率・価格・収録時間・レビューの評価・ジャンルで絞り込んで探せます。毎朝の価格の記録をもとに、いまの価格で並べ替えできます。',
				'crumb' => array( array( '', '絞り込み検索' ) ),
			);
		case 'goods':
			return array(
				'title' => 'アダルトグッズの人気ランキング・新作|FANZA通販',
				'desc'  => 'FANZA通販で売れているアダルトグッズを、人気ランキング・新着・評価の高い順にまとめています。',
				'crumb' => array( array( '', 'アダルトグッズ' ) ),
			);
		case 'mylist':
			return array(
				'title' => 'お気に入りと最近見た作品',
				'desc'  => 'お気に入りに入れた作品と、最近見た作品の一覧です。このブラウザの中だけに保存しています。',
				'crumb' => array( array( '', 'お気に入り・履歴' ) ),
			);
	}
	return null;
}

function fz_extra_view_html( array $v ) {
	switch ( $v['view'] ) {
		case 'search':
			return fz_search_page_html();
		case 'mylist':
			return fz_mylist_page_html();
		case 'goods':
			return fz_goods_page_html();
	}
	return null;
}

/* ------------------------------------------------------------------
 * 絞り込み検索
 * ------------------------------------------------------------------ */

function fz_search_sorts() {
	return array(
		'popular' => 'レビューの多い順',
		'off'     => '割引率の高い順',
		'cheap'   => '安い順',
		'new'     => '新しい順',
		'review'  => '評価の高い順',
		'long'    => '収録時間の長い順',
	);
}

/** 検索の条件(URLのクエリから) */
function fz_search_args() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$g     = fn( $k ) => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $k ] ) ) : '';
	$floor = $g( 'floor' );
	$sort  = $g( 'sort' );
	return array(
		'q'      => mb_substr( $g( 'q' ), 0, 50 ),
		'floor'  => in_array( $floor, fz_floors(), true ) ? $floor : '',
		'genre'  => ctype_digit( $g( 'genre' ) ) ? $g( 'genre' ) : '',
		'off'    => min( 90, max( 0, (int) $g( 'off' ) ) ),
		'max'    => max( 0, (int) $g( 'max' ) ),
		'min'    => max( 0, (int) $g( 'min' ) ),
		'review' => in_array( $g( 'review' ), array( '3', '3.5', '4', '4.5' ), true ) ? $g( 'review' ) : '',
		'sort'   => isset( fz_search_sorts()[ $sort ] ) ? $sort : 'popular',
	);
	// phpcs:enable
}

/** 作品の検索用の文字(作品名・出演者・メーカー・作者・品番) */
function fz_item_haystack( $item ) {
	$parts = array( $item['title'] ?? '', $item['content_id'] ?? '', $item['maker_product'] ?? '' );
	foreach ( array( 'actress', 'maker', 'author', 'series', 'label', 'genre' ) as $k ) {
		$parts = array_merge( $parts, array_column( (array) ( $item['iteminfo'][ $k ] ?? array() ), 'name' ) );
	}
	return mb_strtolower( implode( ' ', $parts ) );
}

/**
 * 条件に合う作品(価格の記録から)
 * @return array 行(price, list_price, off, item)
 */
function fz_search_rows( array $a ) {
	$words = array_filter( preg_split( '/[\s ]+/u', mb_strtolower( $a['q'] ) ) );
	$out   = array();
	foreach ( fz_pt_snapshot()['rows'] as $r ) {
		$it = $r['item'];
		$fk = fz_item_floor_key( $it );
		if ( $a['floor'] && $fk !== $a['floor'] ) {
			continue;
		}
		$r['off'] = fz_pt_off_rate( $r['price'], $r['list_price'] );
		$r['min'] = fz_item_minutes( $it );
		$r['rev'] = (float) ( $it['review']['average'] ?? 0 );
		$r['cnt'] = (int) ( $it['review']['count'] ?? 0 );
		if ( $a['off'] && $r['off'] < $a['off'] ) {
			continue;
		}
		if ( $a['max'] && $r['price'] > $a['max'] ) {
			continue;
		}
		if ( $a['min'] && $r['min'] < $a['min'] ) {
			continue;
		}
		if ( $a['review'] && $r['rev'] < (float) $a['review'] ) {
			continue;
		}
		if ( $a['genre'] && ! in_array( $a['genre'], array_map( 'strval', array_column( (array) ( $it['iteminfo']['genre'] ?? array() ), 'id' ) ), true ) ) {
			continue;
		}
		if ( $words ) {
			$hay = fz_item_haystack( $it );
			foreach ( $words as $w ) {
				if ( false === mb_strpos( $hay, $w ) ) {
					continue 2;
				}
			}
		}
		$out[] = $r;
	}
	$cmp = array(
		'popular' => fn( $x, $y ) => array( $y['cnt'], $y['rev'] ) <=> array( $x['cnt'], $x['rev'] ),
		'off'     => fn( $x, $y ) => array( $y['off'], $x['price'] ) <=> array( $x['off'], $y['price'] ),
		'cheap'   => fn( $x, $y ) => array( $x['price'], $y['off'] ) <=> array( $y['price'], $x['off'] ),
		'new'     => fn( $x, $y ) => strcmp( (string) ( $y['item']['date'] ?? '' ), (string) ( $x['item']['date'] ?? '' ) ),
		'review'  => fn( $x, $y ) => array( $y['rev'], $y['cnt'] ) <=> array( $x['rev'], $x['cnt'] ),
		'long'    => fn( $x, $y ) => array( $y['min'], $y['cnt'] ) <=> array( $x['min'], $x['cnt'] ),
	);
	usort( $out, $cmp[ $a['sort'] ] );
	return $out;
}

/** 記録にある作品に多いジャンル(売り場ごと) */
function fz_search_genres( $floor ) {
	$key  = 'fz_search_genres_' . ( $floor ?: 'all' );
	$list = get_transient( $key );
	if ( is_array( $list ) ) {
		return $list;
	}
	$count = array();
	$names = array();
	foreach ( fz_pt_snapshot()['rows'] as $r ) {
		if ( $floor && fz_item_floor_key( $r['item'] ) !== $floor ) {
			continue;
		}
		foreach ( (array) ( $r['item']['iteminfo']['genre'] ?? array() ) as $g ) {
			$id = (string) ( $g['id'] ?? '' );
			if ( '' !== $id ) {
				$count[ $id ] = ( $count[ $id ] ?? 0 ) + 1;
				$names[ $id ] = (string) ( $g['name'] ?? '' );
			}
		}
	}
	arsort( $count );
	$list = array();
	foreach ( array_slice( $count, 0, 60, true ) as $id => $n ) {
		$list[ (string) $id ] = array( 'name' => $names[ $id ], 'count' => $n );
	}
	set_transient( $key, $list, 6 * HOUR_IN_SECONDS );
	return $list;
}

function fz_search_select_html( $name, $label, array $opts, $cur ) {
	$out = '<label class="fz-filter"><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $name ) . '">';
	foreach ( $opts as $v => $t ) {
		$out .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $cur, (string) $v, false ) . '>' . esc_html( $t ) . '</option>';
	}
	return $out . '</select></label>';
}

function fz_search_page_html() {
	$a     = fz_search_args();
	$cat   = fz_floor_catalog();
	$multi = count( fz_floors() ) > 1;
	$per   = 40;
	$page  = max( 1, (int) ( $_GET['pg'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$out  = '<article class="fz-profile fz-search">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">作品を絞り込んで探す</h1><p class="fz-profile-ruby">割引率・価格・収録時間・評価・ジャンル</p></div></header>';
	if ( ! fz_pt_snapshot()['date'] ) {
		return $out . '<p class="fz-note">価格の記録がまだありません。翌朝の自動取得のあとに使えるようになります。</p></article>';
	}

	$out .= '<form class="fz-filters" method="get" action="' . esc_url( home_url( '/search/' ) ) . '">';
	$out .= '<label class="fz-filter fz-filter-q"><span>キーワード</span><input type="search" name="q" value="' . esc_attr( $a['q'] ) . '" placeholder="作品名・女優名・メーカー・品番"></label>';
	if ( $multi ) {
		$fo = array( '' => 'すべて' );
		foreach ( fz_floors() as $fk ) {
			$fo[ $fk ] = $cat[ $fk ]['label'];
		}
		$out .= fz_search_select_html( 'floor', '売り場', $fo, $a['floor'] );
	}
	$go = array( '' => 'すべて' );
	foreach ( fz_search_genres( $a['floor'] ) as $id => $g ) {
		$go[ $id ] = $g['name'] . '(' . $g['count'] . ')';
	}
	if ( $a['genre'] && ! isset( $go[ $a['genre'] ] ) ) {
		$a['genre'] = '';
	}
	$out .= fz_search_select_html( 'genre', 'ジャンル', $go, $a['genre'] );
	$out .= fz_search_select_html( 'off', '割引率', array( 0 => '指定なし', 10 => '10%以上', 30 => '30%以上', 50 => '50%以上', 70 => '70%以上' ), $a['off'] );
	$out .= fz_search_select_html( 'max', '価格', array( 0 => '指定なし', 300 => '300円以下', 500 => '500円以下', 1000 => '1,000円以下', 2000 => '2,000円以下', 3000 => '3,000円以下' ), $a['max'] );
	if ( ! $multi || 'videoa' === $a['floor'] || '' === $a['floor'] ) {
		$out .= fz_search_select_html( 'min', '収録時間', array( 0 => '指定なし', 60 => '60分以上', 120 => '120分以上', 180 => '180分以上', 240 => '240分以上' ), $a['min'] );
	}
	$out .= fz_search_select_html( 'review', '評価', array( '' => '指定なし', '3' => '★3以上', '3.5' => '★3.5以上', '4' => '★4以上', '4.5' => '★4.5以上' ), $a['review'] );
	$out .= fz_search_select_html( 'sort', '並び順', fz_search_sorts(), $a['sort'] );
	$out .= '<div class="fz-filter-actions"><button type="submit">この条件で探す</button><a href="' . esc_url( home_url( '/search/' ) ) . '">条件をクリア</a></div>';
	$out .= '</form>';

	$rows  = fz_search_rows( $a );
	$total = count( $rows );
	$pages = max( 1, (int) ceil( $total / $per ) );
	$page  = min( $page, $pages );
	$items = array_column( array_slice( $rows, ( $page - 1 ) * $per, $per ), 'item' );

	$out .= '<p class="fz-search-count"><b>' . number_format( $total ) . '</b>作品' . ( $pages > 1 ? '(' . $page . '/' . $pages . 'ページ)' : '' ) . '</p>';
	$out .= $items ? '<div class="fz-items">' . implode( '', array_map( 'fz_item_card_html', $items ) ) . '</div>' : '<p class="fz-note">条件に合う作品が見つかりませんでした。条件を少しゆるめてみてください。</p>';
	if ( $pages > 1 ) {
		$out .= '<nav class="fz-pager" aria-label="ページ">';
		$q    = array_filter( $a, fn( $v ) => '' !== $v && 0 !== $v );
		if ( $page > 1 ) {
			$out .= '<a href="' . esc_url( add_query_arg( $q + array( 'pg' => $page - 1 ), home_url( '/search/' ) ) ) . '">‹ 前へ</a>';
		}
		if ( $page < $pages ) {
			$out .= '<a href="' . esc_url( add_query_arg( $q + array( 'pg' => $page + 1 ), home_url( '/search/' ) ) ) . '">次へ ›</a>';
		}
		$out .= '</nav>';
	}
	$out .= '<p class="fz-note">毎朝価格を記録している、FANZAの人気作品と新作(' . number_format( count( fz_pt_snapshot()['rows'] ) ) . '作品)から探しています。価格は記録した朝のものです。';
	if ( '' !== $a['q'] ) {
		$out .= ' <a href="' . esc_url( add_query_arg( array( 's' => $a['q'] ), home_url( '/' ) ) ) . '">「' . esc_html( $a['q'] ) . '」をFANZA全体から探す ›</a>';
	}
	return $out . '</p></article>';
}

/* ------------------------------------------------------------------
 * お気に入り・最近見た作品(中身は fanza.js がブラウザの保存から作る)
 * ------------------------------------------------------------------ */

function fz_mylist_page_html() {
	return '<article class="fz-profile fz-mylist">'
		. '<header class="fz-profile-head"><div><h1 class="fz-profile-name">お気に入りと最近見た作品</h1><p class="fz-profile-ruby">このブラウザの中だけに保存しています</p></div></header>'
		. '<section class="fz-section"><div class="fz-section-head"><div><h2 class="fz-section-title">お気に入り</h2><p class="fz-section-sub">作品の♡を押すと、ここに入ります</p></div></div>'
		. '<div class="fz-items" data-fz-list="favs"></div><p class="fz-note" data-fz-empty="favs">まだありません。気になる作品の♡を押しておくと、値下げのときにすぐ見返せます。</p></section>'
		. '<section class="fz-section"><div class="fz-section-head"><div><h2 class="fz-section-title">最近見た作品</h2><p class="fz-section-sub">新しい順に50作品まで</p></div>'
		. '<button type="button" class="fz-more fz-clear-hist">履歴を消す</button></div>'
		. '<div class="fz-items" data-fz-list="hist"></div><p class="fz-note" data-fz-empty="hist">まだありません。</p></section>'
		. '<p class="fz-note">お気に入りと履歴は、このサイトのサーバーには送らず、お使いのブラウザの中だけに保存しています。ブラウザのデータを消したり、別の端末やブラウザで開いたりすると表示されません。</p>'
		. '</article>';
}

/* ------------------------------------------------------------------
 * 閲覧・クリックの集計(よく見られている作品)
 * ------------------------------------------------------------------ */

function fz_hits_key( $ymd ) {
	return 'fz_hits_' . $ymd;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'fanza/v1',
			'/hit',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'cid' => array( 'type' => 'string', 'required' => true ),
					't'   => array( 'type' => 'string', 'enum' => array( 'v', 'c' ), 'default' => 'v' ),
				),
				'callback'            => function ( WP_REST_Request $req ) {
					$cid = strtolower( (string) $req['cid'] );
					if ( ! preg_match( '/^[a-z0-9_]{3,64}$/', $cid ) || ! fz_is_tracked( $cid ) ) {
						return new WP_REST_Response( null, 204 );
					}
					// 同じ回線からの連打は数えない(1時間に60回まで)
					$ip = 'fz_hit_ip_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
					$n  = (int) get_transient( $ip );
					if ( $n >= 60 ) {
						return new WP_REST_Response( null, 204 );
					}
					set_transient( $ip, $n + 1, HOUR_IN_SECONDS );
					$key  = fz_hits_key( wp_date( 'Ymd' ) );
					$hits = (array) get_option( $key, array() );
					$i    = 'c' === $req['t'] ? 1 : 0;
					$hits[ $cid ]        = $hits[ $cid ] ?? array( 0, 0 );
					$hits[ $cid ][ $i ] += 1;
					update_option( $key, $hits, false );
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);

/** 古い集計を消す(毎朝の価格の記録のあと) */
add_action(
	FZ_PT_CRON_HOOK,
	function () {
		for ( $d = FZ_HITS_DAYS + 1; $d <= FZ_HITS_DAYS + 7; $d++ ) {
			delete_option( fz_hits_key( wp_date( 'Ymd', time() - $d * DAY_IN_SECONDS ) ) );
		}
	},
	20
);

/**
 * よく見られている作品(直近 FZ_HITS_DAYS 日。閲覧1点・FANZAへのクリック3点)
 * @return array 作品データ(多い順)
 */
function fz_most_viewed( $limit = 8 ) {
	$score = array();
	for ( $d = 0; $d < FZ_HITS_DAYS; $d++ ) {
		foreach ( (array) get_option( fz_hits_key( wp_date( 'Ymd', time() - $d * DAY_IN_SECONDS ) ), array() ) as $cid => $h ) {
			$score[ $cid ] = ( $score[ $cid ] ?? 0 ) + (int) $h[0] + 3 * (int) $h[1];
		}
	}
	$score = array_filter( $score, fn( $s ) => $s >= 2 );
	arsort( $score );
	$items = array();
	foreach ( array_keys( $score ) as $cid ) {
		$it = fz_is_tracked( $cid ) ? fz_tracked_item( $cid ) : null;
		if ( $it ) {
			$items[] = $it;
		}
		if ( count( $items ) >= $limit ) {
			break;
		}
	}
	return $items;
}

add_shortcode(
	'fanza_most_viewed',
	function ( $atts ) {
		$a     = shortcode_atts( array( 'hits' => 8, 'title' => 'いまよく見られている作品', 'sub' => 'このサイトで最近よく見られている順', 'floor' => '' ), $atts );
		$n     = max( 1, min( 24, (int) $a['hits'] ) );
		if ( isset( fz_floor_catalog()[ $a['floor'] ] ) ) {
			$items = array_slice( array_values( array_filter( fz_most_viewed( 60 ), fn( $it ) => fz_item_floor_key( $it ) === $a['floor'] ) ), 0, $n );
		} else {
			$items = fz_most_viewed( $n );
		}
		if ( count( $items ) < 4 ) {
			return ''; // 数が少ないうちは出さない
		}
		return '<section class="fz-section">' . fz_section_head_html( $a['title'], $a['sub'] ) . '<div class="fz-items">'
			. implode( '', array_map( fn( $it, $i ) => fz_item_card_html( $it, fz_rank_badge( $it, $i ) ), $items, array_keys( $items ) ) )
			. '</div></section>';
	}
);

/* ------------------------------------------------------------------
 * 似ている作品(作品ページの下)
 * ------------------------------------------------------------------ */

/**
 * 同じ出演者・メーカー・シリーズ・ジャンルの重なりで点数をつけて、近い順に返す
 * @return array 作品データ
 */
function fz_similar_items( array $it, $limit = 8 ) {
	$cid    = (string) ( $it['content_id'] ?? '' );
	$fk     = fz_item_floor_key( $it );
	$acts   = array_keys( fz_item_actresses( $it ) );
	$maker  = fz_item_maker( $it );
	$series = array_column( (array) ( $it['iteminfo']['series'] ?? array() ), 'id' );
	$genres = array_column( (array) ( $it['iteminfo']['genre'] ?? array() ), 'id' );
	$scored = array();
	foreach ( fz_pt_snapshot()['rows'] as $r ) {
		$o = $r['item'];
		if ( ( $o['content_id'] ?? '' ) === $cid || fz_item_floor_key( $o ) !== $fk ) {
			continue;
		}
		$s  = 4 * count( array_intersect( $acts, array_keys( fz_item_actresses( $o ) ) ) );
		$om = fz_item_maker( $o );
		$s += ( $maker && $om && $om['id'] === $maker['id'] ) ? 2 : 0;
		$s += 3 * count( array_intersect( $series, array_column( (array) ( $o['iteminfo']['series'] ?? array() ), 'id' ) ) );
		$s += count( array_intersect( $genres, array_column( (array) ( $o['iteminfo']['genre'] ?? array() ), 'id' ) ) );
		if ( $s >= 3 ) {
			$scored[] = array( $s, (int) ( $o['review']['count'] ?? 0 ), $o );
		}
	}
	usort( $scored, fn( $x, $y ) => array( $y[0], $y[1] ) <=> array( $x[0], $x[1] ) );
	return array_column( array_slice( $scored, 0, $limit ), 2 );
}
