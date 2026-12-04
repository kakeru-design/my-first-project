<?php
/**
 * Kyotei Child テーマ関数(競艇解析)
 */

defined( 'ABSPATH' ) || exit;

/* トップ: 今日のレース(注目レース・場ごとの予想) */
add_action(
	'affiliate_base_front_top',
	function () {
		if ( shortcode_exists( 'kyotei_today' ) ) {
			echo do_shortcode( '[kyotei_today]' );
		} elseif ( current_user_can( 'activate_plugins' ) ) {
			echo '<p class="atk-warning">Kyotei Tools プラグインを有効化してください。</p>';
		}
	}
);

/* トップは主役のレース情報を最上部に出すため、サイト名の大きな帯は出さない */
add_filter( 'affiliate_base_show_hero', '__return_false' );
