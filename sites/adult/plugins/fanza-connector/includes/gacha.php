<?php
/**
 * ガチャ(ランダム表示)
 *   作品ガチャ: 毎朝の価格の記録(人気上位+新作 約600本)からランダムに4本
 *   女優ガチャ: 女優の登録簿(人気作品に出た女優)からランダムに3人
 * 「もう一回」ボタンで REST(/wp-json/fanza/v1/gacha?type=items|actress)から引き直す。
 *
 * 作品ガチャは10連(当たり以上1枚確定)も引ける(REST に n=10)。
 * 図鑑は gacha.js がこのブラウザに保存する(カードの data-gid などを読む)。
 *
 * ショートコード: [fanza_gacha](動画) / [fanza_gacha floor="doujin|comic|pcgame"](その売り場の作品だけ。各売り場のページに表示)
 */

defined( 'ABSPATH' ) || exit;

const FZ_GACHA_ITEMS   = 4;
const FZ_GACHA_ACTRESS = 3;

/** 作品のレア度(ssr=50%以上OFF / sr=20%以上OFF / n) */
function fz_gacha_rare( $r ) {
	$off = fz_pt_off_rate( $r['price'], $r['list_price'] );
	return $off >= 50 ? 'ssr' : ( $off >= 20 ? 'sr' : 'n' );
}

/** 図鑑(gacha.js)が読む情報をカードに付ける */
function fz_gacha_data_attrs( $gid, $rare, $title, $img, $url ) {
	return ' data-gid="' . esc_attr( $gid ) . '" data-rare="' . esc_attr( $rare ) . '" data-title="' . esc_attr( wp_trim_words( $title, 30, '…' ) ) . '" data-img="' . esc_url( $img ) . '" data-url="' . esc_url( $url ) . '"';
}

/** ガチャの対象の売り場('' や扱っていない売り場は動画) */
function fz_gacha_floor( $floor = '' ) {
	return in_array( $floor, fz_floors(), true ) ? $floor : 'videoa';
}

/** ガチャの対象(その売り場の作品だけ。動画が0件なら全売り場) */
function fz_gacha_rows( $floor = '' ) {
	$rows  = fz_pt_snapshot()['rows'];
	$floor = fz_gacha_floor( $floor );
	$sel   = function_exists( 'fz_pt_floor_rows' ) ? fz_pt_floor_rows( $rows, $floor ) : $rows;
	return $sel || 'videoa' !== $floor ? $sel : $rows;
}

/**
 * 作品ガチャのカードHTML
 *
 * @param int  $count     引く本数
 * @param bool   $guarantee true なら当たり以上を1本以上にする(10連)
 * @param string $floor     売り場キー(videoa/doujin/comic/pcgame)
 */
