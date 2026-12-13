<?php
/**
 * データの保存と毎日の取り込み
 * テーブル {prefix}kt_races: 1レース1行(番組・予想・結果・照合をJSONで保存)
 * 予想は番組表を取り込んだ時点で計算して保存し、あとから書き換えない(的中実績を正直に出すため)。
 *
 * 取り込みの時刻(日本時間): 7:30 今日の番組表 / 21:00 明日の番組表 / 23:40 今日の結果 / 7:00 前日の結果(取りこぼし対策)
 * 開催中(8〜23時台)は15分ごとにも今日の結果を取り込む。ページを見たときも、結果待ちのレースがあれば取り込む。
 */

defined( 'ABSPATH' ) || exit;

function kt_table() {
	global $wpdb;
	return $wpdb->prefix . 'kt_races';
}

function kt_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = kt_table();
	dbDelta(
		"CREATE TABLE {$t} (
  race_key char(14) NOT NULL,
  race_date date NOT NULL,
  jcd char(2) NOT NULL,
  rno tinyint(3) unsigned NOT NULL,
  program longtext NOT NULL,
  pred longtext NOT NULL,
  result longtext NULL,
  settle longtext NULL,
  pred2 longtext NULL,
  settle2 longtext NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (race_key),
  KEY race_date (race_date),
  KEY jcd_date (jcd,race_date)
) {$wpdb->get_charset_collate()};"
	);
	do_action( 'kt_installed' ); // 追加のテーブル(選手・通知など)
	update_option( 'kt_db_version', KT_DB_VERSION, false );
}

/** 'YYYYMMDD-JJ-RR' */
function kt_race_key( $ymd, $jcd, $rno ) {
	return $ymd . '-' . $jcd . '-' . sprintf( '%02d', $rno );
}

/** 公式の配布データ(B=番組表 / K=競走成績)を取得して展開 */
function kt_fetch( $kind, DateTimeImmutable $d ) {
	$name = strtolower( $kind ) . $d->format( 'ymd' ) . '.lzh';
	$res  = wp_remote_get( KT_DATA_URL . $kind . '/' . $d->format( 'Ym' ) . '/' . $name, array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'kt_fetch', $name . ' はまだ公開されていません(HTTP ' . wp_remote_retrieve_response_code( $res ) . ')。' );
	}
	return kt_lzh_extract( wp_remote_retrieve_body( $res ) );
}

/**
 * 番組表を取り込んで予想を保存(すでにある日は予想を変えない)
 * @return int|WP_Error 取り込んだレース数
 */
function kt_import_program( DateTimeImmutable $d, $backfill = false ) {
	global $wpdb;
	$text = kt_fetch( 'B', $d );
	if ( is_wp_error( $text ) ) {
		return $text;
	}
	$ymd  = $d->format( 'Ymd' );
	$n    = 0;
	foreach ( kt_parse_program( $text ) as $jcd => $venue ) {
		foreach ( $venue['races'] as $rno => $race ) {
			$key = kt_race_key( $ymd, $jcd, $rno );
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . kt_table() . ' WHERE race_key = %s', $key ) ) ) { // phpcs:ignore WordPress.DB
				continue;
			}
			$race['event'] = $venue['event'];
			$race['day']   = $venue['day'];
			// 締切を過ぎてから作った予想は、的中実績に入れない(予想は締切前に保存したものだけを数える)
			$deadline = new DateTimeImmutable( $d->format( 'Y-m-d' ) . ' ' . $race['deadline'], new DateTimeZone( 'Asia/Tokyo' ) );
			$late     = $backfill || $deadline->getTimestamp() <= time();
			$wpdb->insert(
				kt_table(),
				array(
					'race_key'   => $key,
					'race_date'  => $d->format( 'Y-m-d' ),
					'jcd'        => $jcd,
					'rno'        => $rno,
					'program'    => wp_json_encode( $race ),
					'pred'       => wp_json_encode( kt_predict( $race['entries'], $jcd ) + array( 'made_at' => time() ) + ( $late ? array( 'backfill' => true ) : array() ) ),
					'updated_at' => current_time( 'mysql' ),
				)
			);
			++$n;
		}
	}
	return $n;
}

/**
 * 結果を取り込んで予想と照合
 * @return int|WP_Error 更新したレース数
 */
function kt_import_results( DateTimeImmutable $d ) {
	global $wpdb;
	$text = kt_fetch( 'K', $d );
	if ( is_wp_error( $text ) ) {
		return $text;
	}
	$ymd = $d->format( 'Ymd' );
	$n   = 0;
	foreach ( kt_parse_results( $text ) as $jcd => $races ) {
		foreach ( $races as $rno => $result ) {
			$key = kt_race_key( $ymd, $jcd, $rno );
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pred, pred2 FROM ' . kt_table() . ' WHERE race_key = %s', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB
			if ( ! $row ) {
				continue; // 番組表を取り込んでいないレース(予想がないので実績に入れない)
			}
			$wpdb->update(
				kt_table(),
				array(
					'result'     => wp_json_encode( $result ),
					'settle'     => wp_json_encode( kt_settle_row( json_decode( $row['pred'], true ), $result ) ),
					'settle2'    => ! empty( $row['pred2'] ) ? wp_json_encode( kt_settle( json_decode( $row['pred2'], true ), $result ) ) : null,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'race_key' => $key )
			);
			++$n;
		}
	}
	return $n;
}

