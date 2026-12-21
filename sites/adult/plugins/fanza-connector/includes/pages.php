<?php
/**
 * プラグインが用意するページ(WordPressの固定ページは作らない)
 *   /actress/        女優から探す(一覧)
 *   /actress/{id}/   女優別のおすすめ作品・セール情報
 *   /genre/          ジャンルから探す(一覧)
 *   /genre/{id}/     ジャンル別のおすすめ作品・セール情報
 *   /sale/           今日の値下げ・セール作品まとめ(価格の記録から毎日更新)
 *
 * ページを作る対象(サイトマップに載せる対象)は「登録簿」で管理する。
 *   - わたしのベスト5(設定 → FANZA連携)
 *   - 人気作品の上位100本に出演している女優・付いているジャンル(毎週たまっていく)
 * 登録簿にない女優ID・ジャンルIDのURLも表示はできるが、検索エンジンには登録しない(noindex)。
 */

defined( 'ABSPATH' ) || exit;

const FZ_REWRITE_VERSION = '8';
const FZ_REG_OPTION      = 'fz_registry';
const FZ_REG_MAX         = 600;

/* ==================================================================
 * 登録簿
 * ================================================================== */

/** @return array{actress: array<string, array{name: string, ruby: string, seen: string}>, genre: array<string, array{name: string, seen: string}>} */
function fz_registry() {
	$reg = (array) get_option( FZ_REG_OPTION, array() );
	return array(
		'actress' => (array) ( $reg['actress'] ?? array() ),
		'genre'   => (array) ( $reg['genre'] ?? array() ),
	);
}

/**
 * 週に1回、人気作品の上位100本から女優とジャンルを登録簿に追加する。
 * (APIの結果はキャッシュされるので、注目女優の集計と同じ取得結果を使う)
 */
function fz_registry_refresh( $force = false ) {
	$week = fz_trend_period_key( 'week' );
	$reg  = (array) get_option( FZ_REG_OPTION, array() );
	// 週に1回作り直す。扱う売り場(設定)が変わったときは、すぐに作り直す
	if ( ! $force && ( $reg['week'] ?? '' ) === $week && ( $reg['floors'] ?? 'videoa' ) === implode( ',', fz_floors() ) ) {
		return;
	}
	if ( ! fz_is_configured() ) {
		return;
	}
	$items = array();
	foreach ( fz_floors() as $fk ) {
		$got = fz_items( array( 'floor_key' => $fk, 'sort' => 'rank', 'hits' => 100 ) );
		if ( ! is_wp_error( $got ) ) {
			$items = array_merge( $items, $got );
		}
	}
	if ( ! $items ) {
		return;
	}
	$today = wp_date( 'Y-m-d' );
	$act   = (array) ( $reg['actress'] ?? array() );
	$gen   = (array) ( $reg['genre'] ?? array() );
	// 以前の形式(メイン以外の売り場のジャンルも数字だけのキー)を外す
	$gen = array_filter( $gen, fn( $g, $k ) => ! ( ctype_digit( (string) $k ) && ! empty( $g['floor'] ) && fz_floors()[0] !== $g['floor'] ), ARRAY_FILTER_USE_BOTH );
	foreach ( $items as $item ) {
		foreach ( fz_item_actresses( $item ) as $id => $a ) {
			$act[ $id ] = array( 'name' => $a['name'], 'ruby' => $a['ruby'] ?: ( $act[ $id ]['ruby'] ?? '' ), 'seen' => $today );
		}
		foreach ( (array) ( $item['iteminfo']['genre'] ?? array() ) as $g ) {
			$id = (string) ( $g['id'] ?? '' );
			if ( ctype_digit( $id ) && ! empty( $g['name'] ) ) {
				$fk                           = fz_item_floor_key( $item );
				$gen[ fz_genre_key( $fk, $id ) ] = array( 'name' => $g['name'], 'seen' => $today, 'floor' => $fk );
			}
		}
	}
	foreach ( fz_featured_rows() as $row ) {
		$id = (string) ( $row['actress_id'] ?? '' );
		if ( ctype_digit( $id ) ) {
			$act[ $id ] = array( 'name' => $row['name'] ?: ( $act[ $id ]['name'] ?? '' ), 'ruby' => $act[ $id ]['ruby'] ?? '', 'seen' => $today );
		}
	}
	// 上限を超えたら、最近見かけていない順に外す
	foreach ( array( 'act', 'gen' ) as $k ) {
		if ( count( $$k ) > FZ_REG_MAX ) {
			uasort( $$k, fn( $x, $y ) => strcmp( $y['seen'], $x['seen'] ) );
			$$k = array_slice( $$k, 0, FZ_REG_MAX, true );
		}
	}
	update_option(
		FZ_REG_OPTION,
		array(
			'week'    => $week,
			'floors'  => implode( ',', fz_floors() ),
			'actress' => $act,
			'genre'   => $gen,
		),
		false
	);
}

/**
 * 作品の出演女優(IDごとに名前と読み)。APIは名前と読みを別の行で返すことがあるのでまとめる。
 *
 * @return array<string, array{name: string, ruby: string}>
 */
function fz_item_actresses( $item ) {
	$out = array();
	foreach ( (array) ( $item['iteminfo']['actress'] ?? array() ) as $a ) {
		$id = (string) ( $a['id'] ?? '' );
		if ( ! ctype_digit( $id ) ) {
			continue; // 「12345_ruby」のような読み用の行
		}
		$out[ $id ] = array( 'name' => (string) ( $a['name'] ?? '' ), 'ruby' => (string) ( $a['ruby'] ?? '' ) );
	}
	foreach ( (array) ( $item['iteminfo']['actress'] ?? array() ) as $a ) {
		$id = (string) ( $a['id'] ?? '' );
		if ( preg_match( '/^(\d+)_ruby$/', $id, $m ) && isset( $out[ $m[1] ] ) && '' === $out[ $m[1] ]['ruby'] ) {
			$out[ $m[1] ]['ruby'] = (string) ( $a['name'] ?? '' );
		}
	}
	return $out;
}

/** イチオシ女優の表示名(設定で名前が空なら、登録簿 → APIの順に補う) */
function fz_featured_name( array $row ) {
	if ( ! empty( $row['name'] ) ) {
		return $row['name'];
	}
	$id = (string) ( $row['actress_id'] ?? '' );
	$reg = fz_registry()['actress'][ $id ]['name'] ?? '';
	if ( '' !== $reg ) {
		return $reg;
	}
	$a = ctype_digit( $id ) ? fz_actress( $id ) : null;
	return $a['name'] ?? '';
}

/** 紹介文(docs/actress/{ID}.md → actress-data.php) */
function fz_actress_intro( $id ) {
	static $data = null;
	if ( null === $data ) {
		$file = dirname( __DIR__ ) . '/actress-data.php';
		$data = is_readable( $file ) ? (array) include $file : array();
	}
	return $data[ (string) $id ] ?? null;
}

function fz_actress_url( $id ) {
	return home_url( '/actress/' . rawurlencode( (string) $id ) . '/' );
}

/**
 * 登録簿のジャンルのキー: メインの売り場はジャンルIDのまま、ほかの売り場は「売り場-ID」(同じIDが売り場ごとに別のジャンルのため)
 */
