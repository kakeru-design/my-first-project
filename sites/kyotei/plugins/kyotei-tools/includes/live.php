<?php
/**
 * レースごとの結果(開催中)
 * 公式の配布データ(競走成績)は「その場の全レース終了後」に登録されるため、開催中は
 * ボートレース公式サイトのレース結果ページ(1レースごと)から着順・払戻金を読み取る。
 * 夜に配布データを取り込むと、展示タイムなどを含む正式なデータで上書きされる。
 */

defined( 'ABSPATH' ) || exit;

const KT_RESULT_PAGE = 'https://www.boatrace.jp/owpc/pc/race/raceresult';

/**
 * 1レースの結果(まだ出ていなければ null)
 * @return array|null kt_parse_results() と同じ形
 */
function kt_fetch_race_result( $ymd, $jcd, $rno ) {
	$res = wp_remote_get( add_query_arg( array( 'rno' => (int) $rno, 'jcd' => $jcd, 'hd' => $ymd ), KT_RESULT_PAGE ), array( 'timeout' => 15 ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	return kt_parse_result_page( wp_remote_retrieve_body( $res ), $rno );
}

/** レース結果ページのHTMLを読む */
function kt_parse_result_page( $html, $rno ) {
	// 着順: <td class="is-fs14">１</td><td class="... is-boatColor5">5</td> … <span class="is-fs12">3645</span>
	if ( ! preg_match_all( '#<td class="is-fs14">\s*([^<]{1,4}?)\s*</td>\s*<td class="is-fs14 is-fBold is-boatColor(\d)">\s*\d\s*</td>\s*<td[^>]*>\s*<span class="is-fs12">(\d{4})</span>#u', $html, $m, PREG_SET_ORDER ) ) {
		return null;
	}
	$text = html_entity_decode( preg_replace( '#<[^>]+>#', '|', preg_replace( '#<script.*?</script>|<style.*?</style>#s', '', $html ) ), ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( '/\|\s*(\|\s*)+/u', '|', preg_replace( '/[ \t\r\n　]+/u', ' ', $text ) );

	// スタート情報: 進入コース順に「艇番|.ST」
	$course = array();
	$st     = array();
	if ( preg_match( '/スタート情報\|(.*?)\|勝式/u', $text, $sm ) && preg_match_all( '/\|?\s*([1-6])\s*\|\s*(F?\s*\.\d{2}|L|\.\s*)/u', '|' . $sm[1], $s2, PREG_SET_ORDER ) ) {
		foreach ( $s2 as $i => $x ) {
			$course[ (int) $x[1] ] = $i + 1;
			$st[ (int) $x[1] ]     = trim( str_replace( ' ', '', $x[2] ) );
		}
	}
	$order = array();
	foreach ( $m as $row ) {
		$place   = mb_convert_kana( trim( $row[1] ), 'n', 'UTF-8' );
		$boat    = (int) $row[2];
		$order[] = array(
			'place'   => ctype_digit( $place ) ? (int) $place : $place,
			'boat'    => $boat,
			'toban'   => $row[3],
			'exhibit' => null,
			'course'  => $course[ $boat ] ?? null,
			'st'      => $st[ $boat ] ?? '',
		);
	}

	// 払戻金: 「3連単|5|-|6|-|1|¥5,620|21|」
	$kinds   = array( '3連単' => 'sanrentan', '3連複' => 'sanrenpuku', '2連単' => 'nirentan', '2連複' => 'nirenpuku', '単勝' => 'tansho' );
	$payouts = array();
	if ( preg_match_all( '/(3連単|3連複|2連単|2連複|単勝)\|((?:[1-6]\|?[-=]?\|?){1,5})¥([\d,]+)/u', $text, $pm, PREG_SET_ORDER ) ) {
		foreach ( $pm as $p ) {
			$combo = trim( str_replace( array( '|', '=' ), array( '', '-' ), $p[2] ), '-' );
			if ( '' !== $combo ) {
				$payouts[ $kinds[ $p[1] ] ][] = array( 'combo' => $combo, 'yen' => (int) str_replace( ',', '', $p[3] ) );
			}
		}
	}
	if ( empty( $payouts['sanrentan'] ) ) {
		return null; // 払戻金が出るまでは結果として扱わない
	}
	preg_match( '/決まり手\|\s*(まくり差し|逃げ|差し|まくり|抜き|恵まれ)/u', $text, $km );
	preg_match( '/決まり手\|\s*(まくり差し|逃げ|差し|まくり|抜き|恵まれ)/u', $text, $km );
	preg_match( '/風速\|\s*(\d+)m/u', $text, $w );
	preg_match( '/波高\|\s*(\d+)cm/u', $text, $wv );
	preg_match( '/℃\s*\|\s*([^|℃]{1,4}?)\s*\|風速/u', $text, $wt );
	return array(
		'rno'     => (int) $rno,
		'weather' => isset( $wt[1] ) ? trim( $wt[1] ) : '',
		'wind'    => array( 'dir' => '', 'm' => isset( $w[1] ) ? (int) $w[1] : 0 ),
		'wave'    => isset( $wv[1] ) ? (int) $wv[1] : 0,
		'order'   => $order,
		'payouts' => $payouts,
		'kimarite' => $km[1] ?? '',
		'live'    => true, // 開催中にレース結果ページから取ったもの(夜に正式データで上書き)
	);
}

/**
 * 締切から10分以上たって結果がないレースを、レース結果ページから取り込む
 * @return int 取り込んだレース数
 */
function kt_import_results_pages( DateTimeImmutable $d, $max = 30 ) {
	global $wpdb;
	$ymd = $d->format( 'Ymd' );
	$n   = 0;
	foreach ( kt_get_day( $ymd ) as $jcd => $races ) {
		foreach ( $races as $rno => $r ) {
			if ( $r['result'] || kt_deadline_ts( $r ) + 10 * MINUTE_IN_SECONDS > time() ) {
				continue;
			}
			if ( $max-- <= 0 ) {
				return $n;
			}
			$result = kt_fetch_race_result( $ymd, $jcd, $rno );
			usleep( 300000 ); // 公式サイトに負担をかけないよう間隔を空ける
			if ( ! $result ) {
				continue;
			}
			$wpdb->update(
				kt_table(),
				array(
					'result'     => wp_json_encode( $result ),
					'settle'     => wp_json_encode( kt_settle_row( $r['pred'], $result ) ),
					'settle2'    => $r['pred2'] ? wp_json_encode( kt_settle( $r['pred2'], $result ) ) : null,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'race_key' => kt_race_key( $ymd, $jcd, $rno ) )
			);
			++$n;
		}
	}
	return $n;
}
