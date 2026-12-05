<?php
/**
 * ボートレース公式サイト(www.boatrace.jp)の「直前情報」「3連単オッズ」ページのHTML解析
 *
 * 対象ページ(いずれもGETパラメータ rno=レース番号 jcd=場コード2桁 hd=日付YYYYMMDD):
 * - 直前情報: https://www.boatrace.jp/owpc/pc/race/beforeinfo
 * - 3連単オッズ: https://www.boatrace.jp/owpc/pc/race/odds3t
 *
 * ここではHTMLの取得(wp_remote_get等)は行わない。呼び出し側がHTML文字列を渡す。
 * 配線(どこから呼ぶか・取得・保存)はこのファイルの範囲外。
 *
 * 実装は2026-12-05に実際に取得した以下の状態のページを確認して作成:
 * - 直前情報: 展示タイム公開済み(進入隊形の変更なし/あり の両方)、未公開(6艇とも空欄)
 * - 3連単オッズ: 発売中(「オッズ更新時間」表示、随時更新)、発売終了後(「締切時オッズ」表示)、
 *   該当レースが存在しない(オッズのセルが1つもない)
 * 詳細は tests/fixtures/kyotei/ のHTMLと scripts/kyotei-beforeinfo-test.php を参照。
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML文字列をDOMDocumentに読み込む(文字コードはページのmeta charset(UTF-8)に従う)
 */
