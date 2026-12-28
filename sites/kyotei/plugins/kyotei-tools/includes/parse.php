<?php
/**
 * ボートレース公式の配布データ(番組表 B / 競走成績 K)の読み取り
 * 文字コードは Shift_JIS(CP932)。全角の数字・英字は半角にそろえてから読む。
 */

defined( 'ABSPATH' ) || exit;

/** 24場のコードと名前 */
function kt_venues() {
	return array(
		'01' => '桐生', '02' => '戸田', '03' => '江戸川', '04' => '平和島', '05' => '多摩川', '06' => '浜名湖',
		'07' => '蒲郡', '08' => '常滑', '09' => '津', '10' => '三国', '11' => 'びわこ', '12' => '住之江',
		'13' => '尼崎', '14' => '鳴門', '15' => '丸亀', '16' => '児島', '17' => '宮島', '18' => '徳山',
		'19' => '下関', '20' => '若松', '21' => '芦屋', '22' => '福岡', '23' => '唐津', '24' => '大村',
	);
}

/** CP932の1行 → UTF-8・半角英数・前後の空白を詰めたもの */
function kt_norm( $line ) {
	$s = mb_convert_encoding( $line, 'UTF-8', 'CP932' );
	$s = mb_convert_kana( $s, 'as', 'UTF-8' ); // 全角英数字・全角空白 → 半角
	return rtrim( $s );
}

/** 場ごとのブロック(NNBBGN … NNBEND)に分ける */
function kt_split_venues( $text, $kind ) {
	$out = array();
	if ( preg_match_all( '/(\d{2})' . $kind . 'BGN\r?\n(.*?)\r?\n\1' . $kind . 'END/s', $text, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $b ) {
			$out[ $b[1] ] = preg_split( '/\r?\n/', $b[2] );
		}
	}
	return $out;
}

/**
 * 番組表
 * @return array<string, array{event: string, day: int, races: array<int, array>}> 場コード => 内容
 */
function kt_parse_program( $text ) {
	$out = array();
	foreach ( kt_split_venues( $text, 'B' ) as $jcd => $lines ) {
		$venue = array( 'event' => '', 'day' => 0, 'races' => array() );
		$race  = null;
		foreach ( $lines as $i => $raw ) {
			$line = kt_norm( $raw );
			if ( 0 === $i && preg_match( '/月\s*\d+日\s+(.+?)\s+第\s*(\d+)日/u', $line, $m ) ) {
				$venue['event'] = trim( $m[1] );
				$venue['day']   = (int) $m[2];
				continue;
			}
			if ( preg_match( '/^\s*(\d{1,2})R\s+(\S.*?)\s+H(\d{3,4})m\s+電話投票締切予定\s*(\d{1,2}):(\d{2})/u', $line, $m ) ) {
				if ( $race ) {
					$venue['races'][ $race['rno'] ] = $race;
				}
				$race = array(
					'rno'      => (int) $m[1],
					'name'     => trim( preg_replace( '/\s+/u', ' ', $m[2] ) ),
					'distance' => (int) $m[3],
					'deadline' => sprintf( '%02d:%02d', $m[4], $m[5] ),
					'entries'  => array(),
				);
				continue;
			}
			// 選手の行(Shift_JISのバイト位置で読む: 0艇番 2-5登番 6-13名前 14-15年齢 16-19支部 20-21体重 22-23級別 24-以降は数値)
			if ( $race && preg_match( '/^[1-6] \d{4}/', $raw ) && strlen( $raw ) >= 64 ) {
				$nums = preg_split( '/\s+/', trim( substr( $raw, 24 ) ) );
				if ( count( $nums ) < 8 ) {
					continue;
				}
				$race['entries'][ (int) $raw[0] ] = array(
					'boat'     => (int) $raw[0],
					'toban'    => substr( $raw, 2, 4 ),
					'name'     => preg_replace( '/\s+/u', '', mb_convert_encoding( substr( $raw, 6, 8 ), 'UTF-8', 'CP932' ) ),
					'age'      => (int) substr( $raw, 14, 2 ),
					'branch'   => preg_replace( '/\s+/u', '', mb_convert_encoding( substr( $raw, 16, 4 ), 'UTF-8', 'CP932' ) ),
					'weight'   => (int) substr( $raw, 20, 2 ),
					'class'    => trim( substr( $raw, 22, 2 ) ),
					'nat_win'  => (float) $nums[0],
					'nat_2'    => (float) $nums[1],
					'loc_win'  => (float) $nums[2],
					'loc_2'    => (float) $nums[3],
					'motor_no' => (int) $nums[4],
					'motor_2'  => (float) $nums[5],
					'boat_no'  => (int) $nums[6],
					// ボート2連率は桁位置で読む(すぐ後ろの今節成績とつながって読めてしまうことがあるため)
					'boat_2'   => (float) trim( substr( $raw, 58, 6 ) ),
					// 今節成績(この節でここまでの着順。1日2文字ずつ。数字以外はフライング・欠場など)
					'series'   => rtrim( substr( $raw, 64, 12 ) ),
				);
			}
		}
		if ( $race ) {
			$venue['races'][ $race['rno'] ] = $race;
		}
		if ( $venue['races'] ) {
			$out[ $jcd ] = $venue;
		}
	}
	return $out;
}

