<?php
/**
 * ガチャ(ランダム表示)
 *   作品ガチャ: 毎朝の価格の記録(人気上位+新作 約600本)からランダムに4本
 *   女優ガチャ: 女優の登録簿(人気作品に出た女優)からランダムに3人
 * 「もう一回」ボタンで REST(/wp-json/fanza/v1/gacha?type=items|actress)から引き直す。
 *
 * ショートコード: [fanza_gacha]
 */

defined( 'ABSPATH' ) || exit;

const FZ_GACHA_ITEMS   = 4;
const FZ_GACHA_ACTRESS = 3;

/** 作品ガチャの1回分のカードHTML */
function fz_gacha_items_html() {
	if ( ! function_exists( 'fz_pt_snapshot' ) ) {
		return '';
	}
	$rows = fz_pt_snapshot()['rows'];
	if ( ! $rows ) {
		return '';
	}
	$pick = (array) array_rand( $rows, min( FZ_GACHA_ITEMS, count( $rows ) ) );
	shuffle( $pick );
	$out = '';
	foreach ( $pick as $i ) {
		$r   = $rows[ $i ];
		$off = fz_pt_off_rate( $r['price'], $r['list_price'] );
		if ( $off >= 50 ) {
			$badge = '<span class="fz-badge fz-gacha-rare is-ssr">大当たり ' . (int) $off . '%OFF</span>';
		} elseif ( $off >= 20 ) {
			$badge = '<span class="fz-badge fz-gacha-rare is-sr">当たり ' . (int) $off . '%OFF</span>';
		} else {
			$badge = '';
		}
		$out .= fz_item_card_html( $r['item'], $badge );
	}
	return $out;
}

/** 女優ガチャの1回分のカードHTML */
function fz_gacha_actress_html() {
	$reg = fz_registry()['actress'];
	$reg = array_filter( $reg, fn( $a ) => '' !== $a['name'] );
	if ( ! $reg ) {
		return '';
	}
	$ids = (array) array_rand( $reg, min( FZ_GACHA_ACTRESS, count( $reg ) ) );
	shuffle( $ids );
	$best = array_map( fn( $r ) => (string) ( $r['actress_id'] ?? '' ), fz_featured_rows() );
	$out  = '';
	foreach ( $ids as $id ) {
		$id    = (string) $id;
		$a     = fz_actress( $id );
		$name  = $a['name'] ?? $reg[ $id ]['name'];
		$photo = $a['imageURL']['large'] ?? ( $a['imageURL']['small'] ?? '' );
		$is_b5 = in_array( $id, $best, true );
		$out  .= '<article class="fz-card fz-gacha-card" data-rare="' . ( $is_b5 ? 'ssr' : 'n' ) . '">';
		$out  .= fz_card_photo_html( $photo, $name, null, $is_b5 ? 'ベスト5が出た!' : '女優ガチャ', $is_b5 ? '' : 'fz-card-badge-trend' );
		$out  .= '<div class="fz-card-body"><h3 class="fz-card-name"><a href="' . esc_url( fz_actress_url( $id ) ) . '">' . esc_html( $name ) . '</a></h3>';
		$ruby  = $a['ruby'] ?? $reg[ $id ]['ruby'];
		if ( $ruby ) {
			$out .= '<p class="fz-card-ruby">' . esc_html( $ruby ) . '</p>';
		}
		$out .= '<a class="atk-button fz-card-cta" href="' . esc_url( fz_actress_url( $id ) ) . '">おすすめ作品を見る</a></div></article>';
	}
	return $out;
}

/**
 * 1枚あたりの排出率(実際のデータから計算。表示用の%を返す)
 *   作品: 大当たり=定価から50%以上安い / 当たり=20%以上安い / ふつう=それ以外
 *   女優: 大当たり=ベスト5の女優 / ふつう=それ以外
 */
function fz_gacha_rates() {
	$rates = array();
	if ( function_exists( 'fz_pt_snapshot' ) ) {
		$rows = fz_pt_snapshot()['rows'];
		if ( $rows ) {
			$ssr = 0;
			$sr  = 0;
			foreach ( $rows as $r ) {
				$off = fz_pt_off_rate( $r['price'], $r['list_price'] );
				if ( $off >= 50 ) {
					++$ssr;
				} elseif ( $off >= 20 ) {
					++$sr;
				}
			}
			$n              = count( $rows );
			$rates['items'] = array(
				'ssr' => round( $ssr / $n * 100, 1 ),
				'sr'  => round( $sr / $n * 100, 1 ),
				'n'   => round( ( $n - $ssr - $sr ) / $n * 100, 1 ),
			);
		}
	}
	$reg = array_filter( fz_registry()['actress'], fn( $a ) => '' !== $a['name'] );
	if ( $reg ) {
		$best             = array_map( fn( $r ) => (string) ( $r['actress_id'] ?? '' ), fz_featured_rows() );
		$hit              = count( array_intersect( array_map( 'strval', array_keys( $reg ) ), $best ) );
		$rates['actress'] = array(
			'ssr' => round( $hit / count( $reg ) * 100, 1 ),
			'n'   => round( ( count( $reg ) - $hit ) / count( $reg ) * 100, 1 ),
		);
	}
	return $rates;
}

