<?php
/**
 * プラグインが用意するページ(WordPressの固定ページは作らない)
 *   /hikaku/                       全商品の比較(区分・予算・並び順で絞り込み)
 *   /hikaku/{カテゴリ}/              カテゴリ別の比較
 *   /hikaku/{カテゴリ}/{商品}/        商品の最安値・価格推移・お店ごとの価格
 *   /neshita/                      今日値下がりした商品
 *
 * 記録が7日分たまるまで、商品のページを検索エンジンに登録しない。絞り込んだ一覧も登録しない。
 */

defined( 'ABSPATH' ) || exit;

const BH_REWRITE_VERSION = '1';
const BH_INDEX_MIN_DAYS  = 7;

add_action(
	'init',
	function () {
		add_rewrite_rule( '^hikaku/?$', 'index.php?bh_view=list', 'top' );
		add_rewrite_rule( '^hikaku/([a-z0-9-]+)/?$', 'index.php?bh_view=list&bh_cat=$matches[1]', 'top' );
		add_rewrite_rule( '^hikaku/([a-z0-9-]+)/([a-z0-9-]+)/?$', 'index.php?bh_view=product&bh_cat=$matches[1]&bh_slug=$matches[2]', 'top' );
		add_rewrite_rule( '^neshita/?$', 'index.php?bh_view=drops', 'top' );
		if ( get_option( 'bh_rewrite_version' ) !== BH_REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'bh_rewrite_version', BH_REWRITE_VERSION );
		}
	}
);

add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( 'bh_view', 'bh_cat', 'bh_slug' ) ) );

/** 一覧の絞り込み条件(URLの ?tag= &max= &sort=) */
function bh_list_args() {
	// phpcs:disable WordPress.Security.NonceVerification
	$tag  = sanitize_text_field( wp_unslash( (string) ( $_GET['tag'] ?? '' ) ) );
	$max  = (int) ( $_GET['max'] ?? 0 );
	$sort = sanitize_key( (string) ( $_GET['sort'] ?? '' ) );
	// phpcs:enable
	return array(
		'tag'  => in_array( $tag, bh_tags(), true ) ? $tag : '',
		'max'  => in_array( $max, array( 1000, 2000, 3000, 5000, 10000 ), true ) ? $max : 0,
		'sort' => in_array( $sort, array( 'unit', 'price', 'drop' ), true ) ? $sort : 'unit',
	);
}

function bh_view() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$view = (string) get_query_var( 'bh_view' );
	$cat  = (string) get_query_var( 'bh_cat' );
	if ( '' === $view ) {
		return $cache = null;
	}
	if ( 'drops' === $view ) {
		return $cache = array( 'view' => 'drops', 'indexed' => true );
	}
	if ( '' !== $cat && ! isset( bh_categories()[ $cat ] ) ) {
		return $cache = array( 'view' => '404' );
	}
	if ( 'list' === $view ) {
		$a = bh_list_args();
		return $cache = array( 'view' => 'list', 'cat' => $cat, 'args' => $a, 'indexed' => '' === $a['tag'] && 0 === $a['max'] && 'unit' === $a['sort'] );
	}
	$p = bh_product( (string) get_query_var( 'bh_slug' ) );
	if ( ! $p || $p['cat'] !== $cat ) {
		return $cache = array( 'view' => '404' );
	}
	return $cache = array( 'view' => 'product', 'product' => $p, 'indexed' => count( bh_history( $p['slug'] ) ) >= BH_INDEX_MIN_DAYS );
}

function bh_view_ok() {
	$v = bh_view();
	return $v && '404' !== $v['view'];
}

function bh_view_url( array $v ) {
	switch ( $v['view'] ) {
		case 'product':
			return bh_product_url( $v['product'] );
		case 'drops':
			return home_url( '/neshita/' );
		default:
			return '' === $v['cat'] ? home_url( '/hikaku/' ) : bh_cat_url( $v['cat'] );
	}
}

