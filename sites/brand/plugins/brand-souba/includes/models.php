<?php
/**
 * ブランドとモデルの一覧(models-data.php)を扱う
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string, array{name: string, en: string, models: array}> */
function bs_brands() {
	static $data = null;
	if ( null === $data ) {
		$data = (array) include dirname( __DIR__ ) . '/models-data.php';
		$data = (array) apply_filters( 'bs_brands', $data );
	}
	return $data;
}

/**
 * すべてのモデル。キーは「ブランド/モデル」
 *
 * @return array<string, array>
 */
function bs_models() {
	static $out = null;
	if ( null === $out ) {
		$out = array();
		foreach ( bs_brands() as $bslug => $b ) {
			foreach ( (array) $b['models'] as $mslug => $m ) {
				$out[ $bslug . '/' . $mslug ] = $m + array(
					'key'        => $bslug . '/' . $mslug,
					'brand'      => $bslug,
					'slug'       => $mslug,
					'brand_name' => $b['name'],
					'brand_en'   => $b['en'],
					'ng'         => array(),
				);
			}
		}
	}
	return $out;
}

function bs_model( $key ) {
	return bs_models()[ $key ] ?? null;
}

/** 「エルメス バーキン30」 */
function bs_model_label( array $m ) {
	return $m['brand_name'] . ' ' . $m['name'];
}

function bs_model_url( array $m ) {
	return home_url( '/souba/' . $m['brand'] . '/' . $m['slug'] . '/' );
}

function bs_brand_url( $bslug ) {
	return home_url( '/souba/' . $bslug . '/' );
}

/** 比較用に整える: 全角英数→半角、半角カナ→全角、小文字、空白と記号を除く */
function bs_norm( $s ) {
	$s = mb_convert_kana( (string) $s, 'asKV', 'UTF-8' );
	$s = mb_strtolower( $s, 'UTF-8' );
	return preg_replace( '/[\s・\.\-_\/()()\[\]【】「」『』〔〕<>《》〈〉,、。:：!！?？"\'’”~〜＝=+*#&]+/u', '', $s );
}

/** すべてのモデルで除外する語(付属品だけ・類似品など) */
function bs_common_ng() {
	return (array) apply_filters(
		'bs_common_ng',
		array( 'レプリカ', 'ノベルティ', '財布', 'ウォレット', 'カードケース', 'コインケース', 'キーケース', 'ポーチのみ', '箱のみ', '保存袋のみ', '付属品のみ', 'ストラップのみ', 'ショルダーストラップのみ', 'チャームのみ', 'インナーバッグ', 'バッグインバッグ', 'オーガナイザー', 'カバーのみ', 'レインカバー', 'ツイリー', 'スカーフ', 'キーホルダー', 'キーリング', 'ステッカー', 'インスパイア', '風バッグ', '修理', 'レンタル', 'カタログ', '空箱', 'ショッパー袋', 'ショップ袋' )
	);
}
