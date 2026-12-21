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

/* トップのh1は「今日の競艇予想」(プラグイン側)にするので、ヘッダーのサイト名はh1にしない */
add_filter( 'affiliate_base_site_title_tag', fn( $t ) => is_front_page() ? 'p' : $t );

/* SNSでリンクを貼ったときの画像(カスタマイザーで未設定なら、テーマの共有用画像を使う) */
add_filter( 'theme_mod_affiliate_base_og_image', fn( $v ) => $v ? $v : get_stylesheet_directory_uri() . '/assets/og.jpg' );

/* ヘッダーのメニュー: 今日の予想・的中実績・チャレンジ・レース場・選手・記事 */
add_action(
	'affiliate_base_header_after',
	function () {
		$v     = function_exists( 'kt_view' ) ? kt_view() : null;
		$cur   = is_front_page() || ( $v && in_array( $v['view'], array( 'day', 'race' ), true ) ) ? 'today' : ( $v && 'record' === $v['view'] ? 'record' : ( $v && in_array( $v['view'], array( 'venue', 'venues', 'points' ), true ) ? 'venue' : ( $v && 'challenge' === $v['view'] ? 'challenge' : ( $v && in_array( $v['view'], array( 'racer', 'racers' ), true ) ? 'racer' : ( is_singular( 'post' ) || is_category() ? 'guide' : '' ) ) ) ) );
		$cat   = get_category_by_slug( 'kyotei-kihon' );
		$items = array(
			'today'  => array( home_url( '/' ), '今日の予想' ),
			'record'    => array( home_url( '/record/' ), '的中実績' ),
			'challenge' => array( home_url( '/challenge/' ), '1万円チャレンジ' ),
			'venue'     => array( home_url( '/venue/' ), 'レース場' ),
			'racer'     => array( home_url( '/racer/' ), '選手' ),
			'guide'  => array( $cat ? get_category_link( $cat ) : home_url( '/' ), '競艇の基本' ),
		);
		echo '<nav class="kt-header-nav" aria-label="メニュー"><ul>';
		foreach ( $items as $k => $it ) {
			echo '<li><a href="' . esc_url( $it[0] ) . '" class="' . ( $k === $cur ? 'is-current' : '' ) . '">' . esc_html( $it[1] ) . '</a></li>';
		}
		echo '</ul></nav>';
	}
);

/* 記事(投稿)の最後に、Amazonの関連アイテム枠(トラッキングIDを設定したときだけ表示) */
add_filter(
	'the_content',
	function ( $content ) {
		if ( is_singular( 'post' ) && in_the_loop() && is_main_query() && shortcode_exists( 'kyotei_books' ) ) {
			$content .= do_shortcode( '[kyotei_books]' );
		}
		return $content;
	},
	20
);

/* フッターに note へのリンク(同じ「競艇解析」のアカウント) */
add_action(
	'affiliate_base_footer_notes',
	function () {
		echo '<p class="kt-note-link"><a href="https://note.com/kyoutei_kaiseki" target="_blank" rel="noopener">noteでも「今日の勝負レース3つ」を毎日公開しています</a></p>';
	},
	5
);

/* トップの新着記事は5本だけ(小さいサムネの一覧)。続きは「競艇の基本」の記事一覧へ */
add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_home() && ! $q->is_paged() ) {
			$q->set( 'posts_per_page', 5 );
		}
	}
);
add_action(
	'loop_end',
	function ( $q ) {
		if ( $q->is_main_query() && $q->is_home() && ! $q->is_paged() ) {
			$cat = get_category_by_slug( 'kyotei-kihon' );
			echo '<a class="kt-more-posts" href="' . esc_url( $cat ? get_category_link( $cat ) : home_url( '/?paged=2' ) ) . '">記事をもっと見る ›</a>';
		}
	}
);