function fz_genre_key( $fk, $id ) {
	return ( '' === $fk || fz_floors()[0] === $fk ) ? (string) $id : $fk . '-' . $id;
}

/** キー → array(売り場, ジャンルID) */
function fz_genre_split( $key ) {
	$key = (string) $key;
	return false === strpos( $key, '-' ) ? array( fz_floors()[0], $key ) : explode( '-', $key, 2 );
}

/** メインの売り場は /genre/{id}/、ほかは /doujin/genre/{id}/ など */
function fz_genre_url( $key ) {
	[ $fk, $id ] = fz_genre_split( $key );
	return fz_floors()[0] === $fk ? home_url( '/genre/' . rawurlencode( $id ) . '/' ) : home_url( '/' . ( fz_floor_slugs()[ $fk ] ?? $fk ) . '/genre/' . rawurlencode( $id ) . '/' );
}

/** 登録簿にある女優ならページへのリンク、なければ名前だけ */
function fz_actress_link_html( $id, $name ) {
	$id = (string) $id;
	return isset( fz_registry()['actress'][ $id ] )
		? '<a href="' . esc_url( fz_actress_url( $id ) ) . '">' . esc_html( $name ) . '</a>'
		: esc_html( $name );
}

/* ==================================================================
 * ルーティング
 * ================================================================== */

add_action(
	'init',
	function () {
		add_rewrite_rule( '^actress/?$', 'index.php?fz_view=actress', 'top' );
		add_rewrite_rule( '^actress/([0-9]+)/?$', 'index.php?fz_view=actress&fz_id=$matches[1]', 'top' );
		add_rewrite_rule( '^genre/?$', 'index.php?fz_view=genre', 'top' );
		add_rewrite_rule( '^sale/?$', 'index.php?fz_view=sale', 'top' );
		add_rewrite_rule( '^(doujin|comic|game)/genre/([0-9]+)/?$', 'index.php?fz_view=genre&fz_floor=$matches[1]&fz_id=$matches[2]', 'top' );
		add_rewrite_rule( '^(doujin|comic|game)/?$', 'index.php?fz_view=floor&fz_id=$matches[1]', 'top' );
		add_rewrite_rule( '^sale/([a-z]+)/?$', 'index.php?fz_view=sale&fz_id=$matches[1]', 'top' );
		add_rewrite_rule( '^genre/([0-9]+)/?$', 'index.php?fz_view=genre&fz_id=$matches[1]', 'top' );
		add_rewrite_rule( '^item/([a-z0-9_]+)/?$', 'index.php?fz_view=item&fz_id=$matches[1]', 'top' );
		add_rewrite_rule( '^(doujin|game)/(circle|brand)/?$', 'index.php?fz_view=maker&fz_floor=$matches[1]&fz_kind=$matches[2]', 'top' );
		add_rewrite_rule( '^(doujin|game)/(circle|brand)/([0-9]+)/?$', 'index.php?fz_view=maker&fz_floor=$matches[1]&fz_kind=$matches[2]&fz_id=$matches[3]', 'top' );
		add_rewrite_rule( '^(doujin|game)/(ranking|new)/?$', 'index.php?fz_view=list&fz_floor=$matches[1]&fz_id=$matches[2]', 'top' );
		// プラグインを入れ替えたとき(有効化フックが走らない)にも一度だけ反映する
		if ( get_option( 'fz_rewrite_version' ) !== FZ_REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'fz_rewrite_version', FZ_REWRITE_VERSION );
		}
	}
);

add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( 'fz_view', 'fz_id', 'fz_floor', 'fz_kind' ) ) );

/**
 * 表示中のページ。対象外なら null、表示できなければ array('view' => '404')
 * @return array{view: string, id?: string, data?: array, indexed?: bool}|null
 */
function fz_view() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$view = (string) get_query_var( 'fz_view' );
	$id   = (string) get_query_var( 'fz_id' );
	if ( '' === $view ) {
		return $cache = null;
	}
	if ( ! fz_is_configured() && null === apply_filters( 'pre_fz_api', null, 'ActressSearch', array() ) ) {
		return $cache = array( 'view' => '404' );
	}
	if ( 'floor' === $view ) {
		$fk = fz_floor_from_slug( $id );
		return $cache = ( $fk && 'videoa' !== $fk && in_array( $fk, fz_floors(), true ) ) ? array( 'view' => 'floor', 'floor' => $fk ) : array( 'view' => '404' );
	}
	if ( 'sale' === $view ) {
		$snap = function_exists( 'fz_pt_snapshot' ) ? fz_pt_snapshot() : array( 'date' => null );
		$floor = '' === $id ? '' : $id;
		if ( '' !== $floor && ( count( fz_floors() ) < 2 || ! in_array( $floor, fz_floors(), true ) ) ) {
			return $cache = array( 'view' => '404' );
		}
		if ( $floor ) {
			$snap['rows'] = array_values( array_filter( $snap['rows'], fn( $r ) => fz_item_floor_key( $r['item'] ) === $floor ) );
		}
		return $cache = $snap['date'] ? array( 'view' => 'sale', 'snap' => $snap, 'floor' => $floor ) : array( 'view' => '404' );
	}
	if ( in_array( $view, array( 'item', 'maker', 'list' ), true ) ) {
		return $cache = fz_item_view( $view, $id );
	}
	if ( in_array( $view, array( 'search', 'mylist', 'goods' ), true ) ) {
		return $cache = fz_extra_view( $view );
	}
	fz_registry_refresh();
	$reg = fz_registry();

	if ( 'actress' === $view && '' === $id ) {
		$cache = $reg['actress'] ? array( 'view' => 'actress-index' ) : array( 'view' => '404' );
	} elseif ( 'genre' === $view && '' === $id ) {
		$cache = array( 'view' => 'genre-index' );
	} elseif ( 'actress' === $view && ctype_digit( $id ) ) {
		$a = fz_actress( $id );
		// APIが一時的に答えないときも、登録簿にある女優ならページを出す(検索エンジンに404を返さない)
		if ( ! $a && isset( $reg['actress'][ $id ] ) && '' !== $reg['actress'][ $id ]['name'] ) {
			$a = array( 'name' => $reg['actress'][ $id ]['name'], 'ruby' => $reg['actress'][ $id ]['ruby'] );
		}
		$cache = $a
			? array( 'view' => 'actress', 'id' => $id, 'data' => $a, 'indexed' => isset( $reg['actress'][ $id ] ) )
			: array( 'view' => '404' );
	} elseif ( 'genre' === $view && ctype_digit( $id ) && isset( $reg['genre'][ fz_genre_key( fz_floor_from_slug( (string) get_query_var( 'fz_floor' ) ), $id ) ] ) ) {
		$gk    = fz_genre_key( fz_floor_from_slug( (string) get_query_var( 'fz_floor' ) ), $id );
		$cache = array( 'view' => 'genre', 'id' => $gk, 'data' => $reg['genre'][ $gk ], 'indexed' => true );
	} else {
		$cache = array( 'view' => '404' );
	}
	return $cache;
}

function fz_view_ok() {
	$v = fz_view();
	return $v && '404' !== $v['view'];
}