function kt_bi_load_dom( string $html ): ?DOMDocument {
	if ( '' === trim( $html ) ) {
		return null;
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	// 先頭にXML宣言を足すと、DOMDocumentがmetaのcharsetに関わらずUTF-8として読む(文字化け対策の定石)
	$ok = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
	libxml_use_internal_errors( $prev );
	return $ok ? $doc : null;
}

/** ノードの文字列(前後の空白・全角スペース・&nbsp;を詰めたもの) */
function kt_bi_text( ?DOMNode $node ): string {
	if ( ! $node ) {
		return '';
	}
	$t = str_replace( "\u{00A0}", ' ', $node->textContent );
	$t = preg_replace( '/[\s　]+/u', ' ', $t );
	return trim( (string) $t );
}

/** 文字列内の最初の数値(整数・小数・負数)を取り出す。見つからなければnull */
function kt_bi_num( string $s ): ?float {
	if ( preg_match( '/-?\d+(?:\.\d+)?/', $s, $m ) ) {
		return (float) $m[0];
	}
	return null;
}

/**
 * 直前情報ページ(beforeinfo)のHTMLを解析する
 *
 * @param string $html ページのHTML全体
 * @return array{
 *   boats: array<int, array{exhibit: ?float, tilt: ?float, course: ?int, st: ?string}>,
 *   weather: string, wind: array{dir: string, m: ?int}, wave: ?int, temp: ?float, water_temp: ?float
 * }|null 展示タイムが6艇とも未公開、またはページの構造が想定と異なる場合はnull
 */
function kt_parse_beforeinfo_page( string $html ): ?array {
	$doc = kt_bi_load_dom( $html );
	if ( ! $doc ) {
		return null;
	}
	$xpath = new DOMXPath( $doc );

	// 出走表+展示タイムの表(class="is-w748"): 艇ごとにtbodyが1つ、1行目に 枠/写真/名前/体重/展示タイム/チルト/... の順でtd
	$boats = array();
	foreach ( $xpath->query( "//table[contains(@class,'is-w748')]/tbody" ) as $tbody ) {
		$trs = $tbody->getElementsByTagName( 'tr' );
		if ( 0 === $trs->length ) {
			continue;
		}
		$tds = $trs->item( 0 )->getElementsByTagName( 'td' );
		if ( $tds->length < 6 ) {
			continue;
		}
		$no = (int) kt_bi_text( $tds->item( 0 ) );
		if ( $no < 1 || $no > 6 ) {
			continue;
		}
		$exhibit_txt = kt_bi_text( $tds->item( 4 ) ); // 展示タイム
		$tilt_txt    = kt_bi_text( $tds->item( 5 ) ); // チルト
		$boats[ $no ] = array(
			'exhibit' => is_numeric( $exhibit_txt ) ? (float) $exhibit_txt : null,
			'tilt'    => is_numeric( $tilt_txt ) ? (float) $tilt_txt : null,
			'course'  => null,
			'st'      => null,
		);
	}
	if ( 6 !== count( $boats ) ) {
		return null; // 想定した表が見つからない(ページ構造が違う)
	}
	$has_exhibit = false;
	foreach ( $boats as $b ) {
		if ( null !== $b['exhibit'] ) {
			$has_exhibit = true;
			break;
		}
	}
	if ( ! $has_exhibit ) {
		return null; // 展示タイムがまだ公開されていない(6艇とも空)
	}

	// スタート展示の表(class="is-w238"): 上から並ぶ順がそのままコース1〜6(進入隊形の変更があってもこの順)
	$course = 0;
	foreach ( $xpath->query( "//table[contains(@class,'is-w238')]//div[contains(concat(' ',normalize-space(@class),' '),' table1_boatImage1 ')]" ) as $block ) {
		++$course;
		$num_node  = $xpath->query( ".//span[contains(@class,'table1_boatImage1Number')]", $block )->item( 0 );
		$time_node = $xpath->query( ".//span[contains(@class,'table1_boatImage1Time')]", $block )->item( 0 );
		if ( ! $num_node ) {
			continue;
		}
		$no = (int) kt_bi_text( $num_node );
		if ( ! isset( $boats[ $no ] ) ) {
			continue;
		}
		$boats[ $no ]['course'] = $course;
		$st                     = $time_node ? kt_bi_text( $time_node ) : '';
		$boats[ $no ]['st']     = '' !== $st ? $st : null;
	}
	ksort( $boats );

	// 水面気象情報(class="weather1_bodyUnit"): ラベル文字(気温/風速/水温/波高)で項目を判定。
	// 天候(晴/曇り/雨 等)はラベル文字そのものが値になっている(「天候」という見出しがない)。
	$weather     = '';
	$wind_m      = null;
	$wave        = null;
	$temp        = null;
	$water_temp  = null;
	foreach ( $xpath->query( "//div[contains(concat(' ',normalize-space(@class),' '),' weather1_bodyUnit ')]" ) as $unit ) {
		$title_node = $xpath->query( ".//span[contains(@class,'weather1_bodyUnitLabelTitle')]", $unit )->item( 0 );
		$title      = $title_node ? kt_bi_text( $title_node ) : '';
		if ( '' === $title ) {
			continue;
		}
		$data_node = $xpath->query( ".//span[contains(@class,'weather1_bodyUnitLabelData')]", $unit )->item( 0 );
		$data      = $data_node ? kt_bi_text( $data_node ) : '';
		switch ( $title ) {
			case '気温':
				$temp = kt_bi_num( $data );
				break;
			case '水温':
				$water_temp = kt_bi_num( $data );
				break;
			case '風速':
				$v     = kt_bi_num( $data );
				$wind_m = null !== $v ? (int) $v : null;
				break;
			case '波高':
				$v    = kt_bi_num( $data );
				$wave = null !== $v ? (int) $v : null;
				break;
			default:
				// 「晴」「曇り」「雨」など天候そのもの
				$weather = $title;
				break;
		}
	}

	return array(
		'boats'      => $boats,
		'weather'    => $weather,
		// 風向きはページ上はアイコン(CSSクラス名の番号)でしか表示されず、文字のラベルが無い。
		// 番号→方位の対応表は未検証のため推測で変換しない(呼び出し側で文字の方位が必要な場合は別途確認すること)。
		'wind'       => array(
			'dir' => '',
			'm'   => $wind_m,
		),
		'wave'       => $wave,
		'temp'       => $temp,
		'water_temp' => $water_temp,
	);
}

/**
 * 3連単オッズページ(odds3t)のHTMLを解析する
 *
 * @param string $html ページのHTML全体
 * @return array{odds: array<string, float>, updated: ?string}|null オッズが1つも取れない場合はnull
 */
function kt_parse_odds3t_page( string $html ): ?array {
	$doc = kt_bi_load_dom( $html );
	if ( ! $doc ) {
		return null;
	}
	$xpath = new DOMXPath( $doc );

	// oddsPointクラスのセルを持つtbodyが、3連単オッズの表(1着ごとに3列×6ブロックが並ぶ)
	$tbody = $xpath->query( "//td[contains(concat(' ',normalize-space(@class),' '),' oddsPoint ')]/ancestor::tbody[1]" )->item( 0 );
	if ( ! $tbody ) {
		return null;
	}
	$table = $tbody->parentNode;

	// thead: th.is-boatColorN(colspanなし)が左から1着の艇番の順で並ぶ(通常は1〜6だが、決め打ちせず読み取る)
	$col_boat = array();
	foreach ( $xpath->query( ".//thead//th[contains(@class,'is-boatColor') and not(@colspan)]", $table ) as $th ) {
		$col_boat[] = (int) kt_bi_text( $th );
	}
	if ( 6 !== count( $col_boat ) ) {
		$col_boat = array( 1, 2, 3, 4, 5, 6 ); // 想定外の見出しなら艇番どおりの順とみなす
	}

	$odds   = array();
	$second = array(); // 列(1着)ごとに今の2着の値(rowspanで4行引き継ぐ)
	foreach ( $tbody->getElementsByTagName( 'tr' ) as $tr ) {
		$tds = $tr->getElementsByTagName( 'td' );
		$i   = 0;
		$n   = $tds->length;
		for ( $col = 0; $col < 6 && $i < $n; $col++ ) {
			$td = $tds->item( $i );
			if ( $td && $td->hasAttribute( 'rowspan' ) ) {
				$second[ $col ] = kt_bi_text( $td );
				++$i;
				$td = $tds->item( $i );
			}
			$third = $td ? kt_bi_text( $td ) : '';
			++$i;
			$odds_td   = $tds->item( $i );
			++$i;
			$odds_txt  = $odds_td ? kt_bi_text( $odds_td ) : '';
			$first     = $col_boat[ $col ] ?? ( $col + 1 );
			$second_v  = $second[ $col ] ?? '';
			if ( is_numeric( $odds_txt ) && ctype_digit( $second_v ) && ctype_digit( $third ) ) {
				$combo         = $first . '-' . $second_v . '-' . $third;
				$odds[ $combo ] = (float) $odds_txt;
			}
		}
	}
	if ( ! $odds ) {
		return null;
	}

	// 更新時刻: 発売中は「オッズ更新時間 H:MM」(随時更新)。発売終了後は「締切時オッズ」のみで時刻は出ない。
	$updated     = null;
	$refresh_txt = $xpath->query( "//p[contains(@class,'tab4_refreshText')]" )->item( 0 );
	if ( $refresh_txt && preg_match( '/(\d{1,2}:\d{2})/', kt_bi_text( $refresh_txt ), $m ) ) {
		$updated = $m[1];
	}

	return array(
		'odds'    => $odds,
		'updated' => $updated,
	);
}
