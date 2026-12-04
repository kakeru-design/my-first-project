<?php
/**
 * Kyotei Child テーマ関数(競艇解析)
 */

defined( 'ABSPATH' ) || exit;

/* トップ: 今日のレース(注目レース・場ごとの予想) */
add_action(
	'affiliate_base_front_top',
	function () {
		echo '<div class="kt-hero"><img src="' . esc_url( get_stylesheet_directory_uri() . '/assets/hero.jpg' ) . '" alt="競艇をもっと、面白く。公式データで見る競艇予想" width="830" height="310" fetchpriority="high"></div>';
		if ( shortcode_exists( 'kyotei_today' ) ) {
			echo do_shortcode( '[kyotei_today]' );
		} elseif ( current_user_can( 'activate_plugins' ) ) {
			echo '<p class="atk-warning">Kyotei Tools プラグインを有効化してください。</p>';
		}
	}
);

/* トップは主役のレース情報を最上部に出すため、サイト名の大きな帯は出さない */
add_filter( 'affiliate_base_show_hero', '__return_false' );

/* SNSでリンクを貼ったときの画像(カスタマイザーで未設定なら、テーマの共有用画像を使う) */
add_filter( 'theme_mod_affiliate_base_og_image', fn( $v ) => $v ? $v : get_stylesheet_directory_uri() . '/assets/og.jpg' );