function fz_view_url( array $v ) {
	$u = fz_item_view_url( $v ) ?? fz_extra_view_url( $v );
	if ( $u ) {
		return $u;
	}
	switch ( $v['view'] ) {
		case 'actress':
			return fz_actress_url( $v['id'] );
		case 'genre':
			return fz_genre_url( $v['id'] );
		case 'genre-index':
			return home_url( '/genre/' );
		case 'sale':
			return home_url( '/sale/' . ( $v['floor'] ? $v['floor'] . '/' : '' ) );
		case 'floor':
			return fz_floor_url( $v['floor'] );
		default:
			return home_url( '/actress/' );
	}
}

add_action(
	'template_redirect',
	function () {
		$v = fz_view();
		if ( $v && '404' === $v['view'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	},
	5
);

add_filter( 'redirect_canonical', fn( $url ) => fz_view_ok() ? false : $url );

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! fz_view_ok() ) {
			return $template;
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
	function ( $classes ) {
		if ( fz_view_ok() ) {
			$classes[] = 'fz-page';
			$classes[] = 'fz-page-' . fz_view()['view'];
		}
		return $classes;
	}
);

/** 表示中ページのタイトル・説明文・パンくず */
function fz_view_meta( array $v ) {
	$m = fz_item_view_meta( $v ) ?? fz_extra_view_meta( $v );
	if ( $m ) {
		return $m;
	}
	switch ( $v['view'] ) {
		case 'actress':
			$name = $v['data']['name'] ?? '';
			$ruby = $v['data']['ruby'] ?? '';
			return array(
				'title' => $name . 'のプロフィールとおすすめ作品|人気ランキング・新作・セール情報',
				'desc'  => $name . ( $ruby ? '(' . $ruby . ')' : '' ) . 'のプロフィール(身長・スリーサイズ・出身地など)と、FANZA出演作品を人気順・新着順で紹介。いまセール中の作品や最新作もまとめてチェックできます。',
				'crumb' => array( array( home_url( '/actress/' ), '女優から探す' ), array( '', $name ) ),
			);
		case 'genre':
			$name = $v['data']['name'] ?? '';
			$gfk  = fz_genre_split( $v['id'] )[0];
			$pre  = fz_floors()[0] === $gfk ? '' : fz_floor_catalog()[ $gfk ]['label'] . 'の';
			return array(
				'title' => $pre . '「' . $name . '」のおすすめ作品|人気ランキング・新作・セール情報',
				'desc'  => ( fz_floor_catalog()[ $gfk ]['name'] ?? 'FANZA' ) . 'の「' . $name . '」ジャンルの作品を、人気順・新着順で紹介。いまセール中の作品や、このジャンルでよく見る女優もまとめてチェックできます。',
				'crumb' => array( array( home_url( '/genre/' ), 'ジャンルから探す' ), array( '', $name ) ),
			);
		case 'floor':
			$nm = fz_floor_catalog()[ $v['floor'] ]['name'];
			return array(
				'title' => $nm . 'のセール・人気作品|今日の値下げと新作まとめ',
				'desc'  => $nm . 'の今日の値下げ・セール中の作品と、人気作品・新作をまとめました。ジャンルから探すこともできます。毎日自動で更新しています。',
				'crumb' => array( array( '', fz_floor_catalog()[ $v['floor'] ]['label'] ) ),
			);
		case 'sale':
			$st = fz_sale_stats( $v['snap'] );
			$md = wp_date( 'n月j日', strtotime( $v['snap']['date'] ) );
			$nm = fz_sale_name( $v['floor'] );
			return array(
				'title' => $nm . 'の今日の値下げ・セール作品まとめ(' . $md . '更新)',
				'desc'  => $md . '更新。' . $nm . 'で前日より値下げされた作品' . $st['drops'] . '本、いまセール中の作品を割引率の高い順に、もうすぐセールが終わる作品もまとめました。毎朝自動で更新しています。',
				'crumb' => $v['floor'] ? array( array( home_url( '/sale/' ), '今日の値下げ・セール' ), array( '', fz_floor_catalog()[ $v['floor'] ]['label'] ) ) : array( array( '', '今日の値下げ・セール' ) ),
			);
		case 'genre-index':
			return array(
				'title' => 'ジャンルから探す|FANZA作品のジャンル一覧',
				'desc'  => 'いま人気のFANZA作品に多いジャンルの一覧。ジャンルごとに人気作品・新作・セール中の作品をまとめています。',
				'crumb' => array( array( '', 'ジャンルから探す' ) ),
			);
		default:
			return array(
				'title' => '女優から探す|人気・注目のAV女優一覧',
				'desc'  => 'いま人気のFANZA作品に出演している女優の一覧。女優ごとに人気作品・新作・セール中の作品をまとめています。',
				'crumb' => array( array( '', '女優から探す' ) ),
			);
	}
}

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( fz_view_ok() ) {
			$parts['title'] = fz_view_meta( fz_view() )['title'];
		}
		return $parts;
	}
);

add_filter( 'affiliate_base_meta_description', fn( $desc ) => fz_view_ok() ? fz_view_meta( fz_view() )['desc'] : $desc );

add_action(
	'wp_head',
	function () {
		if ( ! fz_view_ok() ) {
			return;
		}
		$v = fz_view();
		if ( isset( $v['indexed'] ) && ! $v['indexed'] ) {
			echo '<meta name="robots" content="noindex,follow">' . "\n";
		}
		echo '<link rel="canonical" href="' . esc_url( fz_view_url( $v ) ) . '">' . "\n";
	}
);

/* ==================================================================
 * 本文
 * ================================================================== */

function fz_view_html( array $v ) {
	$h = fz_item_view_html( $v ) ?? fz_extra_view_html( $v );
	if ( null !== $h ) {
		return $h;
	}
	switch ( $v['view'] ) {
		case 'actress':
			return fz_actress_page_html( $v['id'], $v['data'] );
		case 'genre':
			return fz_genre_page_html( $v['id'], $v['data'] );
		case 'genre-index':
			return fz_genre_index_html();
		case 'sale':
			return fz_sale_page_html( $v['snap'], $v['floor'] );
		case 'floor':
			return fz_floor_page_html( $v['floor'] );
		default:
			return fz_actress_index_html();
	}
}

/** 価格の記録から、条件に合うセール中の作品(割引率の高い順) */
function fz_sale_items_for( $type, $id, $limit = 8 ) {
	if ( ! function_exists( 'fz_pt_snapshot' ) ) {
		return array();
	}
	$rows = array_filter(
		fz_pt_discount_ranking( fz_pt_snapshot()['rows'] ),
		function ( $r ) use ( $type, $id ) {
			$list = 'actress' === $type ? array_keys( fz_item_actresses( $r['item'] ) ) : array_column( $r['item']['iteminfo']['genre'] ?? array(), 'id' );
			return in_array( (string) $id, array_map( 'strval', $list ), true );
		}
	);
	return array_slice( array_values( $rows ), 0, $limit );
}

/** 作品一覧のセクション(0件なら出さない) */
function fz_list_section_html( $title, $sub, $items, $badge_fn = null ) {
	if ( is_wp_error( $items ) || ! $items ) {
		return '';
	}
	$out = '<section class="fz-section">' . fz_section_head_html( $title, $sub ) . '<div class="fz-items">';
	foreach ( $items as $i => $item ) {
		$out .= fz_item_card_html( $item, $badge_fn ? $badge_fn( $item, $i ) : '' );
	}
	return $out . '</div></section>';
}

function fz_rank_badge( $item, $i ) {
	return '<span class="fz-badge fz-badge-rank">' . (int) ( $i + 1 ) . '位</span>';
}

