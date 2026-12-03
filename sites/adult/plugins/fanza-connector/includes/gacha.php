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
		$out  .= '<article class="fz-card fz-gacha-card">';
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

function fz_gacha_html() {
	$items   = fz_gacha_items_html();
	$actress = fz_gacha_actress_html();
	if ( ! $items && ! $actress ) {
		return '';
	}
	$api = esc_url( rest_url( 'fanza/v1/gacha' ) );
	$out = '<section class="fz-section fz-gacha" data-api="' . $api . '">';
	$out .= fz_section_head_html( '今日のガチャ', '押すたびに作品と女優が入れ替わります。迷ったときの運だめしに' );
	if ( $items ) {
		$out .= '<div class="fz-gacha-block"><div class="fz-gacha-bar"><h3 class="fz-gacha-title">作品ガチャ</h3><button type="button" class="fz-gacha-btn" data-type="items">もう一回引く</button></div>'
			. '<div class="fz-items fz-gacha-result" data-type="items">' . $items . '</div></div>';
	}
	if ( $actress ) {
		$out .= '<div class="fz-gacha-block"><div class="fz-gacha-bar"><h3 class="fz-gacha-title">女優ガチャ</h3><button type="button" class="fz-gacha-btn" data-type="actress">もう一回引く</button></div>'
			. '<div class="fz-featured-list fz-gacha-result" data-type="actress">' . $actress . '</div></div>';
	}
	$out .= '<p class="fz-note">※「大当たり」は定価から50%以上安い作品、「当たり」は20%以上安い作品です(毎朝記録した価格)。</p>';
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

add_action(
	'wp_footer',
	function () {
		?>
<script>
document.querySelectorAll('.fz-gacha').forEach(function (box) {
	box.querySelectorAll('.fz-gacha-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var type = btn.dataset.type, area = box.querySelector('.fz-gacha-result[data-type="' + type + '"]');
			btn.disabled = true; area.classList.add('is-rolling');
			fetch(box.dataset.api + (box.dataset.api.indexOf('?') < 0 ? '?' : '&') + 'type=' + type + '&_=' + Date.now(), { credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (d) { setTimeout(function () { if (d.html) { area.innerHTML = d.html; } area.classList.remove('is-rolling'); area.classList.add('is-new'); setTimeout(function () { area.classList.remove('is-new'); }, 600); btn.disabled = false; btn.textContent = 'もう一回引く'; }, 450); })
				.catch(function () { area.classList.remove('is-rolling'); btn.disabled = false; });
		});
	});
});
</script>
		<?php
	},
	20
);
