<?php
/**
 * Brand Child テーマ関数(ブランドバッグの中古相場サイト)
 */

defined( 'ABSPATH' ) || exit;

/* トップ: 値上がり・値下がり、ブランドから探す */
add_action(
	'affiliate_base_front_top',
	function () {
		echo '<h1 class="bc-front-h1">ブランドバッグの中古相場を、毎日記録</h1>';
		echo '<p class="bc-front-lead">エルメス・シャネル・ルイ・ヴィトンなど人気バッグの中古相場を、楽天市場の出品価格から毎日記録しています。買うときも売るときも、いまの相場の確認にどうぞ。</p>';
		if ( shortcode_exists( 'brand_souba_top' ) ) {
			echo do_shortcode( '[brand_souba_top]' );
		} elseif ( current_user_can( 'activate_plugins' ) ) {
			echo '<p class="atk-warning">Brand Souba プラグインを有効化してください。</p>';
		}
	}
);

add_filter( 'affiliate_base_show_hero', '__return_false' );
add_filter( 'affiliate_base_site_title_tag', fn( $t ) => is_front_page() ? 'p' : $t );

/* ヘッダーのメニュー */
add_action(
	'affiliate_base_header_after',
	function () {
		$v     = function_exists( 'bs_view' ) ? bs_view() : null;
		$cur   = is_front_page() ? 'home' : ( $v ? 'souba' : ( is_singular( 'post' ) || is_category() ? 'guide' : '' ) );
		$cat   = get_category_by_slug( 'guide' );
		$items = array(
			'home'  => array( home_url( '/' ), 'トップ' ),
			'souba' => array( home_url( '/souba/' ), '相場一覧' ),
			'guide' => array( $cat ? get_category_link( $cat ) : home_url( '/' ), '売り方・買い方' ),
		);
		echo '<nav class="bc-header-nav" aria-label="メニュー"><ul>';
		foreach ( $items as $k => $it ) {
			echo '<li><a href="' . esc_url( $it[0] ) . '" class="' . ( $k === $cur ? 'is-current' : '' ) . '">' . esc_html( $it[1] ) . '</a></li>';
		}
		echo '</ul></nav>';
	}
);

/*
 * モデルのページの「売るときの目安」に、買取店の比較を出す。
 * affiliate-links.json に "kind": "買取" の案件を入れると、ここに並ぶ(URLが仮のままなら出さない)。
 */
add_filter(
	'bs_sell_html',
	function ( $html ) {
		if ( ! function_exists( 'atk_links' ) || ! shortcode_exists( 'aff_ranking' ) ) {
			return $html;
		}
		$slugs = array();
		foreach ( atk_links() as $slug => $l ) {
			if ( '買取' === ( $l['kind'] ?? '' ) && ! atk_is_placeholder( $l ) ) {
				$slugs[] = $slug;
			}
		}
		return $slugs ? $html . do_shortcode( '[aff_ranking slugs="' . esc_attr( implode( ',', $slugs ) ) . '"]' ) : $html;
	}
);
