<?php
/**
 * Beauty Child テーマ関数(美容品の価格比較サイト)
 */

defined( 'ABSPATH' ) || exit;

/* トップ: 今日の値下がり・カテゴリ */
add_action(
	'affiliate_base_front_top',
	function () {
		echo '<h1 class="btc-front-h1">人気コスメの最安値を、毎日チェック</h1>';
		echo '<p class="btc-front-lead">化粧水・美容液・日焼け止めなど人気の美容品の、楽天市場での最安値を毎朝記録しています。値下がりした商品や、1mLあたりの値段もひと目でわかります。</p>';
		if ( shortcode_exists( 'beauty_hikaku_top' ) ) {
			echo do_shortcode( '[beauty_hikaku_top]' );
		} elseif ( current_user_can( 'activate_plugins' ) ) {
			echo '<p class="atk-warning">Beauty Hikaku プラグインを有効化してください。</p>';
		}
	}
);

add_filter( 'affiliate_base_show_hero', '__return_false' );
add_filter( 'affiliate_base_site_title_tag', fn( $t ) => is_front_page() ? 'p' : $t );

/* ヘッダーのメニュー */
add_action(
	'affiliate_base_header_after',
	function () {
		$v     = function_exists( 'bh_view' ) ? bh_view() : null;
		$cur   = is_front_page() ? 'home' : ( $v && 'drops' === $v['view'] ? 'drops' : ( $v ? 'hikaku' : ( is_singular( 'post' ) || is_category() ? 'guide' : '' ) ) );
		$cat   = get_category_by_slug( 'guide' );
		$items = array(
			'home'   => array( home_url( '/' ), 'トップ' ),
			'drops'  => array( home_url( '/neshita/' ), '今日の値下がり' ),
			'hikaku' => array( home_url( '/hikaku/' ), '価格比較' ),
			'guide'  => array( $cat ? get_category_link( $cat ) : home_url( '/' ), '選び方' ),
		);
		echo '<nav class="btc-header-nav" aria-label="メニュー"><ul>';
		foreach ( $items as $k => $it ) {
			echo '<li><a href="' . esc_url( $it[0] ) . '" class="' . ( $k === $cur ? 'is-current' : '' ) . '">' . esc_html( $it[1] ) . '</a></li>';
		}
		echo '</ul></nav>';
	}
);