/** 名前のリンク一覧(チップ) */
function fz_chips_html( array $links ) {
	if ( ! $links ) {
		return '';
	}
	$out = '<ul class="fz-chips">';
	foreach ( $links as $l ) {
		$out .= '<li><a href="' . esc_url( $l[0] ) . '">' . esc_html( $l[1] ) . ( isset( $l[2] ) ? '<small>' . esc_html( $l[2] ) . '</small>' : '' ) . '</a></li>';
	}
	return $out . '</ul>';
}

/** 出演作品の総数(FANZA動画) */
function fz_actress_total( $id ) {
	$r = fz_api( 'ItemList', array_merge( array( 'site' => 'FANZA', 'hits' => 1, 'sort' => 'rank' ), fz_floor_args( 'videoa' ), array( 'article' => 'actress', 'article_id' => (string) $id ) ) );
	return is_wp_error( $r ) ? 0 : (int) ( $r['total_count'] ?? 0 );
}

/**
 * 出演作品のデータから作る「作品の傾向」と代表作・いちばん古い配信作品
 * (紹介文を手で書いていない女優でも、事実だけで中身のあるページにする)
 */
function fz_actress_overview_html( $id, array $a, $popular, $newest, $has_intro ) {
	$name    = (string) ( $a['name'] ?? '' );
	$popular = is_array( $popular ) ? $popular : array();
	$newest  = is_array( $newest ) ? $newest : array();
	$all     = array();
	foreach ( array_merge( $popular, $newest ) as $it ) {
		$all[ $it['content_id'] ?? '' ] = $it;
	}
	if ( ! $all ) {
		return '';
	}
	$skip   = array( 'ハイビジョン', '独占配信', '単体作品', '4K', 'Vシネマ', 'デジモ', 'サンプル動画', 'アクメ・オーガズム' );
	$genres = array();
	$makers = array();
	$best   = 0;
	foreach ( $all as $it ) {
		foreach ( (array) ( $it['iteminfo']['genre'] ?? array() ) as $g ) {
			if ( ! empty( $g['name'] ) && ! in_array( $g['name'], $skip, true ) ) {
				$genres[ $g['name'] ] = ( $genres[ $g['name'] ] ?? 0 ) + 1;
			}
			if ( in_array( $g['name'] ?? '', array( 'ベスト・総集編' ), true ) ) {
				$best++;
			}
		}
		foreach ( (array) ( $it['iteminfo']['maker'] ?? array() ) as $m ) {
			if ( ! empty( $m['name'] ) ) {
				$makers[ $m['name'] ] = ( $makers[ $m['name'] ] ?? 0 ) + 1;
			}
		}
	}
	arsort( $genres );
	arsort( $makers );
	$g3    = array_slice( array_keys( $genres ), 0, 3 );
	$m2    = array_slice( array_keys( array_filter( $makers, fn( $c ) => $c >= 2 ) ), 0, 2 );
	$total = fz_actress_total( $id );
	$rev_n = 0;
	$rev_s = 0.0;
	foreach ( $popular as $it ) {
		$c = (int) ( $it['review']['count'] ?? 0 );
		if ( $c ) {
			$rev_n += $c;
			$rev_s += $c * (float) ( $it['review']['average'] ?? 0 );
		}
	}

	$sent = array();
	if ( $total ) {
		$sent[] = $name . 'さんは、FANZAで' . number_format( $total ) . '作品が配信されています(' . wp_date( 'Y年n月' ) . '時点)。';
	}
	if ( ! empty( $newest[0]['title'] ) && ! empty( $newest[0]['date'] ) ) {
		$sent[] = '最新作は' . wp_date( 'Y年n月j日', strtotime( $newest[0]['date'] ) ) . '配信の「' . mb_strimwidth( $newest[0]['title'], 0, 60, '…' ) . '」です。';
	}
	if ( $g3 ) {
		$sent[] = '人気作と新作には「' . implode( '」「', $g3 ) . '」のジャンルが多く付いています。';
	}
	if ( $m2 ) {
		$sent[] = 'メーカーでは' . implode( '・', $m2 ) . 'の作品によく出演しています。';
	}
	if ( $best >= 3 ) {
		$sent[] = 'ベスト・総集編の作品も多いので、まとめて見たい方はそちらから選ぶのもおすすめです。';
	}
	if ( $rev_n >= 5 ) {
		$sent[] = '人気作品のレビューは、平均★' . number_format( $rev_s / $rev_n, 2 ) . '(' . number_format( $rev_n ) . '件)です。';
	}

	$out = '<section class="fz-section fz-actress-overview"><h2 class="fz-section-title">' . esc_html( $name ) . 'さんの出演作品の傾向</h2>';
	if ( $sent ) {
		$out .= '<p>' . esc_html( implode( '', $sent ) ) . '</p>';
	}
	// 代表作(人気上位3本)
	$top = array_slice( $popular, 0, 3 );
	if ( $top ) {
		$out .= '<h3 class="fz-sub-title">代表作(FANZAの人気順)</h3><ol class="fz-top3">';
		foreach ( $top as $it ) {
			$u    = function_exists( 'fz_is_tracked' ) && fz_is_tracked( $it['content_id'] ?? '' ) ? fz_item_url( $it['content_id'] ) : ( $it['affiliateURL'] ?? '' );
			$attr = false !== strpos( $u, home_url() ) ? '' : ' ' . fz_link_attrs();
			$meta = array();
			if ( ! empty( $it['date'] ) ) {
				$meta[] = wp_date( 'Y年n月', strtotime( $it['date'] ) ) . '配信';
			}
			if ( ! empty( $it['review']['count'] ) ) {
				$meta[] = '★' . $it['review']['average'] . '(' . (int) $it['review']['count'] . '件)';
			}
			$out .= '<li><a href="' . esc_url( $u ) . '"' . $attr . '>' . esc_html( $it['title'] ?? '' ) . '</a>' . ( $meta ? '<small>' . esc_html( implode( ' / ', $meta ) ) . '</small>' : '' ) . '</li>';
		}
		$out .= '</ol>';
	}
	// FANZAで配信中のいちばん古い作品
	if ( $total > 1 ) {
		$r   = fz_api( 'ItemList', array_merge( array( 'site' => 'FANZA', 'hits' => 1, 'sort' => 'date', 'offset' => min( $total, 50000 ) ), fz_floor_args( 'videoa' ), array( 'article' => 'actress', 'article_id' => (string) $id ) ) );
		$old = is_wp_error( $r ) ? null : ( $r['items'][0] ?? null );
		if ( $old && ! empty( $old['date'] ) ) {
			$out .= '<h3 class="fz-sub-title">FANZAで配信中のいちばん古い作品</h3><p><a href="' . esc_url( $old['affiliateURL'] ?? '' ) . '" ' . fz_link_attrs() . '>' . esc_html( $old['title'] ?? '' ) . '</a><small class="fz-pr-mark">PR</small> ' . esc_html( wp_date( 'Y年n月j日', strtotime( $old['date'] ) ) . '配信' ) . '</p>';
		}
	}
	if ( ! $has_intro ) {
		$out .= '<p class="fz-note">この欄は、FANZAで配信中の作品のデータから自動でまとめています。</p>';
	}
	return $out . '</section>';
}