add_action(
	'template_redirect',
	function () {
		$v = bh_view();
		if ( $v && '404' === $v['view'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	},
	5
);

add_filter( 'redirect_canonical', fn( $url ) => bh_view_ok() ? false : $url );

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! bh_view_ok() ) {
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
		if ( bh_view_ok() ) {
			$classes[] = 'bh-page';
			$classes[] = 'bh-page-' . bh_view()['view'];
		}
		return $classes;
	}
);

function bh_view_meta( array $v ) {
	$top = array( home_url( '/hikaku/' ), '価格比較' );
	switch ( $v['view'] ) {
		case 'product':
			$p    = $v['product'];
			$h    = bh_history( $p['slug'] );
			$last = $h ? end( $h ) : null;
			$lab  = bh_label( $p );
			return array(
				'title' => $lab . 'の最安値・価格推移' . ( $last ? '(' . wp_date( 'n月j日', strtotime( $last['d'] ) ) . '更新)' : '' ),
				'desc'  => $last
					? wp_date( 'n月j日', strtotime( $last['d'] ) ) . '時点の' . $lab . 'の楽天市場での最安値は' . bh_yen( $last['lo'] ) . '(1' . $p['unit'] . 'あたり' . number_format( bh_unit_price( $p, $last['lo'] ), 1 ) . '円)。お店ごとの価格・送料・ポイントと、毎日記録している価格の推移をまとめました。'
					: $lab . 'の楽天市場での価格を、毎日記録しています。',
				'crumb' => array( $top, array( bh_cat_url( $p['cat'] ), $p['cat_name'] ), array( '', $p['brand'] . ' ' . $p['name'] ) ),
			);
		case 'drops':
			return array(
				'title' => '今日値下がりした美容品(' . wp_date( 'n月j日' ) . '更新)',
				'desc'  => '人気の化粧水・美容液・日焼け止めなどのうち、楽天市場での最安値が前の7日間より下がった商品をまとめました。毎朝自動で更新しています。',
				'crumb' => array( array( '', '今日の値下がり' ) ),
			);
		default:
			$cn = '' === $v['cat'] ? '' : bh_categories()[ $v['cat'] ]['name'];
			$n  = '' === $v['cat'] ? count( bh_products() ) : count( bh_categories()[ $v['cat'] ]['products'] );
			return array(
				'title' => ( $cn ? $cn : '人気の美容品' ) . 'の価格比較|最安値と1mL(1g)あたりの値段で比べる',
				'desc'  => ( $cn ? '人気の' . $cn : '化粧水・美容液・日焼け止めなど人気の美容品' ) . $n . '商品の、楽天市場での最安値を毎日記録しています。1mL(1g)あたりの値段や、値下がりした商品がひと目でわかります。',
				'crumb' => $cn ? array( $top, array( '', $cn ) ) : array( array( '', '価格比較' ) ),
			);
	}
}

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( bh_view_ok() ) {
			$parts['title'] = bh_view_meta( bh_view() )['title'];
		}
		return $parts;
	}
);

add_filter( 'affiliate_base_meta_description', fn( $desc ) => bh_view_ok() ? bh_view_meta( bh_view() )['desc'] : $desc );

add_action(
	'wp_head',
	function () {
		if ( ! bh_view_ok() ) {
			return;
		}
		$v = bh_view();
		if ( empty( $v['indexed'] ) ) {
			echo '<meta name="robots" content="noindex,follow">' . "\n";
		}
		echo '<link rel="canonical" href="' . esc_url( bh_view_url( $v ) ) . '">' . "\n";
	}
);

/* ==================================================================
 * 本文
 * ================================================================== */

function bh_view_html( array $v ) {
	switch ( $v['view'] ) {
		case 'product':
			return bh_product_html( $v['product'] );
		case 'drops':
			return bh_drops_html();
		default:
			return bh_list_html( $v['cat'], $v['args'] );
	}
}

