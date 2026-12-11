<?php
/**
 * 場ごとの枠・コースの強さ(過去の結果を予想に反映)
 *
 * - 朝の予想: 場ごとの「枠番別の1着率」を使う。
 * - 直前予想: スタート展示の進入が分かれば、場ごとの「進入コース別の1着率」を使う。
 * - データが少ない場は全国の平均に寄せる(KT_LANE_K 走ぶんの全国平均を足してから割る)。
 *   その場のデータが数百走たまるまでは、全国平均とほとんど変わらない。
 * - 元のデータ: 公式の競走成績(2026年10/4〜12/5)+それ以降にこのサイトで取り込んだ正式な結果。
 *   毎朝、前日の結果を取り込んだあとに集計し直す。
 *
 * 過去データでの検証(その日より前の結果だけで予想、11月〜12月上旬 4,843レース):
 * ブライア 朝 0.5946→0.5919 / 進入も使うと 0.5879。
 */

defined( 'ABSPATH' ) || exit;

const KT_LANE_K        = 300;
const KT_LANE_SEED_END = '2026-12-05';

/** 同梱の集計(場 => 'w' 枠番別 / 'c' 進入コース別 => 番号 => [1着数, 出走数]) */
function kt_lane_seed() {
	return array(
		'01' => array( 'w' => array( 1 => array( 203, 432 ), 2 => array( 62, 430 ), 3 => array( 59, 430 ), 4 => array( 52, 432 ), 5 => array( 37, 432 ), 6 => array( 19, 432 ) ), 'c' => array( 1 => array( 207, 432 ), 2 => array( 60, 432 ), 3 => array( 58, 432 ), 4 => array( 58, 432 ), 5 => array( 39, 432 ), 6 => array( 10, 428 ) ) ),
		'02' => array( 'w' => array( 1 => array( 164, 421 ), 2 => array( 88, 422 ), 3 => array( 65, 421 ), 4 => array( 66, 422 ), 5 => array( 27, 421 ), 6 => array( 12, 422 ) ), 'c' => array( 1 => array( 167, 422 ), 2 => array( 85, 422 ), 3 => array( 65, 422 ), 4 => array( 67, 422 ), 5 => array( 28, 422 ), 6 => array( 10, 419 ) ) ),
		'03' => array( 'w' => array( 1 => array( 179, 412 ), 2 => array( 72, 412 ), 3 => array( 65, 413 ), 4 => array( 50, 412 ), 5 => array( 30, 412 ), 6 => array( 17, 410 ) ), 'c' => array( 1 => array( 179, 413 ), 2 => array( 72, 413 ), 3 => array( 65, 413 ), 4 => array( 50, 413 ), 5 => array( 31, 413 ), 6 => array( 16, 406 ) ) ),
		'04' => array( 'w' => array( 1 => array( 172, 347 ), 2 => array( 48, 347 ), 3 => array( 57, 348 ), 4 => array( 35, 348 ), 5 => array( 27, 347 ), 6 => array( 9, 347 ) ), 'c' => array( 1 => array( 171, 348 ), 2 => array( 46, 348 ), 3 => array( 59, 348 ), 4 => array( 44, 348 ), 5 => array( 20, 347 ), 6 => array( 8, 345 ) ) ),
		'05' => array( 'w' => array( 1 => array( 181, 358 ), 2 => array( 61, 360 ), 3 => array( 56, 358 ), 4 => array( 37, 360 ), 5 => array( 14, 358 ), 6 => array( 11, 356 ) ), 'c' => array( 1 => array( 181, 360 ), 2 => array( 58, 360 ), 3 => array( 60, 360 ), 4 => array( 39, 360 ), 5 => array( 16, 360 ), 6 => array( 6, 350 ) ) ),
		'06' => array( 'w' => array( 1 => array( 162, 300 ), 2 => array( 36, 300 ), 3 => array( 38, 299 ), 4 => array( 27, 300 ), 5 => array( 29, 300 ), 6 => array( 8, 300 ) ), 'c' => array( 1 => array( 165, 300 ), 2 => array( 35, 300 ), 3 => array( 40, 300 ), 4 => array( 28, 300 ), 5 => array( 26, 300 ), 6 => array( 6, 299 ) ) ),
		'07' => array( 'w' => array( 1 => array( 194, 324 ), 2 => array( 40, 323 ), 3 => array( 44, 323 ), 4 => array( 26, 323 ), 5 => array( 14, 324 ), 6 => array( 6, 324 ) ), 'c' => array( 1 => array( 198, 324 ), 2 => array( 37, 324 ), 3 => array( 44, 324 ), 4 => array( 28, 324 ), 5 => array( 14, 324 ), 6 => array( 3, 321 ) ) ),
		'08' => array( 'w' => array( 1 => array( 254, 417 ), 2 => array( 45, 419 ), 3 => array( 43, 417 ), 4 => array( 36, 420 ), 5 => array( 27, 420 ), 6 => array( 15, 420 ) ), 'c' => array( 1 => array( 261, 420 ), 2 => array( 38, 420 ), 3 => array( 45, 420 ), 4 => array( 45, 420 ), 5 => array( 24, 419 ), 6 => array( 7, 414 ) ) ),
		'09' => array( 'w' => array( 1 => array( 220, 383 ), 2 => array( 59, 383 ), 3 => array( 49, 383 ), 4 => array( 30, 384 ), 5 => array( 19, 383 ), 6 => array( 7, 383 ) ), 'c' => array( 1 => array( 221, 384 ), 2 => array( 56, 384 ), 3 => array( 50, 384 ), 4 => array( 30, 384 ), 5 => array( 21, 384 ), 6 => array( 6, 379 ) ) ),
		'10' => array( 'w' => array( 1 => array( 195, 396 ), 2 => array( 57, 396 ), 3 => array( 65, 395 ), 4 => array( 46, 394 ), 5 => array( 25, 396 ), 6 => array( 8, 394 ) ), 'c' => array( 1 => array( 196, 396 ), 2 => array( 57, 396 ), 3 => array( 62, 396 ), 4 => array( 50, 396 ), 5 => array( 25, 396 ), 6 => array( 6, 391 ) ) ),
		'11' => array( 'w' => array( 1 => array( 237, 408 ), 2 => array( 55, 407 ), 3 => array( 45, 407 ), 4 => array( 36, 407 ), 5 => array( 27, 408 ), 6 => array( 8, 407 ) ), 'c' => array( 1 => array( 237, 408 ), 2 => array( 55, 408 ), 3 => array( 46, 408 ), 4 => array( 35, 408 ), 5 => array( 27, 408 ), 6 => array( 8, 404 ) ) ),
		'12' => array( 'w' => array( 1 => array( 218, 359 ), 2 => array( 47, 359 ), 3 => array( 38, 359 ), 4 => array( 32, 360 ), 5 => array( 17, 359 ), 6 => array( 8, 360 ) ), 'c' => array( 1 => array( 220, 360 ), 2 => array( 47, 360 ), 3 => array( 40, 360 ), 4 => array( 28, 360 ), 5 => array( 20, 360 ), 6 => array( 5, 356 ) ) ),
		'13' => array( 'w' => array( 1 => array( 269, 444 ), 2 => array( 45, 443 ), 3 => array( 56, 442 ), 4 => array( 46, 444 ), 5 => array( 19, 444 ), 6 => array( 9, 441 ) ), 'c' => array( 1 => array( 269, 444 ), 2 => array( 46, 444 ), 3 => array( 61, 444 ), 4 => array( 44, 444 ), 5 => array( 19, 444 ), 6 => array( 5, 438 ) ) ),
		'14' => array( 'w' => array( 1 => array( 234, 453 ), 2 => array( 67, 452 ), 3 => array( 66, 452 ), 4 => array( 47, 455 ), 5 => array( 28, 452 ), 6 => array( 14, 454 ) ), 'c' => array( 1 => array( 236, 456 ), 2 => array( 65, 456 ), 3 => array( 65, 456 ), 4 => array( 51, 456 ), 5 => array( 28, 455 ), 6 => array( 11, 439 ) ) ),
		'15' => array( 'w' => array( 1 => array( 186, 338 ), 2 => array( 51, 338 ), 3 => array( 33, 338 ), 4 => array( 38, 338 ), 5 => array( 18, 337 ), 6 => array( 12, 338 ) ), 'c' => array( 1 => array( 186, 338 ), 2 => array( 50, 338 ), 3 => array( 37, 338 ), 4 => array( 40, 338 ), 5 => array( 19, 338 ), 6 => array( 6, 337 ) ) ),
		'16' => array( 'w' => array( 1 => array( 136, 276 ), 2 => array( 37, 276 ), 3 => array( 41, 276 ), 4 => array( 32, 276 ), 5 => array( 25, 276 ), 6 => array( 5, 276 ) ), 'c' => array( 1 => array( 135, 276 ), 2 => array( 37, 276 ), 3 => array( 44, 276 ), 4 => array( 36, 276 ), 5 => array( 19, 276 ), 6 => array( 5, 276 ) ) ),
		'17' => array( 'w' => array( 1 => array( 221, 360 ), 2 => array( 44, 356 ), 3 => array( 41, 358 ), 4 => array( 25, 359 ), 5 => array( 21, 360 ), 6 => array( 8, 359 ) ), 'c' => array( 1 => array( 226, 360 ), 2 => array( 39, 360 ), 3 => array( 41, 360 ), 4 => array( 26, 360 ), 5 => array( 21, 359 ), 6 => array( 7, 353 ) ) ),
		'18' => array( 'w' => array( 1 => array( 228, 401 ), 2 => array( 72, 402 ), 3 => array( 42, 401 ), 4 => array( 30, 402 ), 5 => array( 20, 402 ), 6 => array( 10, 402 ) ), 'c' => array( 1 => array( 228, 402 ), 2 => array( 75, 402 ), 3 => array( 42, 402 ), 4 => array( 31, 402 ), 5 => array( 20, 402 ), 6 => array( 6, 400 ) ) ),
		'19' => array( 'w' => array( 1 => array( 217, 371 ), 2 => array( 50, 371 ), 3 => array( 38, 372 ), 4 => array( 34, 372 ), 5 => array( 16, 372 ), 6 => array( 17, 372 ) ), 'c' => array( 1 => array( 222, 372 ), 2 => array( 45, 372 ), 3 => array( 40, 372 ), 4 => array( 36, 372 ), 5 => array( 18, 372 ), 6 => array( 11, 370 ) ) ),
		'20' => array( 'w' => array( 1 => array( 188, 335 ), 2 => array( 50, 334 ), 3 => array( 36, 334 ), 4 => array( 34, 335 ), 5 => array( 16, 335 ), 6 => array( 11, 333 ) ), 'c' => array( 1 => array( 188, 335 ), 2 => array( 49, 335 ), 3 => array( 37, 335 ), 4 => array( 34, 335 ), 5 => array( 18, 335 ), 6 => array( 9, 331 ) ) ),
		'21' => array( 'w' => array( 1 => array( 224, 348 ), 2 => array( 33, 348 ), 3 => array( 40, 348 ), 4 => array( 30, 348 ), 5 => array( 15, 348 ), 6 => array( 6, 348 ) ), 'c' => array( 1 => array( 224, 348 ), 2 => array( 31, 348 ), 3 => array( 44, 348 ), 4 => array( 34, 348 ), 5 => array( 14, 348 ), 6 => array( 1, 348 ) ) ),
		'22' => array( 'w' => array( 1 => array( 227, 394 ), 2 => array( 57, 395 ), 3 => array( 56, 392 ), 4 => array( 37, 395 ), 5 => array( 15, 395 ), 6 => array( 4, 395 ) ), 'c' => array( 1 => array( 228, 396 ), 2 => array( 58, 396 ), 3 => array( 57, 396 ), 4 => array( 36, 396 ), 5 => array( 16, 396 ), 6 => array( 1, 386 ) ) ),
		'23' => array( 'w' => array( 1 => array( 256, 420 ), 2 => array( 56, 419 ), 3 => array( 44, 420 ), 4 => array( 32, 419 ), 5 => array( 23, 420 ), 6 => array( 9, 419 ) ), 'c' => array( 1 => array( 260, 420 ), 2 => array( 46, 420 ), 3 => array( 50, 420 ), 4 => array( 37, 420 ), 5 => array( 20, 420 ), 6 => array( 7, 417 ) ) ),
		'24' => array( 'w' => array( 1 => array( 290, 440 ), 2 => array( 60, 441 ), 3 => array( 47, 441 ), 4 => array( 25, 440 ), 5 => array( 12, 440 ), 6 => array( 7, 441 ) ), 'c' => array( 1 => array( 292, 441 ), 2 => array( 54, 441 ), 3 => array( 47, 441 ), 4 => array( 30, 441 ), 5 => array( 15, 441 ), 6 => array( 3, 438 ) ) ),
	);
}