/** 女優のプロフィール(FANZAの女優情報にある項目だけ)と出演作品数 */
function fz_actress_profile_html( $id, array $a, $newest ) {
	$rows = array();
	if ( ! empty( $a['birthday'] ) && strtotime( $a['birthday'] ) ) {
		$rows[] = array( '生年月日', wp_date( 'Y年n月j日', strtotime( $a['birthday'] . ' 12:00:00' ) ) );
	}
	if ( ! empty( $a['height'] ) ) {
		$rows[] = array( '身長', $a['height'] . 'cm' );
	}
	if ( ! empty( $a['bust'] ) && ! empty( $a['waist'] ) && ! empty( $a['hip'] ) ) {
		$rows[] = array( 'スリーサイズ', 'B' . $a['bust'] . ( ! empty( $a['cup'] ) ? '(' . $a['cup'] . 'カップ)' : '' ) . ' / W' . $a['waist'] . ' / H' . $a['hip'] );
	}
	if ( ! empty( $a['blood_type'] ) ) {
		$rows[] = array( '血液型', $a['blood_type'] . '型' );
	}
	if ( ! empty( $a['prefectures'] ) ) {
		$rows[] = array( '出身地', $a['prefectures'] );
	}
	if ( ! empty( $a['hobby'] ) ) {
		$rows[] = array( '趣味・特技', $a['hobby'] );
	}
	$total = fz_actress_total( $id );
	if ( $total ) {
		$rows[] = array( 'FANZAの配信作品数', number_format( $total ) . '作品' );
	}
	if ( is_array( $newest ) && ! empty( $newest[0]['date'] ) ) {
		$rows[] = array( '最新作の配信日', wp_date( 'Y年n月j日', strtotime( $newest[0]['date'] ) ) );
	}
	if ( ! $rows ) {
		return '';
	}
	$out = '<section class="fz-section fz-actress-profile"><h2 class="fz-section-title">' . esc_html( $a['name'] ?? '' ) . 'さんのプロフィール</h2><dl class="fz-info">';
	foreach ( $rows as $row ) {
		$out .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( $row[1] ) . '</dd></div>';
	}
	return $out . '</dl><p class="fz-note">FANZAの女優情報をもとにしています。</p></section>';
}

