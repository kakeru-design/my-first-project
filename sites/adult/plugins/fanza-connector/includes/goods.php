<?php
/**
 * FANZA通販のアダルトグッズ(DMM Webサービス ItemList: site=FANZA, service=mono, floor=goods)
 *
 * ショートコード:
 *   [fanza_goods title="人気のアダルトグッズ" sort="rank" hits="8"]
 *   [fanza_goods title="新着グッズ" sort="date"]
 *   [fanza_goods keyword="ローション" hits="12"]
 *   [fanza_goods genre_id="12345"]        ジャンルIDで絞り込み
 * API未設定・0件のときは、一般の閲覧者には何も表示しない(管理者には案内)。
 */

defined( 'ABSPATH' ) || exit;

/** グッズのカード */
function fz_goods_card_html( $item ) {
	$url   = $item['affiliateURL'] ?? '';
	$pr    = fz_item_prices( $item );
	$img   = $item['imageURL']['large'] ?? ( $item['imageURL']['list'] ?? ( $item['imageURL']['small'] ?? '' ) );
	$maker = $item['iteminfo']['maker'][0]['name'] ?? ( $item['iteminfo']['label'][0]['name'] ?? '' );

	$out  = '<article class="fz-item fz-goods">';
	$out .= '<a class="fz-item-link" href="' . esc_url( $url ) . '" ' . fz_link_attrs() . '>';
	$out .= '<div class="fz-item-thumb fz-goods-thumb">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="' . esc_attr( wp_trim_words( $item['title'] ?? '', 40, '…' ) ) . '" loading="lazy">' : '' ) . '</div>';
	$out .= '<div class="fz-item-body">';
	if ( $pr['off'] ) {
		$out .= '<span class="fz-off">' . (int) $pr['off'] . '%OFF</span>';
	}
	$out .= '<h3 class="fz-item-title">' . esc_html( $item['title'] ?? '' ) . '</h3>';
	if ( $maker ) {
		$out .= '<p class="fz-code">' . esc_html( $maker ) . '</p>';
	}
	if ( $pr['price'] ) {
		$out .= '<p class="fz-price">' . ( $pr['off'] ? '<del>' . number_format( $pr['list'] ) . '円</del> ' : '' )
			. '<strong>' . number_format( $pr['price'] ) . '円</strong>' . ( false !== strpos( (string) ( $item['prices']['price'] ?? '' ), '~' ) ? '〜' : '' ) . '</p>';
	}
	$out .= fz_stars_html( $item['review']['average'] ?? 0, $item['review']['count'] ?? 0 );
	$out .= '</div></a>';
	$out .= '<a class="fz-item-cta" href="' . esc_url( $url ) . '" ' . fz_link_attrs() . '>FANZA通販で見る<small>PR</small></a>';
	return $out . '</article>';
}

function fz_goods_html( $atts = array() ) {
	$a    = shortcode_atts(
		array(
			'title'    => '人気のアダルトグッズ',
			'sub'      => 'FANZA通販で売れているグッズ',
			'more'     => '',
			'keyword'  => '',
			'genre_id' => '',
			'sort'     => 'rank',
			'hits'     => 8,
			'floor'    => 'goods',
		),
		$atts
	);
	$args = array(
		'service' => 'mono',
		'floor'   => preg_replace( '/[^a-z_]/', '', $a['floor'] ),
		'keyword' => $a['keyword'],
		'sort'    => in_array( $a['sort'], array( 'rank', 'date', 'review', 'price', '-price', 'match' ), true ) ? $a['sort'] : 'rank',
		'hits'    => max( 1, min( 100, (int) $a['hits'] ) ),
	);
	if ( $a['genre_id'] ) {
		$args['article']    = 'genre';
		$args['article_id'] = preg_replace( '/\D/', '', $a['genre_id'] );
	}
	$items = fz_items( $args );
	if ( is_wp_error( $items ) || ! $items ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		return '<section class="fz-section">' . fz_section_head_html( $a['title'], $a['sub'] )
			. fz_admin_notice_html( is_wp_error( $items ) ? $items->get_error_message() : 'グッズが見つかりませんでした(条件を確認してください)。' ) . '</section>';
	}
	$out = '<section class="fz-section fz-goods-section">' . fz_section_head_html( $a['title'], $a['sub'], $a['more'] ) . '<div class="fz-items fz-goods-list">';
	foreach ( $items as $item ) {
		$out .= fz_goods_card_html( $item );
	}
	return $out . '</div></section>';
}
add_shortcode( 'fanza_goods', 'fz_goods_html' );

/* ------------------------------------------------------------------
 * アダルトグッズの専用ページ /goods/
 * ------------------------------------------------------------------ */

add_action(
	'init',
	function () {
		add_rewrite_rule( '^goods/?$', 'index.php?fz_view=goods', 'top' );
	},
	9 // pages.php の書き換えルールの反映(優先度10)より前に登録する
);

function fz_goods_url() {
	return home_url( '/goods/' );
}

function fz_goods_page_html() {
	$out  = '<article class="fz-profile fz-goods-page">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">アダルトグッズの人気ランキング・新作</h1><p class="fz-profile-ruby">FANZA通販のグッズ</p></div></header>';
	$out .= '<p class="fz-profile-lead">FANZA通販で売れているアダルトグッズを、人気順・新着順・評価の高い順にまとめています。価格や在庫は変わることがあるため、購入前にFANZA通販の販売ページでご確認ください。</p>';
	$out .= '<nav class="fz-goods-jump"><a href="#goods-rank">人気ランキング</a><a href="#goods-new">新着</a><a href="#goods-review">評価が高い</a></nav>';
	$out .= '<div id="goods-rank">' . fz_goods_html( array( 'title' => '人気ランキング', 'sub' => 'いま売れている順', 'sort' => 'rank', 'hits' => 20 ) ) . '</div>';
	$out .= '<div id="goods-new">' . fz_goods_html( array( 'title' => '新着グッズ', 'sub' => '最近発売されたグッズ', 'sort' => 'date', 'hits' => 12 ) ) . '</div>';
	$out .= '<div id="goods-review">' . fz_goods_html( array( 'title' => '評価が高いグッズ', 'sub' => 'レビューの評価が高い順', 'sort' => 'review', 'hits' => 12 ) ) . '</div>';
	return $out . '</article>';
}
