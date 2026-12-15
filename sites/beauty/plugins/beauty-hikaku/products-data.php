<?php
/**
 * 価格を記録する美容品の一覧(カテゴリ → 商品)。
 *
 *   name / brand … 表示名
 *   size / unit  … 容量(1mL・1gあたりの値段の計算に使う)。※商品のリニューアルで変わるので、公式サイトで確認して直す
 *   kw           … 楽天市場で検索するキーワード
 *   must         … 商品名に必ず含む語。外側の配列は「すべて」、内側は「どれか」(空白・記号を除き、英字は小文字で比べる)
 *   ng           … 商品名にあれば除外する語(共通の除外語に追加)
 *   min / max    … 価格の範囲(円)。セット品・お試しサイズを外すための目安
 *   tags         … 絞り込み用(保湿・美白・敏感肌・エイジング・毛穴・UV)
 *
 * slug は URL になるので、一度公開したら変えない。
 * 効果・効能は書かない(薬機法)。説明は容量・価格・区分(医薬部外品など)の事実だけにする。
 */

defined( 'ABSPATH' ) || exit;

return array(
	'lotion'    => array(
		'name'     => '化粧水',
		'products' => array(
			'hadalabo-gokujyun'   => array( 'brand' => '肌ラボ', 'name' => '極潤ヒアルロン液', 'size' => 170, 'unit' => 'mL', 'kw' => '肌ラボ 極潤 ヒアルロン液 170', 'must' => array( array( '極潤' ), array( '170' ) ), 'ng' => array( 'つめかえ', '詰替', '詰め替え', 'プレミアム', '薬用', '美白', 'エイジング' ), 'min' => 500, 'max' => 3000, 'tags' => array( '保湿' ) ),
			'hatomugi-lotion'     => array( 'brand' => 'ナチュリエ', 'name' => 'スキンコンディショナー(ハトムギ化粧水)', 'size' => 500, 'unit' => 'mL', 'kw' => 'ナチュリエ スキンコンディショナー 500', 'must' => array( array( 'スキンコンディショナー', 'ハトムギ化粧水' ), array( '500' ) ), 'ng' => array( 'ジェル', 'ミスト' ), 'min' => 500, 'max' => 2500, 'tags' => array( '保湿' ) ),
			'curel-lotion-3'      => array( 'brand' => 'キュレル', 'name' => '潤浸保湿 化粧水 III とてもしっとり', 'size' => 150, 'unit' => 'mL', 'kw' => 'キュレル 化粧水 III とてもしっとり', 'must' => array( array( 'キュレル' ), array( 'iii', 'とてもしっとり' ) ), 'ng' => array( 'つめかえ', '詰替', '詰め替え', 'ミニ', 'エイジング', '美白', '皮脂' ), 'min' => 1200, 'max' => 4000, 'tags' => array( '保湿', '敏感肌' ) ),
			'minon-lotion-2'      => array( 'brand' => 'ミノン', 'name' => 'アミノモイスト モイストチャージ ローション II もっとしっとり', 'size' => 150, 'unit' => 'mL', 'kw' => 'ミノン アミノモイスト モイストチャージ ローション もっとしっとり', 'must' => array( array( 'アミノモイスト' ), array( 'もっとしっとり', 'ii' ) ), 'ng' => array( 'つめかえ', '詰替', '詰め替え', 'ミルク', 'クリーム', 'エイジング' ), 'min' => 1200, 'max' => 4000, 'tags' => array( '保湿', '敏感肌' ) ),
			'sekkisei-lotion'     => array( 'brand' => '雪肌精', 'name' => '薬用雪肌精 化粧水', 'size' => 200, 'unit' => 'mL', 'kw' => '薬用 雪肌精 化粧水 200', 'must' => array( array( '雪肌精' ), array( '200' ) ), 'ng' => array( 'エンリッチ', 'ブライト', 'クリアウェルネス', '乳液', 'ミニ' ), 'min' => 2500, 'max' => 9000, 'tags' => array( '美白' ) ),
			'sk2-fte-230'         => array( 'brand' => 'SK-II', 'name' => 'フェイシャル トリートメント エッセンス 230mL', 'size' => 230, 'unit' => 'mL', 'kw' => 'SK-II フェイシャルトリートメントエッセンス 230', 'must' => array( array( 'フェイシャルトリートメントエッセンス', 'facialtreatmentessence' ), array( '230' ) ), 'ng' => array( 'クリア', 'ローション' ), 'min' => 15000, 'max' => 40000, 'tags' => array( '保湿', 'エイジング' ) ),
		),
	),
	'serum'     => array(
		'name'     => '美容液',
		'products' => array(
			'melano-cc-serum'      => array( 'brand' => 'メラノCC', 'name' => '薬用しみ集中対策 美容液', 'size' => 20, 'unit' => 'mL', 'kw' => 'メラノCC 薬用 しみ 集中対策 美容液', 'must' => array( array( 'メラノcc' ), array( '美容液' ) ), 'ng' => array( 'プレミアム', 'ディープ', '化粧水', '乳液', 'ジェル', '酵素' ), 'min' => 600, 'max' => 3000, 'tags' => array( '美白', '毛穴' ) ),
			'transino-essence'     => array( 'brand' => 'トランシーノ', 'name' => '薬用ホワイトニングエッセンスEXII', 'size' => 50, 'unit' => 'g', 'kw' => 'トランシーノ 薬用ホワイトニングエッセンス EX II 50g', 'must' => array( array( 'ホワイトニングエッセンス' ), array( '50' ) ), 'ng' => array( 'ミニ', 'クリア', 'クリーム', 'ローション' ), 'min' => 4000, 'max' => 12000, 'tags' => array( '美白' ) ),
			'lancome-genifique-50' => array( 'brand' => 'ランコム', 'name' => 'ジェニフィック アドバンスト N 50mL', 'size' => 50, 'unit' => 'mL', 'kw' => 'ランコム ジェニフィック アドバンスト N 50ml', 'must' => array( array( 'ジェニフィック' ), array( '50' ) ), 'ng' => array( 'アイ', 'ナイト', 'ウルトラ' ), 'min' => 8000, 'max' => 25000, 'tags' => array( 'エイジング' ) ),
			'estee-anr-50'         => array( 'brand' => 'エスティ ローダー', 'name' => 'アドバンス ナイト リペア SMR コンプレックス 50mL', 'size' => 50, 'unit' => 'mL', 'kw' => 'エスティローダー アドバンスナイトリペア 50ml', 'must' => array( array( 'ナイトリペア' ), array( '50' ) ), 'ng' => array( 'アイ', 'マスク', 'ローション' ), 'min' => 8000, 'max' => 25000, 'tags' => array( 'エイジング' ) ),
			'obagi-c25'            => array( 'brand' => 'オバジ', 'name' => 'C25セラム NEO', 'size' => 12, 'unit' => 'mL', 'kw' => 'オバジ C25セラム NEO 12ml', 'must' => array( array( 'c25' ) ), 'ng' => array( 'c10', 'c20', 'c5' ), 'min' => 5000, 'max' => 16000, 'tags' => array( '毛穴', 'エイジング' ) ),
			'innisfree-greentea'   => array( 'brand' => 'イニスフリー', 'name' => 'グリーンティーシード セラム N 80mL', 'size' => 80, 'unit' => 'mL', 'kw' => 'イニスフリー グリーンティーシード セラム 80ml', 'must' => array( array( 'グリーンティーシード', 'greenteaseed' ), array( 'セラム', 'serum' ), array( '80' ) ), 'ng' => array( 'クリーム', 'スキン', 'ローション', 'アイ' ), 'min' => 1500, 'max' => 6000, 'tags' => array( '保湿' ) ),
			'shiseido-ultimune-50' => array( 'brand' => 'SHISEIDO', 'name' => 'アルティミューン パワライジング コンセントレート III 50mL', 'size' => 50, 'unit' => 'mL', 'kw' => 'SHISEIDO アルティミューン パワライジング コンセントレート 50ml', 'must' => array( array( 'アルティミューン', 'ultimune' ), array( '50' ) ), 'ng' => array( 'アイ', 'ミニ' ), 'min' => 8000, 'max' => 25000, 'tags' => array( 'エイジング' ) ),
		),
	),
	'cream'     => array(
		'name'     => 'クリーム・乳液',
		'products' => array(
			'cicaplast-b5-40'    => array( 'brand' => 'ラ ロッシュ ポゼ', 'name' => 'シカプラスト リペアクリーム B5+ 40mL', 'size' => 40, 'unit' => 'mL', 'kw' => 'ラロッシュポゼ シカプラスト リペアクリーム B5 40ml', 'must' => array( array( 'シカプラスト', 'cicaplast' ), array( '40' ) ), 'ng' => array( 'ジェル', 'リップ', 'ハンド', 'セラム' ), 'min' => 1500, 'max' => 5000, 'tags' => array( '保湿', '敏感肌' ) ),
			'kiehls-ufc-49'      => array( 'brand' => 'キールズ', 'name' => 'クリーム UFC 49g', 'size' => 49, 'unit' => 'g', 'kw' => 'キールズ クリーム UFC 49g', 'must' => array( array( 'ufc' ), array( '49' ) ), 'ng' => array( 'ジェル', 'アイ', 'spf' ), 'min' => 3000, 'max' => 9000, 'tags' => array( '保湿' ) ),
			'clinique-ddml-125'  => array( 'brand' => 'クリニーク', 'name' => 'ドラマティカリー ディファレント モイスチャライジング ローション+ 125mL', 'size' => 125, 'unit' => 'mL', 'kw' => 'クリニーク ドラマティカリー ディファレント モイスチャライジング ローション 125ml', 'must' => array( array( 'ドラマティカリー', 'dramatically' ), array( '125' ) ), 'ng' => array( 'ジェリー', 'ジェル', 'クリーム', 'ポンプ付' ), 'min' => 3000, 'max' => 9000, 'tags' => array( '保湿' ) ),
			'elixir-tsuyadama'   => array( 'brand' => 'エリクシール', 'name' => 'シュペリエル つや玉ミスト', 'size' => 80, 'unit' => 'mL', 'kw' => 'エリクシール つや玉ミスト 80ml', 'must' => array( array( 'つや玉ミスト' ) ), 'ng' => array( 'つめかえ', '詰替', '詰め替え', 'ルフレ' ), 'min' => 1500, 'max' => 5000, 'tags' => array( '保湿', 'エイジング' ) ),
		),
	),
	'sunscreen' => array(
		'name'     => '日焼け止め',
		'products' => array(
			'anessa-milk-60'      => array( 'brand' => 'アネッサ', 'name' => 'パーフェクトUV スキンケアミルク 60mL', 'size' => 60, 'unit' => 'mL', 'kw' => 'アネッサ パーフェクトUV スキンケアミルク 60ml', 'must' => array( array( 'パーフェクトuv' ), array( 'ミルク' ), array( '60' ) ), 'ng' => array( 'ジェル', 'スプレー', 'ブライトニング', 'マイルド', 'トーンアップ' ), 'min' => 1800, 'max' => 5000, 'tags' => array( 'UV' ) ),
			'biore-aqua-rich'     => array( 'brand' => 'ビオレUV', 'name' => 'アクアリッチ ウォータリーエッセンス 70g', 'size' => 70, 'unit' => 'g', 'kw' => 'ビオレUV アクアリッチ ウォータリーエッセンス 70g', 'must' => array( array( 'アクアリッチ' ), array( 'エッセンス' ), array( '70' ) ), 'ng' => array( 'ジェル', 'スプレー', 'ライトアップ', 'トーンアップ', 'つめかえ', '詰め替え' ), 'min' => 500, 'max' => 2500, 'tags' => array( 'UV' ) ),
			'lrp-uvidea-toneup'   => array( 'brand' => 'ラ ロッシュ ポゼ', 'name' => 'UVイデア XL プロテクショントーンアップ 30mL', 'size' => 30, 'unit' => 'mL', 'kw' => 'ラロッシュポゼ UVイデア XL プロテクショントーンアップ 30ml', 'must' => array( array( 'uvイデア' ), array( 'トーンアップ' ), array( '30' ) ), 'ng' => array( 'ローズ', 'クリア', 'ティント', 'bb' ), 'min' => 2000, 'max' => 6000, 'tags' => array( 'UV', '敏感肌' ) ),
		),
	),
	'cleansing' => array(
		'name'     => 'クレンジング',
		'products' => array(
			'fancl-mild-cleansing' => array( 'brand' => 'ファンケル', 'name' => 'マイルドクレンジングオイル 120mL', 'size' => 120, 'unit' => 'mL', 'kw' => 'ファンケル マイルドクレンジングオイル 120ml', 'must' => array( array( 'マイルドクレンジングオイル' ), array( '120' ) ), 'ng' => array( 'ブラック', 'ブライト', 'エイジング', 'つめかえ', '詰め替え' ), 'min' => 1200, 'max' => 4000, 'tags' => array( '毛穴' ) ),
			'dhc-cleansing-oil'    => array( 'brand' => 'DHC', 'name' => '薬用ディープクレンジングオイル 200mL', 'size' => 200, 'unit' => 'mL', 'kw' => 'DHC 薬用ディープクレンジングオイル 200ml', 'must' => array( array( 'ディープクレンジングオイル' ), array( '200' ) ), 'ng' => array( 'リニューブライト', 'つめかえ', '詰め替え', 'ミニ' ), 'min' => 1500, 'max' => 5000, 'tags' => array( '毛穴' ) ),
			'bioderma-h2o-500'     => array( 'brand' => 'ビオデルマ', 'name' => 'サンシビオ H2O 500mL', 'size' => 500, 'unit' => 'mL', 'kw' => 'ビオデルマ サンシビオ H2O 500ml', 'must' => array( array( 'サンシビオ', 'sensibio' ), array( '500' ) ), 'ng' => array( 'ジェル', 'ディー' ), 'min' => 1500, 'max' => 5000, 'tags' => array( '敏感肌' ) ),
			'attenir-cleanse-oil'  => array( 'brand' => 'アテニア', 'name' => 'スキンクリア クレンズ オイル 175mL', 'size' => 175, 'unit' => 'mL', 'kw' => 'アテニア スキンクリア クレンズ オイル 175ml', 'must' => array( array( 'スキンクリアクレンズ' ), array( '175' ) ), 'ng' => array( 'エコパック', 'つめかえ', '詰め替え', 'ミニ' ), 'min' => 1200, 'max' => 4500, 'tags' => array( '毛穴' ) ),
		),
	),
);