function fz_actress_page_html( $id, array $a ) {
	$name    = $a['name'] ?? '';
	$photo   = $a['imageURL']['large'] ?? ( $a['imageURL']['small'] ?? '' );
	$popular = fz_items( array( 'article' => 'actress', 'article_id' => $id, 'sort' => 'rank', 'hits' => 12 ) );
	$newest  = fz_items( array( 'article' => 'actress', 'article_id' => $id, 'sort' => 'date', 'hits' => 8 ) );
	$sale    = array_column( fz_sale_items_for( 'actress', $id ), 'item' );
	$comment = '';
	foreach ( fz_featured_rows() as $row ) {
		if ( (string) ( $row['actress_id'] ?? '' ) === (string) $id ) {
			$comment = (string) ( $row['comment'] ?? '' );
		}
	}

	$out  = '<article class="fz-profile">';
	$out .= '<header class="fz-profile-head">';
	if ( $photo ) {
		$out .= '<img class="fz-profile-photo" src="' . esc_url( $photo ) . '" alt="' . esc_attr( $name ) . '" width="96" height="96">';
	}
	$out .= '<div><h1 class="fz-profile-name">' . esc_html( $name ) . 'のおすすめ作品</h1>';
	if ( ! empty( $a['ruby'] ) ) {
		$out .= '<p class="fz-profile-ruby">' . esc_html( $a['ruby'] ) . '</p>';
	}
	$out .= '</div></header>';
	$out .= '<p class="fz-profile-lead">FANZAで配信中の' . esc_html( $name ) . 'さんの出演作品を、人気順と新着順で紹介します。セール中の作品があれば、いちばん上にまとめています。</p>';
	$out .= fz_actress_profile_html( $id, $a, $newest );
	$auto = fz_actress_overview_html( $id, $a, $popular, $newest, (bool) fz_actress_intro( $id ) );
	$intro = fz_actress_intro( $id );
	if ( $intro ) {
		$out .= '<section class="fz-profile-intro"><h2 class="fz-section-title">' . esc_html( $name ) . 'さんについて</h2>' . wp_kses_post( $intro['intro'] );
		if ( ! empty( $intro['recommend'] ) ) {
			$out .= '<p class="fz-profile-rec-label">こんな人におすすめ</p><ul class="fz-profile-rec">';
			foreach ( $intro['recommend'] as $r ) {
				$out .= '<li>' . esc_html( $r ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</section>';
	}
	if ( $comment ) {
		$out .= '<div class="fz-profile-comment"><p class="fz-profile-comment-label">' . esc_html( ( fz_settings()['operator_name'] ?: '運営者' ) . 'のひとこと' ) . '</p><p>' . nl2br( esc_html( $comment ) ) . '</p></div>';
	}

	$out .= $auto;
	$out .= fz_list_section_html( 'セール中の出演作品', '定価から安くなっている作品(割引率の高い順)', $sale );
	$out .= fz_list_section_html( '人気の出演作品', 'FANZAの売れている順', $popular, 'fz_rank_badge' );
	$out .= fz_list_section_html( '新着の出演作品', '最近配信された順', $newest );

	if ( ! empty( $a['listURL']['digital'] ) ) {
		$out .= '<p class="fz-profile-all"><a class="atk-button" href="' . esc_url( $a['listURL']['digital'] ) . '" ' . fz_link_attrs() . '>FANZAで' . esc_html( $name ) . 'さんの全作品を見る<small>PR</small></a></p>';
	}

	// よく出てくるジャンル
	$genres = array();
	$reg    = fz_registry();
	foreach ( array_merge( is_array( $popular ) ? $popular : array(), is_array( $newest ) ? $newest : array() ) as $item ) {
		foreach ( (array) ( $item['iteminfo']['genre'] ?? array() ) as $g ) {
			$gid = (string) ( $g['id'] ?? '' );
			if ( isset( $reg['genre'][ $gid ] ) ) {
				$genres[ $gid ] = ( $genres[ $gid ] ?? 0 ) + 1;
			}
		}
	}
	arsort( $genres );
	$links = array();
	foreach ( array_slice( array_keys( $genres ), 0, 10, true ) as $gid ) {
		$links[] = array( fz_genre_url( $gid ), $reg['genre'][ $gid ]['name'] );
	}
	if ( $links ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">' . esc_html( $name ) . 'さんの作品に多いジャンル</h2>' . fz_chips_html( $links ) . '</section>';
	}

	$out .= fz_other_actresses_html( $id );
	return $out . '</article>';
}

/** ほかの注目女優へのリンク(ベスト5+今週の注目女優) */
function fz_other_actresses_html( $exclude_id = '' ) {
	$links = array();
	$seen  = array( (string) $exclude_id => true );
	foreach ( fz_featured_rows() as $row ) {
		$aid = (string) ( $row['actress_id'] ?? '' );
		if ( ctype_digit( $aid ) && ! isset( $seen[ $aid ] ) && fz_featured_name( $row ) ) {
			$links[]      = array( fz_actress_url( $aid ), fz_featured_name( $row ) );
			$seen[ $aid ] = true;
		}
	}
	foreach ( fz_trending_actresses( 12 ) as $t ) {
		if ( ! isset( $seen[ $t['id'] ] ) ) {
			$links[]           = array( fz_actress_url( $t['id'] ), $t['name'] );
			$seen[ $t['id'] ] = true;
		}
	}
	if ( ! $links ) {
		return '';
	}
	return '<section class="fz-section"><h2 class="fz-section-title">ほかの人気・注目女優</h2>' . fz_chips_html( $links )
		. '<p class="fz-more-line"><a href="' . esc_url( home_url( '/actress/' ) ) . '">女優の一覧を見る ›</a></p></section>';
}

function fz_genre_page_html( $key, array $g ) {
	[ $fk, $id ] = fz_genre_split( $key );
	$name    = $g['name'] ?? '';
	$popular = fz_items( array( 'floor_key' => $fk, 'article' => 'genre', 'article_id' => $id, 'sort' => 'rank', 'hits' => 12 ) );
	$newest  = fz_items( array( 'floor_key' => $fk, 'article' => 'genre', 'article_id' => $id, 'sort' => 'date', 'hits' => 8 ) );
	$sale    = array_values( array_filter( array_column( fz_sale_items_for( 'genre', $id, 40 ), 'item' ), fn( $it ) => fz_item_floor_key( $it ) === $fk ) );
	$sale    = array_slice( $sale, 0, 8 );

	$out  = '<article class="fz-profile">';
	$fname = fz_floor_catalog()[ $fk ]['name'] ?? 'FANZA';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">「' . esc_html( $name ) . '」のおすすめ作品</h1><p class="fz-profile-ruby">' . esc_html( $fname ) . '</p></div></header>';
	$out .= '<p class="fz-profile-lead">' . esc_html( $fname ) . 'の「' . esc_html( $name ) . '」ジャンルの作品を、人気順と新着順で紹介します。セール中の作品があれば、いちばん上にまとめています。</p>';
	$out .= fz_list_section_html( 'セール中の作品', '定価から安くなっている作品(割引率の高い順)', $sale );
	$out .= fz_list_section_html( '人気の作品', 'FANZAの売れている順', $popular, 'fz_rank_badge' );
	$out .= fz_list_section_html( '新着の作品', '最近配信された順', $newest );

	// このジャンルでよく見る女優
	$count = array();
	$names = array();
	$reg   = fz_registry();
	foreach ( is_array( $popular ) ? $popular : array() as $item ) {
		foreach ( fz_item_actresses( $item ) as $aid => $a ) {
			if ( isset( $reg['actress'][ $aid ] ) ) {
				$count[ $aid ] = ( $count[ $aid ] ?? 0 ) + 1;
				$names[ $aid ] = $a['name'];
			}
		}
	}
	arsort( $count );
	$links = array();
	foreach ( array_slice( array_keys( $count ), 0, 12, true ) as $aid ) {
		$links[] = array( fz_actress_url( $aid ), $names[ $aid ] );
	}
	if ( $links ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">「' . esc_html( $name ) . '」の人気作品に出ている女優</h2>' . fz_chips_html( $links ) . '</section>';
	}
	$out .= '<section class="fz-section"><h2 class="fz-section-title">' . esc_html( fz_floor_catalog()[ $fk ]['label'] ?? '' ) . 'のほかのジャンル</h2>' . fz_genre_chips_html( 24, $key, $fk )
		. '<p class="fz-more-line"><a href="' . esc_url( home_url( '/genre/' ) . ( count( fz_floors() ) > 1 ? '#genre-' . $fk : '' ) ) . '">ジャンルの一覧を見る ›</a></p></section>';
	return $out . '</article>';
}

/** ジャンルのチップ(最近人気の作品で見かけた順) */
function fz_genre_chips_html( $limit = 0, $exclude = '', $floor = null ) {
	$gen = fz_registry()['genre'];
	unset( $gen[ (string) $exclude ] );
	$floor = null === $floor ? fz_floors()[0] : $floor; // 既定はメインの売り場だけ(ほかの売り場と混ぜない)
	$gen   = array_filter( $gen, fn( $g ) => ( $g['floor'] ?? fz_floors()[0] ) === $floor );
	uasort( $gen, fn( $x, $y ) => array( $y['seen'], $x['name'] ) <=> array( $x['seen'], $y['name'] ) );
	if ( $limit ) {
		$gen = array_slice( $gen, 0, $limit, true );
	}
	$links = array();
	foreach ( $gen as $gid => $g ) {
		$links[] = array( fz_genre_url( $gid ), $g['name'] );
	}
	return fz_chips_html( $links );
}

function fz_actress_index_html() {
	$out  = '<article class="fz-profile"><header class="fz-profile-head"><div><h1 class="fz-profile-name">女優から探す</h1></div></header>';
	$out .= '<p class="fz-profile-lead">いま人気のFANZA作品に出演している女優の一覧です。名前を押すと、その女優の人気作品・新作・セール中の作品がまとめて見られます。</p>';

	$best = array();
	foreach ( fz_featured_rows() as $row ) {
		if ( ctype_digit( (string) ( $row['actress_id'] ?? '' ) ) && fz_featured_name( $row ) ) {
			$best[] = array( fz_actress_url( $row['actress_id'] ), fz_featured_name( $row ) );
		}
	}
	if ( $best ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">' . esc_html( fz_settings()['featured_title'] ) . '</h2>' . fz_chips_html( $best ) . '</section>';
	}
	$trend = array();
	foreach ( fz_trending_actresses( 10 ) as $t ) {
		$trend[] = array( fz_actress_url( $t['id'] ), $t['name'] );
	}
	if ( $trend ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">今週の注目女優</h2>' . fz_chips_html( $trend ) . '</section>';
	}

	// 50音順(読みの1文字目の行ごと)
	$groups = array();
	foreach ( fz_registry()['actress'] as $aid => $a ) {
		if ( '' === $a['name'] ) {
			continue;
		}
		$row                      = fz_kana_row( $a['ruby'] );
		$groups[ $row ][ $aid ] = $a;
	}
	if ( $groups ) {
		$order = array( 'あ', 'か', 'さ', 'た', 'な', 'は', 'ま', 'や', 'ら', 'わ', 'その他' );
		$out  .= '<section class="fz-section"><h2 class="fz-section-title">50音順</h2>';
		foreach ( $order as $row ) {
			if ( empty( $groups[ $row ] ) ) {
				continue;
			}
			uasort( $groups[ $row ], fn( $x, $y ) => strcmp( $x['ruby'] ?: $x['name'], $y['ruby'] ?: $y['name'] ) );
			$links = array();
			foreach ( $groups[ $row ] as $aid => $a ) {
				$links[] = array( fz_actress_url( $aid ), $a['name'] );
			}
			$out .= '<h3 class="fz-kana-head">' . esc_html( 'その他' === $row ? 'その他' : $row . '行' ) . '</h3>' . fz_chips_html( $links );
		}
		$out .= '</section>';
	}
	return $out . '</article>';
}

/** ひらがなの読みから「あ/か/さ…行」を返す */
function fz_kana_row( $ruby ) {
	$c = mb_substr( (string) $ruby, 0, 1 );
	if ( '' === $c ) {
		return 'その他';
	}
	$c    = mb_convert_kana( $c, 'c' ); // カタカナ → ひらがな
	$rows = array(
		'あ' => 'ぁあぃいぅうゔぇえぉお',
		'か' => 'かがきぎくぐけげこご',
		'さ' => 'さざしじすずせぜそぞ',
		'た' => 'ただちぢっつづてでとど',
		'な' => 'なにぬねの',
		'は' => 'はばぱひびぴふぶぷへべぺほぼぽ',
		'ま' => 'まみむめも',
		'や' => 'ゃやゅゆょよ',
		'ら' => 'らりるれろ',
		'わ' => 'ゎわゐゑをん',
	);
	foreach ( $rows as $row => $chars ) {
		if ( false !== mb_strpos( $chars, $c ) ) {
			return $row;
		}
	}
	return 'その他';
}

function fz_genre_index_html() {
	$out  = '<article class="fz-profile"><header class="fz-profile-head"><div><h1 class="fz-profile-name">ジャンルから探す</h1></div></header>';
	$out .= '<p class="fz-profile-lead">いま人気のFANZA作品に多いジャンルの一覧です。ジャンルを押すと、人気作品・新作・セール中の作品がまとめて見られます。</p>';
	if ( count( fz_floors() ) > 1 ) {
		$out .= '<ul class="fz-floor-tabs">';
		foreach ( fz_floors() as $fk ) {
			$out .= '<li><a href="#genre-' . esc_attr( $fk ) . '">' . esc_html( fz_floor_catalog()[ $fk ]['label'] ) . '</a></li>';
		}
		$out .= '</ul>';
		foreach ( fz_floors() as $fk ) {
			$chips = fz_genre_chips_html( 0, '', $fk );
			if ( $chips ) {
				$out .= '<section class="fz-section" id="genre-' . esc_attr( $fk ) . '"><h2 class="fz-section-title">' . esc_html( fz_floor_catalog()[ $fk ]['label'] ) . 'のジャンル</h2>' . $chips . '</section>';
			}
		}
	} else {
		$out .= '<section class="fz-section">' . fz_genre_chips_html() . '</section>';
	}
	return $out . '</article>';
}

/** トップページ用「女優から探す・ジャンルから探す」 */
function fz_browse_html() {
	fz_registry_refresh();
	$reg = fz_registry();
	if ( ! $reg['actress'] && ! $reg['genre'] ) {
		return '';
	}
	$trend = array();
	foreach ( fz_trending_actresses( 12 ) as $t ) {
		$trend[] = array( fz_actress_url( $t['id'] ), $t['name'] );
	}
	$out = '<section class="fz-section fz-browse">';
	if ( $trend ) {
		$out .= fz_section_head_html( '女優から探す', '人気作品に出ている女優', home_url( '/actress/' ) ) . fz_chips_html( $trend );
	}
	if ( $reg['genre'] ) {
		$out .= '<div class="fz-browse-genre">' . fz_section_head_html( 'ジャンルから探す', 'いま人気のジャンル', home_url( '/genre/' ) ) . fz_genre_chips_html( 20 ) . '</div>';
	}
	return $out . '</section>';
}
add_shortcode( 'fanza_browse', 'fz_browse_html' );

/* ==================================================================
 * サイトマップ(wp-sitemap.xml)に追加
 * ================================================================== */

function fz_all_view_urls() {
	$reg  = fz_registry();
	$urls = array( home_url( '/sale/' ), home_url( '/genre/' ), home_url( '/search/' ), home_url( '/goods/' ) );
	if ( $reg['actress'] ) {
		$urls[] = home_url( '/actress/' );
	}
	if ( count( fz_floors() ) > 1 ) {
		foreach ( fz_floors() as $fk ) {
			$urls[] = home_url( '/sale/' . $fk . '/' );
			if ( 'videoa' !== $fk ) {
				$urls[] = fz_floor_url( $fk );
			}
		}
	}
	foreach ( array_keys( $reg['actress'] ) as $id ) {
		$urls[] = fz_actress_url( $id );
	}
	foreach ( array_keys( $reg['genre'] ) as $id ) {
		$urls[] = fz_genre_url( $id );
	}
	return array_merge( $urls, fz_item_sitemap_urls() );
}

add_action(
	'init',
	function () {
		if ( ! function_exists( 'wp_register_sitemap_provider' ) || ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		$provider = new class() extends WP_Sitemaps_Provider {
			public function __construct() {
				$this->name        = 'fanza';
				$this->object_type = 'fanza';
			}
			public function get_url_list( $page_num, $object_subtype = '' ) {
				return array_map( fn( $u ) => array( 'loc' => $u ), fz_all_view_urls() );
			}
			public function get_max_num_pages( $object_subtype = '' ) {
				return 1;
			}
		};
		wp_register_sitemap_provider( 'fanza', $provider );
	},
	20
);

/* ==================================================================
 * /sale/ 今日の値下げ・セール
 * ================================================================== */

function fz_sale_stats( array $snap ) {
	static $cache = null;
	if ( null === $cache ) {
		$cache = array(
			'drops'  => count( fz_pt_drops( $snap['rows'], $snap['prev'] ) ),
			'sale'   => count( fz_pt_discount_ranking( $snap['rows'] ) ),
			'ending' => count( fz_pt_ending_soon( $snap['rows'], time() ) ),
		);
	}
	return $cache;
}

/** 売り場のトップページ(/doujin/ /comic/ /game/) */
function fz_floor_slugs() {
	return array( 'doujin' => 'doujin', 'comic' => 'comic', 'pcgame' => 'game' );
}

function fz_floor_from_slug( $slug ) {
	$k = array_search( $slug, fz_floor_slugs(), true );
	return false === $k ? '' : $k;
}

function fz_floor_url( $fk ) {
	return home_url( '/' . ( fz_floor_slugs()[ $fk ] ?? $fk ) . '/' );
}

function fz_floor_page_html( $fk ) {
	$f    = fz_floor_catalog()[ $fk ];
	$out  = '<article class="fz-profile fz-floor-page">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( $f['name'] ) . 'のセール・人気作品</h1></div></header>';
	$out .= '<p class="fz-profile-lead">' . esc_html( $f['name'] ) . 'の今日の値下げ・セール中の作品と、人気作品・新作をまとめています。価格は毎朝記録したものです。購入前にFANZAの販売ページで最新の価格をご確認ください。</p>';
	$out .= fz_floor_nav_html( $fk );
	if ( function_exists( 'fz_gacha_html' ) ) {
		$out .= fz_gacha_html( array( 'floor' => $fk ) ); // その売り場の作品だけのガチャ
	}
	if ( function_exists( 'fz_pt_snapshot' ) ) {
		$rows = array_values( array_filter( fz_pt_snapshot()['rows'], fn( $r ) => fz_item_floor_key( $r['item'] ) === $fk ) );
		$sale = array_slice( fz_pt_discount_ranking( $rows ), 0, 8 );
		if ( $sale ) {
			$out .= '<section class="fz-section">' . fz_section_head_html( 'いまセール中', '割引率の高い順', home_url( '/sale/' . $fk . '/' ) ) . '<div class="fz-items">';
			foreach ( $sale as $r ) {
				$out .= fz_item_card_html( $r['item'], '<span class="fz-badge fz-badge-drop">' . (int) $r['off'] . '%OFF</span>' );
			}
			$out .= '</div></section>';
		}
	}
	$out .= fz_list_section_html( '人気の作品', 'FANZAの売れている順', fz_items( array( 'floor_key' => $fk, 'sort' => 'rank', 'hits' => 12 ) ), 'fz_rank_badge' );
	$out .= fz_list_section_html( '新着の作品', '最近配信された順', fz_items( array( 'floor_key' => $fk, 'sort' => 'date', 'hits' => 8 ) ) );
	$out .= fz_floor_links_html( $fk );
	$out .= '<section class="fz-section"><h2 class="fz-section-title">' . esc_html( $f['label'] ) . 'のジャンル</h2>' . fz_genre_chips_html( 30, '', $fk ) . '</section>';
	return $out . '</article>';
}

/** いま見ている売り場(ページの種類から判断。わからなければメイン) */
function fz_current_floor() {
	$v = fz_view();
	if ( $v && in_array( $v['view'], array( 'floor', 'sale', 'maker', 'maker-index', 'list' ), true ) && ! empty( $v['floor'] ) ) {
		return $v['floor'];
	}
	if ( $v && 'item' === $v['view'] ) {
		$ifk = fz_item_floor_key( $v['data'] );
		return in_array( $ifk, fz_floors(), true ) ? $ifk : fz_floors()[0];
	}
	if ( $v && 'genre' === $v['view'] ) {
		return fz_genre_split( $v['id'] )[0];
	}
	if ( is_search() && isset( $_GET['fz_floor'] ) && in_array( $_GET['fz_floor'], fz_floors(), true ) ) { // phpcs:ignore WordPress.Security
		return sanitize_key( $_GET['fz_floor'] ); // phpcs:ignore WordPress.Security
	}
	return fz_floors()[0];
}

/** 売り場の切り替えリンク(動画=トップ / 同人 / 漫画 / ゲーム) */
function fz_floor_nav_html( $current = '' ) {
	if ( count( fz_floors() ) < 2 ) {
		return '';
	}
	$out = '<ul class="fz-floor-tabs">';
	foreach ( fz_floors() as $fk ) {
		$url   = 'videoa' === $fk ? home_url( '/' ) : fz_floor_url( $fk );
		$label = fz_floor_catalog()[ $fk ]['label'];
		$out  .= '<li>' . ( $fk === $current ? '<span class="is-current">' . esc_html( $label ) . '</span>' : '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' ) . '</li>';
	}
	return $out . '</ul>';
}

/** /sale/ の見出しに使う売り場の名前 */
function fz_sale_name( $floor = '' ) {
	$cat = fz_floor_catalog();
	if ( $floor ) {
		return $cat[ $floor ]['name'];
	}
	$fl = fz_floors();
	return 1 === count( $fl ) ? $cat[ $fl[0] ]['name'] : 'FANZA(' . implode( '・', array_map( fn( $k ) => $cat[ $k ]['label'], $fl ) ) . ')';
}

/** 売り場の切り替え(売り場が複数のとき) */
function fz_floor_tabs_html( $current = '' ) {
	if ( count( fz_floors() ) < 2 ) {
		return '';
	}
	$out = '<ul class="fz-floor-tabs">';
	$all = array( '' => 'すべて' );
	foreach ( fz_floors() as $fk ) {
		$all[ $fk ] = fz_floor_catalog()[ $fk ]['label'];
	}
	foreach ( $all as $fk => $label ) {
		$out .= '<li>' . ( $fk === $current ? '<span class="is-current">' . esc_html( $label ) . '</span>' : '<a href="' . esc_url( home_url( '/sale/' . ( $fk ? $fk . '/' : '' ) ) ) . '">' . esc_html( $label ) . '</a>' ) . '</li>';
	}
	return $out . '</ul>';
}

function fz_sale_page_html( array $snap, $floor = '' ) {
	$md    = wp_date( 'n月j日', strtotime( $snap['date'] ) );
	$st    = fz_sale_stats( $snap );
	$now   = time();
	$drops = array_slice( fz_pt_drops( $snap['rows'], $snap['prev'] ), 0, 40 );
	$sale  = array_slice( fz_pt_discount_ranking( $snap['rows'] ), 0, 40 );
	$end   = array_slice( fz_pt_ending_soon( $snap['rows'], $now ), 0, 24 );

	$out  = '<article class="fz-profile fz-sale">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( fz_sale_name( $floor ) ) . 'の今日の値下げ・セール</h1><p class="fz-profile-ruby">' . esc_html( $md ) . '更新(毎朝自動更新)</p></div></header>';
	$out .= '<p class="fz-profile-lead">' . esc_html( get_bloginfo( 'name' ) ) . 'が毎朝記録している' . esc_html( fz_sale_name( $floor ) ) . 'の作品の価格から、前日より値下げされた作品・いまセール中の作品・もうすぐセールが終わる作品をまとめました。価格は記録した時点のものです。購入前にFANZAの販売ページで最新の価格をご確認ください。</p>';
	$out .= fz_floor_tabs_html( $floor );
	$out .= '<ul class="fz-sale-stats"><li><a href="#drops"><b>' . (int) $st['drops'] . '</b>本<span>前日より値下げ</span></a></li><li><a href="#sale"><b>' . (int) $st['sale'] . '</b>本<span>セール中</span></a></li><li><a href="#ending"><b>' . (int) $st['ending'] . '</b>本<span>終了日つきセール</span></a></li></ul>';

	$section = function ( $id, $title, $sub, $rows, $badge ) {
		if ( ! $rows ) {
			return '';
		}
		$html = '<section class="fz-section" id="' . esc_attr( $id ) . '">' . fz_section_head_html( $title, $sub ) . '<div class="fz-items">';
		foreach ( $rows as $i => $r ) {
			$html .= fz_item_card_html( $r['item'], $badge( $r, $i ) );
		}
		return $html . '</div></section>';
	};
	$out .= $section(
		'drops',
		'前日より値下げされた作品',
		'値下げ率の高い順',
		$drops,
		fn( $r ) => '<span class="fz-badge fz-badge-drop">' . esc_html( number_format( $r['drop'] ) ) . '円値下げ</span><span class="fz-badge fz-badge-prev">前回 ' . esc_html( number_format( $r['prev_price'] ) ) . '円</span>'
	);
	if ( ! $drops ) {
		$out .= '<p class="fz-note" id="drops">今日は前日より値下げされた作品はありませんでした。いまセール中の作品は下にまとめています。</p>';
	}
	$out .= $section( 'sale', 'いまセール中の作品', '定価からの割引率が高い順', $sale, fn( $r, $i ) => '<span class="fz-badge fz-badge-rank">' . (int) ( $i + 1 ) . '位</span><span class="fz-badge fz-badge-drop">' . (int) $r['off'] . '%OFF</span>' );
	$out .= $section( 'ending', 'もうすぐセール終了', '終わる前にチェック', $end, fn( $r ) => '<span class="fz-badge fz-badge-time">' . esc_html( fz_pt_remaining_label( $r['end_ts'], $now ) ) . '</span>' );

	$guide = get_page_by_path( 'fanza-sale-types-tips', OBJECT, 'post' );
	if ( $guide && 'publish' === $guide->post_status ) {
		$out .= '<p class="fz-more-line"><a href="' . esc_url( get_permalink( $guide ) ) . '">FANZAのセールの種類と安く買うコツ ›</a></p>';
	}
	$out .= fz_browse_html();
	return $out . '</article>';
}
