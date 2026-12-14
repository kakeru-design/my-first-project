<?php
/**
 * 相場を記録するブランド・モデルの一覧。
 *
 *   kw   … 楽天市場で検索するキーワード(空白区切りですべてを含む商品)
 *   must … 商品名に必ず含む語。外側の配列は「すべて」、内側は「どれか」(空白・記号を除き、英字は小文字で比べる)
 *   ng   … 商品名にあれば除外する語(共通の除外語に追加)
 *   min / max … 価格の範囲(円)。付属品や別モデルを外すための目安で、データを見ながら調整する
 *
 * slug は URL になるので、一度公開したら変えない。
 */

defined( 'ABSPATH' ) || exit;

return array(
	'hermes'   => array(
		'name'   => 'エルメス',
		'en'     => 'HERMES',
		'models' => array(
			'birkin-25'       => array( 'name' => 'バーキン25', 'kw' => 'エルメス バーキン25', 'must' => array( array( 'バーキン25' ) ), 'min' => 1000000, 'max' => 12000000 ),
			'birkin-30'       => array( 'name' => 'バーキン30', 'kw' => 'エルメス バーキン30', 'must' => array( array( 'バーキン30' ) ), 'min' => 800000, 'max' => 10000000 ),
			'birkin-35'       => array( 'name' => 'バーキン35', 'kw' => 'エルメス バーキン35', 'must' => array( array( 'バーキン35' ) ), 'min' => 600000, 'max' => 8000000 ),
			'kelly-25'        => array( 'name' => 'ケリー25', 'kw' => 'エルメス ケリー25', 'must' => array( array( 'ケリー25' ) ), 'min' => 800000, 'max' => 10000000, 'ng' => array( 'ケリーウォレット', 'ケリーポシェット', 'ケリーダンス' ) ),
			'kelly-28'        => array( 'name' => 'ケリー28', 'kw' => 'エルメス ケリー28', 'must' => array( array( 'ケリー28' ) ), 'min' => 700000, 'max' => 9000000, 'ng' => array( 'ケリーウォレット', 'ケリーポシェット', 'ケリーダンス' ) ),
			'picotin-lock-pm' => array( 'name' => 'ピコタンロックPM', 'kw' => 'エルメス ピコタン PM', 'must' => array( array( 'ピコタン' ), array( 'pm' ) ), 'min' => 200000, 'max' => 1500000 ),
			'garden-party-36' => array( 'name' => 'ガーデンパーティ36', 'kw' => 'エルメス ガーデンパーティ 36', 'must' => array( array( 'ガーデンパーティ', 'ガーデンパーティー' ), array( '36' ) ), 'min' => 150000, 'max' => 1200000 ),
		),
	),
	'chanel'   => array(
		'name'   => 'シャネル',
		'en'     => 'CHANEL',
		'models' => array(
			'matelasse-25'   => array( 'name' => 'マトラッセ25 チェーンショルダー', 'kw' => 'シャネル マトラッセ25 チェーンショルダー', 'must' => array( array( 'マトラッセ25' ), array( 'チェーン' ) ), 'min' => 300000, 'max' => 3000000 ),
			'mini-matelasse' => array( 'name' => 'ミニマトラッセ', 'kw' => 'シャネル ミニマトラッセ', 'must' => array( array( 'ミニマトラッセ' ) ), 'min' => 200000, 'max' => 1500000 ),
			'boy-chanel'     => array( 'name' => 'ボーイシャネル', 'kw' => 'シャネル ボーイシャネル', 'must' => array( array( 'ボーイシャネル' ) ), 'min' => 200000, 'max' => 1500000 ),
			'chanel-19'      => array( 'name' => 'シャネル19', 'kw' => 'シャネル 19 バッグ', 'must' => array( array( 'シャネル19', 'chanel19' ) ), 'min' => 250000, 'max' => 1500000 ),
			'deauville'      => array( 'name' => 'ドーヴィル トート', 'kw' => 'シャネル ドーヴィル', 'must' => array( array( 'ドーヴィル', 'ドービル' ) ), 'min' => 100000, 'max' => 900000 ),
		),
	),
	'vuitton'  => array(
		'name'   => 'ルイ・ヴィトン',
		'en'     => 'LOUIS VUITTON',
		'models' => array(
			'neverfull-mm'     => array( 'name' => 'ネヴァーフルMM', 'kw' => 'ルイヴィトン ネヴァーフル MM', 'must' => array( array( 'ネヴァーフル', 'ネバーフル' ), array( 'mm' ) ), 'min' => 80000, 'max' => 450000 ),
			'speedy-25'        => array( 'name' => 'スピーディ25', 'kw' => 'ルイヴィトン スピーディ 25', 'must' => array( array( 'スピーディ25', 'スピーディー25', 'スピーディバンドリエール25', 'スピーディーバンドリエール25' ) ), 'min' => 40000, 'max' => 400000 ),
			'speedy-30'        => array( 'name' => 'スピーディ30', 'kw' => 'ルイヴィトン スピーディ 30', 'must' => array( array( 'スピーディ30', 'スピーディー30' ) ), 'min' => 30000, 'max' => 300000 ),
			'alma-bb'          => array( 'name' => 'アルマBB', 'kw' => 'ルイヴィトン アルマBB', 'must' => array( array( 'アルマbb' ) ), 'min' => 80000, 'max' => 450000 ),
			'pochette-metis'   => array( 'name' => 'ポシェット・メティスMM', 'kw' => 'ルイヴィトン ポシェットメティス', 'must' => array( array( 'ポシェットメティス' ) ), 'min' => 150000, 'max' => 700000, 'ng' => array( 'イースト', 'east' ) ),
			'onthego-mm'       => array( 'name' => 'オンザゴーMM', 'kw' => 'ルイヴィトン オンザゴー MM', 'must' => array( array( 'オンザゴー' ), array( 'mm' ) ), 'min' => 200000, 'max' => 800000 ),
			'multi-pochette'   => array( 'name' => 'ミュルティ・ポシェット・アクセソワール', 'kw' => 'ルイヴィトン ミュルティポシェット', 'must' => array( array( 'ミュルティポシェット', 'ミュルティ・ポシェット' ) ), 'min' => 120000, 'max' => 600000 ),
		),
	),
	'gucci'    => array(
		'name'   => 'グッチ',
		'en'     => 'GUCCI',
		'models' => array(
			'jackie-1961'   => array( 'name' => 'ジャッキー1961', 'kw' => 'グッチ ジャッキー1961', 'must' => array( array( 'ジャッキー1961', 'jackie1961' ) ), 'min' => 80000, 'max' => 600000 ),
			'horsebit-1955' => array( 'name' => 'ホースビット1955', 'kw' => 'グッチ ホースビット1955', 'must' => array( array( 'ホースビット1955', 'horsebit1955' ) ), 'min' => 60000, 'max' => 500000 ),
			'dionysus'      => array( 'name' => 'ディオニュソス', 'kw' => 'グッチ ディオニュソス', 'must' => array( array( 'ディオニュソス' ) ), 'min' => 60000, 'max' => 500000 ),
		),
	),
	'prada'    => array(
		'name'   => 'プラダ',
		'en'     => 'PRADA',
		'models' => array(
			'galleria'        => array( 'name' => 'ガレリア', 'kw' => 'プラダ ガレリア', 'must' => array( array( 'ガレリア' ) ), 'min' => 60000, 'max' => 600000 ),
			're-edition-2005' => array( 'name' => 'Re-Edition 2005', 'kw' => 'プラダ 2005', 'must' => array( array( 'reedition2005', 'リエディション2005' ) ), 'min' => 60000, 'max' => 350000 ),
		),
	),
	'celine'   => array(
		'name'   => 'セリーヌ',
		'en'     => 'CELINE',
		'models' => array(
			'luggage-nano'       => array( 'name' => 'ラゲージ ナノショッパー', 'kw' => 'セリーヌ ラゲージ ナノ', 'must' => array( array( 'ラゲージ' ), array( 'ナノ' ) ), 'min' => 100000, 'max' => 500000 ),
			'triomphe-shoulder'  => array( 'name' => 'トリオンフ ショルダーバッグ', 'kw' => 'セリーヌ トリオンフ ショルダーバッグ', 'must' => array( array( 'トリオンフ' ), array( 'ショルダー' ) ), 'min' => 100000, 'max' => 700000 ),
		),
	),
	'dior'     => array(
		'name'   => 'ディオール',
		'en'     => 'Dior',
		'models' => array(
			'lady-dior' => array( 'name' => 'レディディオール', 'kw' => 'ディオール レディディオール', 'must' => array( array( 'レディディオール' ) ), 'min' => 150000, 'max' => 1200000, 'ng' => array( 'ポーチ' ) ),
			'saddle'    => array( 'name' => 'サドルバッグ', 'kw' => 'ディオール サドル バッグ', 'must' => array( array( 'サドル' ) ), 'min' => 100000, 'max' => 800000, 'ng' => array( 'ポーチ' ) ),
			'book-tote' => array( 'name' => 'ブックトート', 'kw' => 'ディオール ブックトート', 'must' => array( array( 'ブックトート' ) ), 'min' => 150000, 'max' => 800000 ),
		),
	),
	'loewe'    => array(
		'name'   => 'ロエベ',
		'en'     => 'LOEWE',
		'models' => array(
			'puzzle'  => array( 'name' => 'パズルバッグ', 'kw' => 'ロエベ パズル バッグ', 'must' => array( array( 'パズル' ) ), 'min' => 100000, 'max' => 700000, 'ng' => array( 'フォールド', 'パズルエッジ' ) ),
			'hammock' => array( 'name' => 'ハンモックバッグ', 'kw' => 'ロエベ ハンモック', 'must' => array( array( 'ハンモック' ) ), 'min' => 100000, 'max' => 700000 ),
		),
	),
	'bottega'  => array(
		'name'   => 'ボッテガ・ヴェネタ',
		'en'     => 'BOTTEGA VENETA',
		'models' => array(
			'cassette' => array( 'name' => 'カセット', 'kw' => 'ボッテガヴェネタ カセット', 'must' => array( array( 'カセット' ) ), 'min' => 100000, 'max' => 700000 ),
			'jodie'    => array( 'name' => 'ジョディ', 'kw' => 'ボッテガヴェネタ ジョディ', 'must' => array( array( 'ジョディ' ) ), 'min' => 100000, 'max' => 700000 ),
		),
	),
	'fendi'    => array(
		'name'   => 'フェンディ',
		'en'     => 'FENDI',
		'models' => array(
			'peekaboo' => array( 'name' => 'ピーカブー', 'kw' => 'フェンディ ピーカブー', 'must' => array( array( 'ピーカブー' ) ), 'min' => 150000, 'max' => 1200000, 'ng' => array( 'チャーム' ) ),
			'baguette' => array( 'name' => 'バゲット', 'kw' => 'フェンディ バゲット', 'must' => array( array( 'バゲット' ) ), 'min' => 60000, 'max' => 600000, 'ng' => array( 'チャーム' ) ),
		),
	),
);