/** 同梱の集計+取り込んだ結果の集計 */
function kt_lane_stats() {
	static $stats = null;
	if ( null !== $stats ) {
		return $stats;
	}
	$stats = kt_lane_seed();
	foreach ( (array) get_option( 'kt_lane_stats', array() ) as $jcd => $x ) {
		foreach ( array( 'w', 'c' ) as $t ) {
			foreach ( (array) ( $x[ $t ] ?? array() ) as $n => $v ) {
				$stats[ $jcd ][ $t ][ $n ][0] = ( $stats[ $jcd ][ $t ][ $n ][0] ?? 0 ) + (int) $v[0];
				$stats[ $jcd ][ $t ][ $n ][1] = ( $stats[ $jcd ][ $t ][ $n ][1] ?? 0 ) + (int) $v[1];
			}
		}
	}
	return $stats;
}

/** 全国の1着率('w' 枠番別 / 'c' 進入コース別) */
function kt_lane_national( $type ) {
	static $cache = array();
	if ( isset( $cache[ $type ] ) ) {
		return $cache[ $type ];
	}
	$sum = array();
	foreach ( kt_lane_stats() as $x ) {
		foreach ( (array) ( $x[ $type ] ?? array() ) as $n => $v ) {
			$sum[ $n ][0] = ( $sum[ $n ][0] ?? 0 ) + $v[0];
			$sum[ $n ][1] = ( $sum[ $n ][1] ?? 0 ) + $v[1];
		}
	}
	$out = kt_model()['lane'];
	foreach ( $sum as $n => $v ) {
		if ( $v[1] > 0 ) {
			$out[ $n ] = $v[0] / $v[1];
		}
	}
	return $cache[ $type ] = $out;
}