/** 照合(あとから取り込んだ過去の日は、的中実績に入れない印を付ける) */
function kt_settle_row( array $pred, array $result ) {
	return kt_settle( $pred, $result ) + ( ! empty( $pred['backfill'] ) ? array( 'backfill' => true ) : array() );
}

/** 取り込みの状況(管理画面用) */
function kt_log( $what, $result ) {
	$log   = (array) get_option( 'kt_log', array() );
	$log[] = array( 'time' => current_time( 'mysql' ), 'what' => $what, 'msg' => is_wp_error( $result ) ? 'エラー: ' . $result->get_error_message() : $result . '件' );
	update_option( 'kt_log', array_slice( $log, -30 ), false );
	return $result;
}

/* ---------------- 定期実行 ---------------- */

const KT_CRON = array(
	'kt_cron_program_today'    => '07:30',
	'kt_cron_program_tomorrow' => '21:00',
	'kt_cron_results_today'    => '23:40',
	'kt_cron_results_yesterday' => '07:00',
);

/* 開催中は結果のファイルが少しずつ更新されるので、15分ごとにも取り込む(8時〜23時台) */
add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['kt_15min'] = array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => '15分ごと(競艇解析)' );
		return $s;
	}
);
add_action( 'kt_cron_results_hourly', 'kt_import_results_live' ); // 以前の版で登録した予定(15分ごとに置き換える)
add_action( 'kt_cron_results_live', 'kt_import_results_live' );

/** 今日の結果を取り込む(開催時間帯だけ・連続実行は5分空ける) */
function kt_import_results_live( $force = false ) {
	$h = (int) ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tokyo' ) ) )->format( 'G' );
	if ( ( ! $force && ( $h < 8 ) ) || get_transient( 'kt_live_lock' ) ) {
		return;
	}
	set_transient( 'kt_live_lock', 1, 5 * MINUTE_IN_SECONDS );
	kt_import_results( kt_today() );       // 全レースが終わった場(配布データ)
	kt_import_results_pages( kt_today() ); // 開催中の場(レース結果ページ)
	if ( $h < 8 ) { // 深夜0時台に前日の最終レースを取りこぼさないように
		kt_import_results( kt_today()->modify( '-1 day' ) );
	}
}

add_action(
	'init',
	function () {
		wp_clear_scheduled_hook( 'kt_cron_results_hourly' );
		if ( ! wp_next_scheduled( 'kt_cron_results_live' ) ) {
			wp_schedule_event( time() + 60, 'kt_15min', 'kt_cron_results_live' );
		}
	}
);

/* ページを見たときにも、締切から15分以上たって結果のないレースがあれば取り込む(5分に1回まで) */
function kt_maybe_refresh_results( array $day ) {
	$now = time();
	foreach ( $day as $races ) {
		foreach ( $races as $r ) {
			if ( ! $r['result'] && kt_deadline_ts( $r ) + 15 * MINUTE_IN_SECONDS < $now && kt_deadline_ts( $r ) > $now - DAY_IN_SECONDS ) {
				kt_import_results_live( true );
				return true;
			}
		}
	}
	return false;
}

function kt_schedule() {
	$tz = new DateTimeZone( 'Asia/Tokyo' );
	foreach ( KT_CRON as $hook => $time ) {
		if ( wp_next_scheduled( $hook ) ) {
			continue;
		}
		$next = new DateTimeImmutable( 'today ' . $time, $tz );
		if ( $next <= new DateTimeImmutable( 'now', $tz ) ) {
			$next = $next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'daily', $hook );
	}
}

add_action( 'kt_cron_program_today', fn() => kt_log( '今日の番組表', kt_import_program( kt_today() ) ) );
add_action( 'kt_cron_program_tomorrow', fn() => kt_log( '明日の番組表', kt_import_program( kt_today()->modify( '+1 day' ) ) ) );
add_action( 'kt_cron_results_today', fn() => kt_log( '今日の結果', kt_import_results( kt_today() ) ) );
add_action( 'kt_cron_results_yesterday', fn() => kt_log( '前日の結果', kt_import_results( kt_today()->modify( '-1 day' ) ) ) );