/** 商品カード(一覧・値下がり用) */
function bh_card_html( array $p, array $s ) {
	$last = $s['last'] ?? null;
	$off  = bh_offers( $p['slug'] );
	$img  = $off['offers'][0]['img'] ?? '';
	$o    = '<li class="bh-card"><a href="' . esc_url( bh_product_url( $p ) ) . '">';
	$o   .= '<span class="bh-card-img">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" width="120" height="120" loading="lazy" decoding="async">' : '' ) . '</span>';
	$o   .= '<span class="bh-card-body"><span class="bh-card-brand">' . esc_html( $p['brand'] ) . '</span>';
	$o   .= '<span class="bh-card-name">' . esc_html( $p['name'] ) . '</span>';
	if ( $last ) {
		$o .= '<span class="bh-card-price">' . esc_html( bh_yen( $last['lo'] ) ) . '<small>〜</small></span>';
		$o .= '<span class="bh-card-unit">1' . esc_html( $p['unit'] ) . 'あたり ' . esc_html( number_format( bh_unit_price( $p, $last['lo'] ), 1 ) ) . '円</span>';
	} else {
		$o .= '<span class="bh-card-unit">価格を記録中</span>';
	}
	if ( null !== ( $s['drop'] ?? null ) ) {
		$o .= '<span class="bh-badge bh-badge-drop">' . esc_html( number_format( $s['drop'], 1 ) ) . '%値下がり</span>';
	}
	if ( ! empty( $s['low'] ) ) {
		$o .= '<span class="bh-badge bh-badge-low">記録上の最安値</span>';
	}
	return $o . '</span></a></li>';
}