/**
 * 場ごとの1着率(全国平均に寄せた値)
 * @param string $jcd  場コード
 * @param int    $n    枠番 or 進入コース
 * @param string $type 'w' 枠番別 / 'c' 進入コース別
 */
function kt_lane_rate( $jcd, $n, $type = 'w' ) {
	$nat = kt_lane_national( $type )[ $n ] ?? 0.05;
	$v   = kt_lane_stats()[ $jcd ][ $type ][ $n ] ?? array( 0, 0 );
	return ( $v[0] + KT_LANE_K * $nat ) / ( $v[1] + KT_LANE_K );
}

/** 取り込んだ正式な結果から集計し直す(同梱の集計より後の日だけ) */
function kt_lane_stats_update() {
	global $wpdb;
	$stats = array();
	$count = 0;
	for ( $off = 0; ; $off += 2000 ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT jcd, result FROM ' . kt_table() . ' WHERE result IS NOT NULL AND race_date > %s ORDER BY race_key LIMIT %d, 2000', KT_LANE_SEED_END, $off ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			break;
		}
		foreach ( $rows as $row ) {
			$count += kt_lane_stats_add( $stats, (string) $row['jcd'], (array) json_decode( (string) $row['result'], true ) );
		}
	}
	update_option( 'kt_lane_stats', $stats );
	return $count;
}