register_activation_hook(
	KT_PLUGIN_FILE,
	function () {
		kt_install();
		kt_schedule();
	}
);
register_deactivation_hook(
	KT_PLUGIN_FILE,
	function () {
		foreach ( array_merge( array_keys( KT_CRON ), array( 'kt_cron_results_hourly', 'kt_cron_results_live' ) ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
);
add_action(
	'init',
	function () {
		if ( get_option( 'kt_db_version' ) !== KT_DB_VERSION ) {
			kt_install();
		}
		kt_schedule();
	}
);

/* ---------------- 読み出し ---------------- */

function kt_decode_row( $r ) {
	if ( ! $r ) {
		return null;
	}
	foreach ( array( 'program', 'pred', 'result', 'settle', 'pred2', 'settle2' ) as $k ) {
		$r[ $k ] = isset( $r[ $k ] ) ? json_decode( $r[ $k ], true ) : null;
	}
	$r['ymd'] = str_replace( '-', '', $r['race_date'] );
	return $r;
}

function kt_get_race( $ymd, $jcd, $rno ) {
	global $wpdb;
	return kt_decode_row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . ' WHERE race_key = %s', kt_race_key( $ymd, $jcd, $rno ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB
}

/** その日のレース(場コード => レース番号 => 行) */
function kt_get_day( $ymd ) {
	global $wpdb;
	$date = substr( $ymd, 0, 4 ) . '-' . substr( $ymd, 4, 2 ) . '-' . substr( $ymd, 6, 2 );
	$out  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kt_table() . ' WHERE race_date = %s ORDER BY jcd, rno', $date ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
		$r                                  = kt_decode_row( $r );
		$out[ $r['jcd'] ][ (int) $r['rno'] ] = $r;
	}
	return $out;
}

/** データがある日の一覧(新しい順) */
function kt_days( $limit = 60 ) {
	global $wpdb;
	return array_map( fn( $d ) => str_replace( '-', '', $d ), (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT race_date FROM ' . kt_table() . ' ORDER BY race_date DESC LIMIT %d', $limit ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * 的中実績(照合済みのレースの集計)
 * @param string $from 'Y-m-d'(空なら全期間)
 */
function kt_record( $from = '', $jcd = '', $which = 'pred' ) {
	global $wpdb;
	$pcol  = 'pred2' === $which ? 'pred2' : 'pred';
	$scol  = 'pred2' === $which ? 'settle2' : 'settle';
	$where = $scol . ' IS NOT NULL';
	$args  = array();
	if ( $from ) {
		$where .= ' AND race_date >= %s';
		$args[] = $from;
	}
	if ( $jcd ) {
		$where .= ' AND jcd = %s';
		$args[] = $jcd;
	}
	$sql  = 'SELECT race_date, ' . $scol . ' AS settle, ' . $pcol . ' AS pred, result FROM ' . kt_table() . ' WHERE ' . $where;
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
	$sum  = array( 'n' => 0, 'win' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0, 'months' => array() );
	foreach ( (array) $rows as $r ) {
		$s = json_decode( $r['settle'], true );
		$pd = json_decode( $r['pred'], true );
		if ( ! empty( $s['backfill'] ) || ! empty( $pd['backfill'] ) || empty( $pd['made_at'] ) ) {
			continue; // 締切後に作った予想・過去分は実績に入れない
		}
		$m   = substr( $r['race_date'], 0, 7 );
		$res = json_decode( (string) $r['result'], true );
		$sr  = kt_simple_return( $pd['order'][0] ?? 0, is_array( $res ) ? $res : array() );
		$add = function ( &$t ) use ( $s, $sr ) {
			$t['tan_hit']  = ( $t['tan_hit'] ?? 0 ) + ( $sr['tan_hit'] ? 1 : 0 );
			$t['tan_ret']  = ( $t['tan_ret'] ?? 0 ) + $sr['tan'];
			$t['fuku_hit'] = ( $t['fuku_hit'] ?? 0 ) + ( $sr['fuku_hit'] ? 1 : 0 );
			$t['fuku_ret'] = ( $t['fuku_ret'] ?? 0 ) + $sr['fuku'];
			$t['n']    = ( $t['n'] ?? 0 ) + 1;
			$t['win']  = ( $t['win'] ?? 0 ) + ( $s['win_hit'] ? 1 : 0 );
			$t['hit']  = ( $t['hit'] ?? 0 ) + ( $s['bet_hit'] ? 1 : 0 );
			$t['cost'] = ( $t['cost'] ?? 0 ) + $s['cost'];
			$t['ret']  = ( $t['ret'] ?? 0 ) + $s['return'];
		};
		$add( $sum );
		$add( $sum['months'][ $m ] );
		if ( ( $pd['prob'][1] ?? $pd['prob']['1'] ?? 1 ) < 0.30 && 1 !== (int) ( $pd['order'][0] ?? 1 ) ) {
			$sum['ana'] = $sum['ana'] ?? array();
			$add( $sum['ana'] ); // 大穴候補のレースだけの集計
		}
	}
	krsort( $sum['months'] );
	return $sum;
}