function fz_gacha_items_html( $count = FZ_GACHA_ITEMS, $guarantee = false, $floor = '' ) {
	if ( ! function_exists( 'fz_pt_snapshot' ) ) {
		return '';
	}
	$rows = fz_gacha_rows( $floor );
	if ( ! $rows ) {
		return '';
	}
	$pick = (array) array_rand( $rows, min( $count, count( $rows ) ) );
	shuffle( $pick );
	if ( $guarantee ) {
		$has = false;
		foreach ( $pick as $i ) {
			$has = $has || 'n' !== fz_gacha_rare( $rows[ $i ] );
		}
		if ( ! $has ) {
			$good = array_values( array_diff( array_keys( array_filter( $rows, fn( $r ) => 'n' !== fz_gacha_rare( $r ) ) ), $pick ) );
			if ( $good ) {
				$pick[ array_rand( $pick ) ] = $good[ array_rand( $good ) ];
			}
		}
	}
	$out = '';
	foreach ( $pick as $i ) {
		$r    = $rows[ $i ];
		$off  = fz_pt_off_rate( $r['price'], $r['list_price'] );
		$rare = fz_gacha_rare( $r );
		if ( 'ssr' === $rare ) {
			$badge = '<span class="fz-badge fz-gacha-rare is-ssr">大当たり ' . (int) $off . '%OFF</span>';
		} elseif ( 'sr' === $rare ) {
			$badge = '<span class="fz-badge fz-gacha-rare is-sr">当たり ' . (int) $off . '%OFF</span>';
		} else {
			$badge = '';
		}
		$it    = $r['item'];
		$img   = $it['imageURL']['list'] ?? ( $it['imageURL']['large'] ?? '' );
		$attrs = fz_gacha_data_attrs( 'i:' . $r['content_id'], $rare, (string) ( $it['title'] ?? '' ), $img, fz_item_url( $r['content_id'] ) );
		$out  .= preg_replace( '/^<article /', '<article' . $attrs . ' ', fz_item_card_html( $it, $badge ), 1 );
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
		$out  .= '<article class="fz-card fz-gacha-card"' . fz_gacha_data_attrs( 'a:' . $id, $is_b5 ? 'ssr' : 'n', $name, $photo, fz_actress_url( $id ) ) . '>';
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
function fz_gacha_rates( $floor = '' ) {
	$rates = array();
	if ( function_exists( 'fz_pt_snapshot' ) ) {
		$rows = fz_gacha_rows( $floor );
		if ( $rows ) {
			$ssr = 0;
			$sr  = 0;
			foreach ( $rows as $r ) {
				$rare = fz_gacha_rare( $r );
				$ssr += 'ssr' === $rare ? 1 : 0;
				$sr  += 'sr' === $rare ? 1 : 0;
			}
			$n              = count( $rows );
			$rates['items'] = array(
				'ssr' => round( $ssr / $n * 100, 1 ),
				'sr'  => round( $sr / $n * 100, 1 ),
				'n'   => round( ( $n - $ssr - $sr ) / $n * 100, 1 ),
			);
		}
	}
	$reg = 'videoa' === fz_gacha_floor( $floor ) ? array_filter( fz_registry()['actress'], fn( $a ) => '' !== $a['name'] ) : array();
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
	$out = '<div class="fz-gacha-bar"><h3 class="fz-gacha-title">' . esc_html( $title ) . '</h3><div class="fz-gacha-btns">'
		. '<button type="button" class="fz-gacha-btn" data-type="' . esc_attr( $type ) . '"><span class="fz-gacha-btn-ico" aria-hidden="true"></span><span>ガチャを回す</span></button>';
	if ( 'items' === $type ) {
		$out .= '<button type="button" class="fz-gacha-btn is-ten" data-type="items" data-n="10"><span class="fz-gacha-btn-ico" aria-hidden="true"></span><span class="fz-gacha-btn-txt"><span>10連ガチャ</span><small>当たり以上1枚確定</small></span></button>';
	}
	return $out . '</div></div>';
}

/**
 * ガチャの枠。[fanza_gacha] は動画、[fanza_gacha floor="comic"] などはその売り場の作品だけ(女優ガチャは動画のときだけ)
 */
function fz_gacha_html( $atts = array() ) {
	$a       = shortcode_atts( array( 'floor' => '' ), $atts );
	$floor   = fz_gacha_floor( (string) $a['floor'] );
	$is_vid  = 'videoa' === $floor;
	$label   = $is_vid ? '' : fz_floor_catalog()[ $floor ]['label'];
	$items   = fz_gacha_items_html( FZ_GACHA_ITEMS, false, $floor );
	$actress = $is_vid ? fz_gacha_actress_html() : '';
	if ( ! $items && ! $actress ) {
		return '';
	}
	wp_enqueue_script( 'fanza-gacha', plugins_url( 'assets/gacha.js', FZ_PLUGIN_FILE ), array(), FZ_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );

	$api   = esc_url( $is_vid ? rest_url( 'fanza/v1/gacha' ) : add_query_arg( 'floor', $floor, rest_url( 'fanza/v1/gacha' ) ) );
	$rates = fz_gacha_rates( $floor );
	$total = array(
		'items'   => function_exists( 'fz_pt_snapshot' ) ? count( fz_gacha_rows( $floor ) ) : 0,
		'actress' => count( array_filter( fz_registry()['actress'], fn( $a ) => '' !== $a['name'] ) ),
	);
	$out   = '<section class="fz-section fz-gacha" data-api="' . $api . '" data-share="' . esc_url( $is_vid ? home_url( '/' ) : fz_floor_url( $floor ) ) . '" data-total-items="' . (int) $total['items'] . '" data-total-actress="' . (int) $total['actress'] . '">';
	$out  .= $is_vid
		? fz_section_head_html( '今日のガチャ', '押すたびに作品と女優が入れ替わります。迷ったときの運だめしに' )
		: fz_section_head_html( '今日の' . $label . 'ガチャ', '押すたびに' . $label . 'の作品が入れ替わります。迷ったときの運だめしに' );
	$out  .= '<div class="fz-gacha-tools"><span class="fz-gacha-stats" hidden></span>'
		. '<button type="button" class="fz-gacha-dex-btn">📖 <span>図鑑</span> <b class="fz-gacha-dex-count">0</b></button>'
		. '<button type="button" class="fz-gacha-sound" aria-pressed="false" aria-label="効果音">🔇</button></div>';
	if ( $items ) {
		$out .= '<div class="fz-gacha-block">' . fz_gacha_bar_html( 'items', $is_vid ? '作品ガチャ' : $label . 'ガチャ' )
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
	$out .= '</table><p>1枚あたりの確率です。今日の価格の記録から計算しています(毎朝変わります)。10連ガチャで当たり以上が1枚も出なかったときは、1枚を当たり以上の作品に入れ替えます。</p></details>';
	$out .= '<p class="fz-note">※作品ガチャの「大当たり」は定価から50%以上安い作品、「当たり」は20%以上安い作品です(毎朝記録した価格)。' . ( $is_vid ? '女優ガチャの「大当たり」はベスト5の女優です。' : '' ) . '</p>';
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
					'n'     => array(
						'type'    => 'integer',
						'default' => 1,
						'enum'    => array( 1, 10 ),
					),
					'floor' => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', 'videoa', 'doujin', 'comic', 'pcgame' ),
					),
				),
				'callback'            => function ( $req ) {
					$ten  = 10 === (int) $req['n'];
					$html = 'actress' === $req['type'] ? fz_gacha_actress_html() : fz_gacha_items_html( $ten ? 10 : FZ_GACHA_ITEMS, $ten, (string) $req['floor'] );
					// ページの出力バッファを通らないため、ここでリンク用IDとhttpsにそろえる
					$res = new WP_REST_Response( array( 'html' => fz_rewrite_affiliate_ids( $html ) ) );
					$res->header( 'Cache-Control', 'no-store' );
					return $res;
				},
			)
		);
	}
);