/** 絞り込みのフォーム(ネットショップの絞り込みのように、選ぶだけで一覧が変わる) */
function bh_filter_html( $cat, array $a ) {
	$base = '' === $cat ? home_url( '/hikaku/' ) : bh_cat_url( $cat );
	$o    = '<form class="bh-filter" method="get" action="' . esc_url( $base ) . '">';
	$o   .= '<div class="bh-chips" role="group" aria-label="カテゴリ"><a href="' . esc_url( home_url( '/hikaku/' ) ) . '" class="' . ( '' === $cat ? 'is-on' : '' ) . '">すべて</a>';
	foreach ( bh_categories() as $cs => $c ) {
		$o .= '<a href="' . esc_url( bh_cat_url( $cs ) ) . '" class="' . ( $cs === $cat ? 'is-on' : '' ) . '">' . esc_html( $c['name'] ) . '</a>';
	}
	$o .= '</div><div class="bh-selects">';
	$o .= '<label>区分<select name="tag" onchange="this.form.submit()"><option value="">すべて</option>';
	foreach ( bh_tags() as $t ) {
		$o .= '<option value="' . esc_attr( $t ) . '"' . selected( $a['tag'], $t, false ) . '>' . esc_html( $t ) . '</option>';
	}
	$o .= '</select></label><label>予算<select name="max" onchange="this.form.submit()"><option value="0">指定なし</option>';
	foreach ( array( 1000, 2000, 3000, 5000, 10000 ) as $m ) {
		$o .= '<option value="' . $m . '"' . selected( $a['max'], $m, false ) . '>' . esc_html( number_format( $m ) ) . '円以下</option>';
	}
	$o .= '</select></label><label>並び順<select name="sort" onchange="this.form.submit()">';
	foreach ( array( 'unit' => '1mL(1g)あたりが安い順', 'price' => '価格が安い順', 'drop' => '値下がりが大きい順' ) as $k => $l ) {
		$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $a['sort'], $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	$o .= '</select></label><noscript><button type="submit">絞り込む</button></noscript></div></form>';
	return $o;
}

function bh_list_html( $cat, array $a ) {
	$sum  = bh_summary();
	$cn   = '' === $cat ? '' : bh_categories()[ $cat ]['name'];
	$rows = array_filter( bh_products(), fn( $p ) => '' === $cat || $p['cat'] === $cat );
	if ( $a['tag'] ) {
		$rows = array_filter( $rows, fn( $p ) => in_array( $a['tag'], $p['tags'], true ) );
	}
	if ( $a['max'] ) {
		$rows = array_filter( $rows, fn( $p ) => ( $sum[ $p['slug'] ]['last']['lo'] ?? PHP_INT_MAX ) <= $a['max'] );
	}
	$key = function ( $p ) use ( $sum, $a ) {
		$last = $sum[ $p['slug'] ]['last'] ?? null;
		if ( ! $last ) {
			return PHP_INT_MAX;
		}
		if ( 'drop' === $a['sort'] ) {
			return -1 * (float) ( $sum[ $p['slug'] ]['drop'] ?? 0 );
		}
		return 'price' === $a['sort'] ? $last['lo'] : bh_unit_price( $p, $last['lo'] );
	};
	uasort( $rows, fn( $x, $y ) => $key( $x ) <=> $key( $y ) );

	$o  = '<h1 class="bh-h1">' . esc_html( $cn ? $cn . 'の価格比較' : '人気の美容品の価格比較' ) . '</h1>';
	$o .= '<p class="bh-lead">楽天市場での最安値を毎朝記録しています。容量の違う商品も、1mL(1g)あたりの値段で比べられます。</p>';
	$o .= bh_filter_html( $cat, $a );
	if ( ! $rows ) {
		return $o . '<p class="bh-muted">条件に合う商品はありません。条件を変えてみてください。</p>' . bh_method_html();
	}
	$o .= '<p class="bh-count">' . count( $rows ) . '商品</p><ul class="bh-cards">';
	foreach ( $rows as $p ) {
		$o .= bh_card_html( $p, $sum[ $p['slug'] ] ?? array() );
	}
	return $o . '</ul>' . bh_method_html();
}

function bh_drops_html() {
	$drops = bh_drops();
	$sum   = bh_summary();
	$o     = '<h1 class="bh-h1">今日値下がりした美容品</h1>';
	$o    .= '<p class="bh-lead">楽天市場での最安値が、前の7日間(の中央値)より3%以上下がった商品です。毎朝自動で更新しています。</p>';
	if ( $drops ) {
		$o .= '<ul class="bh-cards">';
		foreach ( $drops as $slug => $s ) {
			$o .= bh_card_html( bh_product( $slug ), $s );
		}
		$o .= '</ul>';
	} else {
		$o .= '<p class="bh-muted">今日は値下がりした商品はありませんでした。</p>';
	}
	$lows = array_filter( $sum, fn( $s, $k ) => $s['low'] && ! isset( $drops[ $k ] ), ARRAY_FILTER_USE_BOTH );
	if ( $lows ) {
		$o .= '<section class="bh-section"><h2>記録を始めてから一番安い商品</h2><ul class="bh-cards">';
		foreach ( $lows as $slug => $s ) {
			$o .= bh_card_html( bh_product( $slug ), $s );
		}
		$o .= '</ul></section>';
	}
	return $o . bh_method_html();
}

function bh_product_html( array $p ) {
	$lab  = bh_label( $p );
	$h    = bh_history( $p['slug'] );
	$last = $h ? end( $h ) : null;
	$s    = bh_summary()[ $p['slug'] ] ?? array();
	$o    = '<h1 class="bh-h1">' . esc_html( $lab ) . 'の最安値・価格推移</h1>';
	$o   .= '<p class="bh-spec">' . esc_html( $p['cat_name'] . ' / 容量 ' . $p['size'] . $p['unit'] ) . ( $p['tags'] ? ' / ' . esc_html( implode( '・', $p['tags'] ) ) : '' ) . '</p>';
	if ( ! $last ) {
		$o .= '<p class="bh-lead">' . esc_html( $lab ) . 'の価格は、記録を始めたばかりです。毎朝、楽天市場の価格を取得して、このページに載せていきます。</p>';
		return $o . bh_method_html();
	}
	$date = wp_date( 'Y年n月j日', strtotime( $last['d'] ) );
	$o   .= '<p class="bh-lead">' . esc_html( $date ) . '時点で、楽天市場の' . (int) $last['n'] . '件の出品のうち最安値は<strong>' . esc_html( bh_yen( $last['lo'] ) ) . '</strong>です。</p>';
	$o   .= '<dl class="bh-stats">';
	$o   .= '<div><dt>最安値</dt><dd>' . esc_html( bh_yen( $last['lo'] ) ) . '</dd></div>';
	$o   .= '<div><dt>ポイント還元後の目安</dt><dd>' . esc_html( bh_yen( $last['eff'] ) ) . '</dd></div>';
	$o   .= '<div><dt>1' . esc_html( $p['unit'] ) . 'あたり</dt><dd>' . esc_html( number_format( bh_unit_price( $p, $last['lo'] ), 1 ) ) . '円</dd></div>';
	$o   .= '<div><dt>前の7日間と比べて</dt><dd>' . ( null !== ( $s['drop'] ?? null ) ? '<span class="bh-down">' . esc_html( number_format( $s['drop'], 1 ) ) . '%安い</span>' : ( null !== ( $s['ref'] ?? null ) ? 'ほぼ同じか高い' : 'ー' ) ) . '</dd></div>';
	$o   .= '</dl>';
	$o   .= bh_offers_html( $p );
	if ( count( $h ) >= 2 ) {
		$o .= '<section class="bh-section"><h2>最安値の推移</h2>' . bh_chart_svg( $h, $lab ) . '</section>';
	}
	$o .= bh_compare_html( $p );
	return $o . bh_method_html();
}

/** お店ごとの価格(安い順) */
function bh_offers_html( array $p ) {
	$off = bh_offers( $p['slug'] );
	if ( empty( $off['offers'] ) ) {
		return '';
	}
	$o = '<section class="bh-section"><h2>お店ごとの価格(安い順)</h2><p class="bh-pr">PR 楽天市場の出品です(' . esc_html( wp_date( 'n月j日', strtotime( $off['date'] ) ) ) . '時点。価格・在庫は変わることがあります)</p><ul class="bh-offers">';
	foreach ( array_slice( $off['offers'], 0, 6 ) as $i => $it ) {
		$o .= '<li class="bh-offer' . ( 0 === $i ? ' is-best' : '' ) . '">';
		$o .= '<div class="bh-offer-main"><span class="bh-offer-shop">' . esc_html( $it['shop'] ) . '</span>';
		$o .= '<span class="bh-offer-price">' . esc_html( bh_yen( $it['price'] ) ) . '</span>';
		$o .= '<span class="bh-offer-meta">' . ( $it['ship'] ? '送料込み' : '送料別' ) . ' / ポイント' . (int) $it['point'] . '倍' . ( $it['rn'] ? ' / レビュー' . esc_html( number_format( $it['rv'], 1 ) ) . '(' . (int) $it['rn'] . '件)' : '' ) . '</span></div>';
		$o .= '<a class="bh-buy" href="' . esc_url( $it['url'] ) . '" target="_blank" rel="sponsored nofollow noopener">楽天で見る</a></li>';
	}
	return $o . '</ul><p class="bh-note">送料別の商品は、表示の価格に送料が加わります。ポイントの倍率は通常の分だけで、キャンペーンの上乗せは含みません。</p></section>';
}

/** 同じカテゴリの商品を1mL(1g)あたりの値段で比べる */
function bh_compare_html( array $p ) {
	$sum  = bh_summary();
	$rows = array_filter( bh_products(), fn( $q ) => $q['cat'] === $p['cat'] && ! empty( $sum[ $q['slug'] ]['last'] ) );
	if ( count( $rows ) < 2 ) {
		return '';
	}
	uasort( $rows, fn( $x, $y ) => bh_unit_price( $x, $sum[ $x['slug'] ]['last']['lo'] ) <=> bh_unit_price( $y, $sum[ $y['slug'] ]['last']['lo'] ) );
	$o = '<section class="bh-section"><h2>ほかの' . esc_html( $p['cat_name'] ) . 'と比べる</h2><div class="bh-table-wrap"><table class="bh-table"><thead><tr><th>商品</th><th>最安値</th><th>容量</th><th>1mL(1g)あたり</th></tr></thead><tbody>';
	foreach ( $rows as $q ) {
		$lo = $sum[ $q['slug'] ]['last']['lo'];
		$me = $q['slug'] === $p['slug'];
		$o .= '<tr' . ( $me ? ' class="is-me"' : '' ) . '><th scope="row">' . ( $me ? esc_html( bh_label( $q ) ) : '<a href="' . esc_url( bh_product_url( $q ) ) . '">' . esc_html( bh_label( $q ) ) . '</a>' ) . '</th>';
		$o .= '<td>' . esc_html( bh_yen( $lo ) ) . '</td><td>' . esc_html( $q['size'] . $q['unit'] ) . '</td><td>' . esc_html( number_format( bh_unit_price( $q, $lo ), 1 ) ) . '円</td></tr>';
	}
	return $o . '</tbody></table></div><p class="bh-note">1mL(1g)あたりの値段は、最安値を容量で割った目安です。使う量は商品によって違います。</p></section>';
}

function bh_method_html() {
	return '<aside class="bh-method"><h2>価格の調べ方</h2><ul>'
		. '<li>毎朝、楽天市場の商品検索APIで商品名を検索し、販売中の出品の価格を取得しています(税込)。</li>'
		. '<li>商品名・容量・価格の範囲で、別の商品やセット品・お試しサイズを除いています。まれに別の商品が混ざることがあるので、購入前にお店のページで容量をご確認ください。</li>'
		. '<li>商品の効果・効能を説明するサイトではありません。肌に合うかどうかは、お店や公式サイトの説明をご確認ください。</li>'
		. '</ul></aside>';
}

/* ==================================================================
 * トップページ用のショートコード
 * ================================================================== */
add_shortcode(
	'beauty_hikaku_top',
	function () {
		$drops = bh_drops();
		$o     = '';
		if ( $drops ) {
			$o .= '<section class="bh-section"><h2>今日値下がりした商品</h2><ul class="bh-cards">';
			foreach ( array_slice( $drops, 0, 6, true ) as $slug => $s ) {
				$o .= bh_card_html( bh_product( $slug ), $s );
			}
			$o .= '</ul><p class="bh-more"><a href="' . esc_url( home_url( '/neshita/' ) ) . '">値下がりした商品をすべて見る</a></p></section>';
		}
		$o .= '<section class="bh-section"><h2>カテゴリから探す</h2><ul class="bh-cats">';
		foreach ( bh_categories() as $cs => $c ) {
			$o .= '<li><a href="' . esc_url( bh_cat_url( $cs ) ) . '">' . esc_html( $c['name'] ) . '<small>' . count( $c['products'] ) . '商品</small></a></li>';
		}
		$o .= '</ul><p class="bh-more"><a href="' . esc_url( home_url( '/hikaku/' ) ) . '">すべての商品を比べる</a></p></section>';
		return $o;
	}
);

/* ==================================================================
 * サイトマップ(WordPress標準の wp-sitemap.xml に追加)
 * ================================================================== */
add_action(
	'init',
	function () {
		if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		wp_register_sitemap_provider(
			'hikaku',
			new class() extends WP_Sitemaps_Provider {
				public function __construct() {
					$this->name        = 'hikaku';
					$this->object_type = 'hikaku';
				}
				public function get_url_list( $page_num, $object_subtype = '' ) {
					$urls = array( array( 'loc' => home_url( '/hikaku/' ) ), array( 'loc' => home_url( '/neshita/' ) ) );
					foreach ( array_keys( bh_categories() ) as $cs ) {
						$urls[] = array( 'loc' => bh_cat_url( $cs ) );
					}
					foreach ( bh_summary() as $slug => $s ) {
						if ( $s['days'] >= BH_INDEX_MIN_DAYS ) {
							$urls[] = array( 'loc' => bh_product_url( bh_product( $slug ) ), 'lastmod' => $s['last']['d'] );
						}
					}
					return $urls;
				}
				public function get_max_num_pages( $object_subtype = '' ) {
					return 1;
				}
			}
		);
	}
);