/** 1レースの結果を集計に足す(足したら 1) */
function kt_lane_stats_add( array &$stats, $jcd, array $res ) {
	if ( empty( $res['order'] ) || ! empty( $res['live'] ) ) {
		return 0; // 開催中の速報は夜に正式データで上書きされるので数えない
	}
	$win = 0;
	foreach ( $res['order'] as $o ) {
		if ( 1 === $o['place'] ) {
			$win = (int) $o['boat'];
		}
	}
	if ( ! $win ) {
		return 0;
	}
	foreach ( $res['order'] as $o ) {
		$b = (int) $o['boat'];
		$y = $b === $win ? 1 : 0;
		$stats[ $jcd ]['w'][ $b ][0] = ( $stats[ $jcd ]['w'][ $b ][0] ?? 0 ) + $y;
		$stats[ $jcd ]['w'][ $b ][1] = ( $stats[ $jcd ]['w'][ $b ][1] ?? 0 ) + 1;
		if ( ! empty( $o['course'] ) ) {
			$c = (int) $o['course'];
			$stats[ $jcd ]['c'][ $c ][0] = ( $stats[ $jcd ]['c'][ $c ][0] ?? 0 ) + $y;
			$stats[ $jcd ]['c'][ $c ][1] = ( $stats[ $jcd ]['c'][ $c ][1] ?? 0 ) + 1;
		}
	}
	return 1;
}
add_action( 'kt_cron_results_yesterday', 'kt_lane_stats_update', 20 );

/** 展示の進入(1〜6が1つずつそろっているときだけ) */
function kt_exhibit_courses( array $before, array $entries ) {
	$c = array();
	foreach ( (array) ( $before['boats'] ?? array() ) as $b => $x ) {
		if ( isset( $entries[ $b ] ) && ! empty( $x['course'] ) ) {
			$c[ (int) $b ] = (int) $x['course'];
		}
	}
	$vals = array_values( $c );
	sort( $vals );
	return count( $c ) === count( $entries ) && range( 1, count( $entries ) ) === $vals ? $c : array();
}