/**
 * 競走成績
 * @return array<string, array<int, array>> 場コード => レース番号 => 結果
 */
function kt_parse_results( $text ) {
	$kinds = array( '単勝' => 'tansho', '複勝' => 'fukusho', '2連単' => 'nirentan', '2連複' => 'nirenpuku', '拡連複' => 'wide', '3連単' => 'sanrentan', '3連複' => 'sanrenpuku' );
	$out   = array();
	foreach ( kt_split_venues( $text, 'K' ) as $jcd => $lines ) {
		$race = null;
		$kind = '';
		foreach ( $lines as $raw ) {
			$line = kt_norm( $raw );
			if ( preg_match( '/^\s+(\d{1,2})R\s+(\S.*?)\s+H(\d{3,4})m\s+(\S+)\s+風\s+(\S+)\s+(\d+)m\s+波\s+(\d+)cm/u', $line, $m ) ) {
				if ( $race ) {
					$out[ $jcd ][ $race['rno'] ] = $race;
				}
				$race = array(
					'rno'     => (int) $m[1],
					'weather' => $m[4],
					'wind'    => array( 'dir' => $m[5], 'm' => (int) $m[6] ),
					'wave'    => (int) $m[7],
					'order'   => array(),
					'payouts' => array(),
				);
				$kind = '';
				continue;
			}
			if ( ! $race ) {
				continue;
			}
			// 見出しの行の末尾が決まり手(逃げ・差し・まくり・まくり差し・抜き・恵まれ)
			if ( preg_match( '/ﾚｰｽﾀｲﾑ\s+(\S+)/u', $line, $m ) ) {
				$race['kimarite'] = $m[1];
				continue;
			}
			// 着順の行: 着 艇 登番 名前 モーター ボート 展示 進入 ST タイム
			if ( preg_match( '/^\s+(\S{1,2})\s+([1-6])\s+(\d{4})\s+(.+?)\s+(\d{1,3})\s+(\d{1,3})\s+([\d.]+|\.)\s+([1-6]|\.)\s+(F?[\d.]+|\.|L|K)/u', $line, $m ) ) {
				$race['order'][] = array(
					'place'   => ctype_digit( $m[1] ) ? (int) $m[1] : $m[1], // F・L・K・S などは文字のまま
					'boat'    => (int) $m[2],
					'toban'   => $m[3],
					'exhibit' => is_numeric( $m[7] ) ? (float) $m[7] : null,
					'course'  => ctype_digit( $m[8] ) ? (int) $m[8] : null,
					'st'      => $m[9],
				);
				continue;
			}
			// 払戻金: 「単勝 1 170」「拡連複 1-6 760 人気 10」の続き行は種類を省略
			if ( preg_match( '/^\s+(単勝|複勝|2連単|2連複|拡連複|3連単|3連複)?\s+([1-6](?:-[1-6]){0,2})\s+(\d+)(.*)$/u', $line, $m ) ) {
				if ( '' !== $m[1] ) {
					$kind = $kinds[ $m[1] ];
				}
				if ( '' === $kind ) {
					continue;
				}
				$race['payouts'][ $kind ][] = array( 'combo' => $m[2], 'yen' => (int) $m[3] );
				// 複勝は1行に2つ並ぶ
				if ( 'fukusho' === $kind && preg_match( '/^\s+([1-6])\s+(\d+)/', $m[4], $m2 ) ) {
					$race['payouts'][ $kind ][] = array( 'combo' => $m2[1], 'yen' => (int) $m2[2] );
				}
			} elseif ( preg_match( '/^\s+(単勝|複勝|2連単|2連複|拡連複|3連単|3連複)\s/u', $line, $m ) ) {
				$kind = $kinds[ $m[1] ]; // 特払い・不成立など
			}
		}
		if ( $race ) {
			$out[ $jcd ][ $race['rno'] ] = $race;
		}
	}
	return $out;
}