/** ガチャの操作ボタン(回す・回数・音) */
function fz_gacha_bar_html( $type, $title ) {
	return '<div class="fz-gacha-bar"><h3 class="fz-gacha-title">' . esc_html( $title ) . '</h3>'
		. '<button type="button" class="fz-gacha-btn" data-type="' . esc_attr( $type ) . '"><span class="fz-gacha-btn-ico" aria-hidden="true"></span><span>ガチャを回す</span></button></div>';
}

function fz_gacha_html() {
	$items   = fz_gacha_items_html();
	$actress = fz_gacha_actress_html();
	if ( ! $items && ! $actress ) {
		return '';
	}
	wp_enqueue_script( 'fanza-gacha', plugins_url( 'assets/gacha.js', FZ_PLUGIN_FILE ), array(), FZ_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );

	$api   = esc_url( rest_url( 'fanza/v1/gacha' ) );
	$rates = fz_gacha_rates();
	$out   = '<section class="fz-section fz-gacha" data-api="' . $api . '" data-share="' . esc_url( home_url( '/' ) ) . '">';
	$out  .= fz_section_head_html( '今日のガチャ', '押すたびに作品と女優が入れ替わります。迷ったときの運だめしに' );
	$out  .= '<div class="fz-gacha-tools"><span class="fz-gacha-stats" hidden></span>'
		. '<button type="button" class="fz-gacha-sound" aria-pressed="false" aria-label="効果音">🔇</button></div>';
	if ( $items ) {
		$out .= '<div class="fz-gacha-block">' . fz_gacha_bar_html( 'items', '作品ガチャ' )
			. '<div class="fz-items fz-gacha-result" data-type="items">' . $items . '</div></div>';
	}
	if ( $actress ) {
		$out .= '<div class="fz-gacha-block">' . fz_gacha_bar_html( 'actress', '女優ガチャ' )
			. '<div class="fz-featured-list fz-gacha-result" data-type="actress">' . $actress . '</div></div>';
	}
	$out .= '<details class="fz-gacha-rates"><summary>排出率</summary><table>';
	if ( isset( $rates['items'] ) ) {
		$r    = $rates['items'];
		$out .= '<tr><th>作品ガチャ</th><td><span class="fz-rate is-ssr">大当たり</span> ' . esc_html( $r['ssr'] ) . '%</td><td><span class="fz-rate is-sr">当たり</span> ' . esc_html( $r['sr'] ) . '%</td><td><span class="fz-rate is-n">ふつう</span> ' . esc_html( $r['n'] ) . '%</td></tr>';
	}
	if ( isset( $rates['actress'] ) ) {
		$r    = $rates['actress'];
		$out .= '<tr><th>女優ガチャ</th><td><span class="fz-rate is-ssr">大当たり</span> ' . esc_html( $r['ssr'] ) . '%</td><td></td><td><span class="fz-rate is-n">ふつう</span> ' . esc_html( $r['n'] ) . '%</td></tr>';
	}
	$out .= '</table><p>1枚あたりの確率です。今日の価格の記録から計算しています(毎朝変わります)。</p></details>';
	$out .= '<p class="fz-note">※作品ガチャの「大当たり」は定価から50%以上安い作品、「当たり」は20%以上安い作品です(毎朝記録した価格)。女優ガチャの「大当たり」はベスト5の女優です。</p>';
	return $out . '</section>';
}
add_shortcode( 'fanza_gacha', 'fz_gacha_html' );

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'fanza/v1',
			'/gacha',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'type' => array(
						'required' => true,
						'enum'     => array( 'items', 'actress' ),
					),
				),
				'callback'            => function ( $req ) {
					$html = 'actress' === $req['type'] ? fz_gacha_actress_html() : fz_gacha_items_html();
					// ページの出力バッファを通らないため、ここでリンク用IDとhttpsにそろえる
					$res = new WP_REST_Response( array( 'html' => fz_rewrite_affiliate_ids( $html ) ) );
					$res->header( 'Cache-Control', 'no-store' );
					return $res;
				},
			)
		);
	}
);
