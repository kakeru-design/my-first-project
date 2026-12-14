<?php
/**
 * 相場の記録(1モデル1日1行)と、毎日の自動取得
 */

defined( 'ABSPATH' ) || exit;

function bs_table() {
	global $wpdb;
	return $wpdb->prefix . 'bs_prices';
}

function bs_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = bs_table();
	dbDelta(
		"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			model varchar(80) NOT NULL,
			d date NOT NULL,
			n smallint(5) unsigned NOT NULL DEFAULT 0,
			med int(10) unsigned NOT NULL DEFAULT 0,
			p25 int(10) unsigned NOT NULL DEFAULT 0,
			p75 int(10) unsigned NOT NULL DEFAULT 0,
			lo int(10) unsigned NOT NULL DEFAULT 0,
			ranks text NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY model_d (model,d),
			KEY d (d)
		) {$wpdb->get_charset_collate()};"
	);
	update_option( 'bs_db_version', BS_DB_VERSION );
}

/** 毎朝5時台(日本時間)に取得を始める */
function bs_schedule() {
	if ( ! wp_next_scheduled( BS_CRON_HOOK ) ) {
		$ts = ( new DateTimeImmutable( 'tomorrow 05:17', wp_timezone() ) )->getTimestamp();
		wp_schedule_event( $ts, 'daily', BS_CRON_HOOK );
	}
}

add_action( BS_CRON_HOOK, 'bs_run' );
add_action( BS_MORE_HOOK, 'bs_run' );

/**
 * 今日まだ取得していないモデルを順に取得する。
 * 1回の実行は約40秒までにして、残りは1分後の続きの実行に回す(サーバーの実行時間の制限のため)。
 *
 * @return array{done: int, left: int, errors: array<string, string>}
 */
function bs_run( $budget = 40 ) {
	if ( get_transient( 'bs_running' ) ) {
		return array( 'done' => 0, 'left' => -1, 'errors' => array( 'lock' => 'ほかの取得が実行中です' ) );
	}
	set_transient( 'bs_running', 1, 120 );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( (int) $budget + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$start  = microtime( true );
	$today  = wp_date( 'Y-m-d' );
	$status = (array) get_option( 'bs_status', array() );
	if ( ( $status['date'] ?? '' ) !== $today ) {
		$status = array( 'date' => $today, 'done' => array(), 'errors' => array() );
	}
	$done  = 0;
	$left  = 0;
	foreach ( bs_models() as $key => $m ) {
		if ( isset( $status['done'][ $key ] ) ) {
			continue;
		}
		if ( microtime( true ) - $start > $budget ) {
			++$left;
			continue;
		}
		$st = bs_fetch_model( $m );
		if ( is_wp_error( $st ) ) {
			$status['errors'][ $key ] = $st->get_error_message();
			// 呼び出しが多すぎると言われたら、1分後の続きに回す
			if ( 'bs_api_429' === $st->get_error_code() ) {
				$left = 1;
				break;
			}
			// 設定の誤りなど、全モデルで同じになるエラーは、そこで止める
			if ( in_array( $st->get_error_code(), array( 'bs_not_configured', 'bs_api_401', 'bs_api_403' ), true ) ) {
				$left = -1;
				break;
			}
			$status['done'][ $key ] = 'error';
			continue;
		}
		$status['done'][ $key ] = $st ? $st['n'] : 0;
		unset( $status['errors'][ $key ] );
		if ( $st ) {
			bs_save_day( $key, $today, $st );
		}
		++$done;
	}
	$status['at'] = time();
	update_option( 'bs_status', $status, false );
	delete_transient( 'bs_running' );
	if ( $left > 0 && ! wp_next_scheduled( BS_MORE_HOOK ) ) {
		wp_schedule_single_event( time() + 60, BS_MORE_HOOK );
	}
	if ( 0 === $left ) {
		delete_transient( 'bs_summary' );
	}
	return array( 'done' => $done, 'left' => $left, 'errors' => $status['errors'] );
}

function bs_save_day( $key, $date, array $st ) {
	global $wpdb;
	$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		bs_table(),
		array(
			'model' => $key,
			'd'     => $date,
			'n'     => $st['n'],
			'med'   => $st['med'],
			'p25'   => $st['p25'],
			'p75'   => $st['p75'],
			'lo'    => $st['lo'],
			'ranks' => wp_json_encode( $st['ranks'] ),
		)
	);
	// ページに出す今の出品(安い順に12件)
	$items = array_slice( $st['items'], 0, 12 );
	update_option( 'bs_l_' . md5( $key ), array( 'date' => $date, 'items' => $items ), false );
}

/**
 * モデルの記録(古い順)
 *
 * @return array<int, array{d: string, n: int, med: int, p25: int, p75: int, lo: int, ranks: array}>
 */
function bs_history( $key, $days = 400 ) {
	global $wpdb;
	static $cache = array();
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT d, n, med, p25, p75, lo, ranks FROM ' . bs_table() . ' WHERE model = %s AND d >= %s ORDER BY d ASC', $key, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB
	foreach ( $rows as &$r ) {
		foreach ( array( 'n', 'med', 'p25', 'p75', 'lo' ) as $f ) {
			$r[ $f ] = (int) $r[ $f ];
		}
		$r['ranks'] = (array) json_decode( (string) $r['ranks'], true );
	}
	return $cache[ $key ] = $rows;
}

function bs_listings( $key ) {
	return (array) get_option( 'bs_l_' . md5( $key ), array() );
}

/**
 * 全モデルの最新の相場と変化(一覧・ランキング用)。取得が終わるまでキャッシュする。
 *
 * @return array<string, array{last: array|null, days: int, chg30: float|null, chg90: float|null}>
 */
function bs_summary() {
	$cached = get_transient( 'bs_summary' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out = array();
	foreach ( bs_models() as $key => $m ) {
		$h          = bs_history( $key );
		$last       = $h ? end( $h ) : null;
		$out[ $key ] = array(
			'last'  => $last,
			'days'  => count( $h ),
			'chg30' => bs_change( $h, 30 ),
			'chg90' => bs_change( $h, 90 ),
		);
	}
	set_transient( 'bs_summary', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

/**
 * N日前(に最も近い、それ以前の記録)からの中央値の変化率(%)。
 * 1日ごとの出品の入れ替わりでぶれるので、前後3回分の記録の中央値どうしで比べる。
 */
function bs_change( array $h, $days ) {
	if ( count( $h ) < 2 ) {
		return null;
	}
	$last_ts = strtotime( end( $h )['d'] );
	$base_i  = null;
	foreach ( $h as $i => $r ) {
		if ( strtotime( $r['d'] ) <= $last_ts - ( $days - 3 ) * DAY_IN_SECONDS ) {
			$base_i = $i;
		}
	}
	if ( null === $base_i ) {
		return null;
	}
	$smooth = function ( $i ) use ( $h ) {
		$v = array();
		for ( $j = max( 0, $i - 1 ); $j <= min( count( $h ) - 1, $i + 1 ); $j++ ) {
			$v[] = $h[ $j ]['med'];
		}
		sort( $v );
		return $v[ intdiv( count( $v ), 2 ) ];
	};
	$base = $smooth( $base_i );
	$now  = $smooth( count( $h ) - 1 );
	return $base > 0 ? round( ( $now - $base ) / $base * 100, 1 ) : null;
}
