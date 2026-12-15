<?php
/**
 * 商品の一覧・楽天市場の商品検索API・価格の記録・毎日の自動取得
 *
 * 必要な設定(設定 → 美容品の価格比較):
 *   アプリID(applicationId)とアクセスキー(accessKey) … 楽天ウェブサービスでアプリを登録すると発行される
 *   アフィリエイトID … 空なら Affiliate Toolkit の「楽天アフィリエイトID」を使う
 */

defined( 'ABSPATH' ) || exit;

/* ==================================================================
 * 商品の一覧
 * ================================================================== */

/** @return array<string, array{name: string, products: array}> */
function bh_categories() {
	static $data = null;
	if ( null === $data ) {
		$data = (array) apply_filters( 'bh_categories', (array) include dirname( __DIR__ ) . '/products-data.php' );
	}
	return $data;
}

/** すべての商品(キーは slug) */
function bh_products() {
	static $out = null;
	if ( null === $out ) {
		$out = array();
		foreach ( bh_categories() as $cslug => $c ) {
			foreach ( (array) $c['products'] as $slug => $p ) {
				$out[ $slug ] = $p + array(
					'slug'     => $slug,
					'cat'      => $cslug,
					'cat_name' => $c['name'],
					'ng'       => array(),
					'tags'     => array(),
				);
			}
		}
	}
	return $out;
}

function bh_product( $slug ) {
	return bh_products()[ $slug ] ?? null;
}

function bh_label( array $p ) {
	return $p['brand'] . ' ' . $p['name'];
}

function bh_product_url( array $p ) {
	return home_url( '/hikaku/' . $p['cat'] . '/' . $p['slug'] . '/' );
}

function bh_cat_url( $cslug ) {
	return home_url( '/hikaku/' . $cslug . '/' );
}

/** 絞り込みに使う区分 */
function bh_tags() {
	return array( '保湿', '美白', '敏感肌', 'エイジング', '毛穴', 'UV' );
}

/** 比較用に整える: 全角英数→半角、半角カナ→全角、小文字、空白と記号を除く */
function bh_norm( $s ) {
	$s = mb_convert_kana( (string) $s, 'asKV', 'UTF-8' );
	$s = mb_strtolower( $s, 'UTF-8' );
	return preg_replace( '/[\s・\.\-_\/()()\[\]【】「」『』〔〕<>《》〈〉,、。:：!！?？"\'’”~〜＝=+*#&]+/u', '', $s );
}

/** すべての商品で除外する語(セット・お試し・中古など) */
function bh_common_ng() {
	return (array) apply_filters(
		'bh_common_ng',
		array( 'セット', '2個', '3個', '4個', '5個', '6個', '2本', '3本', '4本', '5本', '6本', '×2', '×3', 'x2', 'x3', 'まとめ買い', 'ケース販売', 'お試し', 'トライアル', 'サンプル', '試供品', 'ミニサイズ', 'トラベル', '中古', '空容器', '空き容器', 'ノベルティ', '訳あり', 'わけあり' )
	);
}

/* ==================================================================
 * 楽天市場の商品検索API
 * ================================================================== */

const BH_API_URL = 'https://openapi.rakuten.co.jp/ichibams/api/IchibaItem/Search/20220601';

function bh_settings() {
	$s = wp_parse_args(
		(array) get_option( 'bh_settings', array() ),
		array(
			'app_id'     => '',
			'access_key' => '',
			'aff_id'     => '',
		)
	);
	if ( '' === $s['aff_id'] ) {
		$s['aff_id'] = (string) get_option( 'atk_rakuten_id', '' );
	}
	return $s;
}

function bh_is_configured() {
	$s = bh_settings();
	return '' !== $s['app_id'] && '' !== $s['access_key'];
}

/** @return array|WP_Error */
function bh_api( array $params ) {
	$pre = apply_filters( 'pre_bh_api', null, $params ); // テスト用
	if ( null !== $pre ) {
		return $pre;
	}
	$s = bh_settings();
	if ( ! bh_is_configured() ) {
		return new WP_Error( 'bh_not_configured', 'アプリIDとアクセスキーが未設定です' );
	}
	$params = array_merge(
		array(
			'format'        => 'json',
			'formatVersion' => 2,
			'applicationId' => $s['app_id'],
			'accessKey'     => $s['access_key'],
			'hits'          => 30,
			'availability'  => 1,
			'imageFlag'     => 1,
		),
		'' !== $s['aff_id'] ? array( 'affiliateId' => $s['aff_id'] ) : array(),
		$params
	);
	// 1秒に1回までの制限があるので、前回の呼び出しから間をあける
	static $last = 0.0;
	$wait = 1.1 - ( microtime( true ) - $last );
	if ( $wait > 0 ) {
		usleep( (int) ( $wait * 1000000 ) );
	}
	$last = microtime( true );
	$res  = wp_remote_get(
		add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $params ) ), BH_API_URL ),
		array(
			'timeout' => 20,
			'headers' => array( 'Referer' => home_url( '/' ), 'Origin' => untrailingslashit( home_url() ) ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		$msg = is_array( $body ) ? ( $body['errors']['errorMessage'] ?? $body['error_description'] ?? $body['error'] ?? '' ) : '';
		return new WP_Error( 'bh_api_' . $code, 'APIエラー(' . $code . ')' . ( $msg ? ': ' . $msg : '' ) );
	}
	return $body;
}

/**
 * 応答から商品を取り出す(formatVersion 1・2 のどちらにも対応)
 *
 * @return array<int, array{code: string, name: string, price: int, ship: bool, point: int, url: string, img: string, shop: string, rv: float, rn: int}>
 */
function bh_parse_items( array $body ) {
	$out = array();
	foreach ( (array) ( $body['Items'] ?? $body['items'] ?? array() ) as $row ) {
		$it = isset( $row['Item'] ) ? $row['Item'] : $row;
		if ( ! is_array( $it ) || empty( $it['itemName'] ) ) {
			continue;
		}
		$imgs = (array) ( $it['mediumImageUrls'] ?? array() );
		$img  = $imgs ? ( is_array( $imgs[0] ) ? (string) ( $imgs[0]['imageUrl'] ?? '' ) : (string) $imgs[0] ) : '';
		$out[] = array(
			'code'  => (string) ( $it['itemCode'] ?? '' ),
			'name'  => (string) $it['itemName'],
			'price' => (int) ( $it['itemPrice'] ?? 0 ),
			'ship'  => 0 === (int) ( $it['postageFlag'] ?? 1 ), // 0 = 送料込み
			'point' => max( 1, (int) ( $it['pointRate'] ?? 1 ) ),
			'url'   => (string) ( ! empty( $it['affiliateUrl'] ) ? $it['affiliateUrl'] : ( $it['itemUrl'] ?? '' ) ),
			'img'   => preg_replace( '/\?_ex=\d+x\d+$/', '?_ex=300x300', $img ),
			'shop'  => (string) ( $it['shopName'] ?? '' ),
			'rv'    => (float) ( $it['reviewAverage'] ?? 0 ),
			'rn'    => (int) ( $it['reviewCount'] ?? 0 ),
		);
	}
	return $out;
}

function bh_item_matches( array $p, array $item ) {
	if ( $item['price'] < (int) $p['min'] || $item['price'] > (int) $p['max'] ) {
		return false;
	}
	$name = bh_norm( $item['name'] );
	foreach ( array_merge( bh_common_ng(), (array) $p['ng'] ) as $ng ) {
		if ( '' !== $ng && false !== strpos( $name, bh_norm( $ng ) ) ) {
			return false;
		}
	}
	foreach ( (array) $p['must'] as $any ) {
		$hit = false;
		foreach ( (array) $any as $w ) {
			if ( false !== strpos( $name, bh_norm( $w ) ) ) {
				$hit = true;
				break;
			}
		}
		if ( ! $hit ) {
			return false;
		}
	}
	return true;
}

/** ポイントを差し引いた実質の目安(1ポイント=1円、通常の還元率だけ。キャンペーンの上乗せは含まない) */
function bh_effective( array $it ) {
	return (int) round( $it['price'] * ( 1 - $it['point'] / 100 ) );
}

/**
 * 1商品ぶんの出品を集めて、その日の最安値などを出す。
 *
 * @return array{n: int, lo: int, eff: int, med: int, offers: array}|WP_Error|null 当てはまる出品がなければ null
 */
function bh_fetch_product( array $p ) {
	$body = bh_api(
		array(
			'keyword'  => $p['kw'],
			'minPrice' => (int) $p['min'],
			'maxPrice' => (int) $p['max'],
			'sort'     => '+itemPrice',
		)
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$offers = array();
	foreach ( bh_parse_items( $body ) as $it ) {
		if ( $it['price'] > 0 && bh_item_matches( $p, $it ) ) {
			$it['eff'] = bh_effective( $it );
			$offers[ '' !== $it['code'] ? $it['code'] : md5( $it['url'] ) ] = $it;
		}
	}
	if ( ! $offers ) {
		return null;
	}
	$offers = array_values( $offers );
	usort( $offers, fn( $a, $b ) => $a['price'] <=> $b['price'] );
	$prices = array_column( $offers, 'price' );
	$effs   = array_column( $offers, 'eff' );
	return array(
		'n'      => count( $offers ),
		'lo'     => $prices[0],
		'eff'    => min( $effs ),
		'med'    => $prices[ intdiv( count( $prices ), 2 ) ],
		'offers' => array_slice( $offers, 0, 10 ),
	);
}

/* ==================================================================
 * 記録(1商品1日1行)
 * ================================================================== */

function bh_table() {
	global $wpdb;
	return $wpdb->prefix . 'bh_prices';
}

function bh_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = bh_table();
	dbDelta(
		"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product varchar(80) NOT NULL,
			d date NOT NULL,
			n smallint(5) unsigned NOT NULL DEFAULT 0,
			lo int(10) unsigned NOT NULL DEFAULT 0,
			eff int(10) unsigned NOT NULL DEFAULT 0,
			med int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY product_d (product,d),
			KEY d (d)
		) {$wpdb->get_charset_collate()};"
	);
	update_option( 'bh_db_version', BH_DB_VERSION );
}

function bh_schedule() {
	if ( ! wp_next_scheduled( BH_CRON_HOOK ) ) {
		$ts = ( new DateTimeImmutable( 'tomorrow 06:07', wp_timezone() ) )->getTimestamp();
		wp_schedule_event( $ts, 'daily', BH_CRON_HOOK );
	}
}

add_action( BH_CRON_HOOK, 'bh_run' );
add_action( BH_MORE_HOOK, 'bh_run' );

/**
 * 今日まだ取得していない商品を順に取得する(1回40秒まで。残りは1分後の続きに回す)
 *
 * @return array{done: int, left: int, errors: array<string, string>}
 */
function bh_run( $budget = 40 ) {
	if ( get_transient( 'bh_running' ) ) {
		return array( 'done' => 0, 'left' => -1, 'errors' => array( 'lock' => 'ほかの取得が実行中です' ) );
	}
	set_transient( 'bh_running', 1, 120 );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( (int) $budget + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$start  = microtime( true );
	$today  = wp_date( 'Y-m-d' );
	$status = (array) get_option( 'bh_status', array() );
	if ( ( $status['date'] ?? '' ) !== $today ) {
		$status = array( 'date' => $today, 'done' => array(), 'errors' => array() );
	}
	$done = 0;
	$left = 0;
	foreach ( bh_products() as $slug => $p ) {
		if ( isset( $status['done'][ $slug ] ) ) {
			continue;
		}
		if ( microtime( true ) - $start > $budget ) {
			++$left;
			continue;
		}
		$st = bh_fetch_product( $p );
		if ( is_wp_error( $st ) ) {
			$status['errors'][ $slug ] = $st->get_error_message();
			if ( 'bh_api_429' === $st->get_error_code() ) {
				$left = 1;
				break;
			}
			if ( in_array( $st->get_error_code(), array( 'bh_not_configured', 'bh_api_401', 'bh_api_403' ), true ) ) {
				$left = -1;
				break;
			}
			$status['done'][ $slug ] = 'error';
			continue;
		}
		$status['done'][ $slug ] = $st ? $st['n'] : 0;
		unset( $status['errors'][ $slug ] );
		if ( $st ) {
			bh_save_day( $slug, $today, $st );
		}
		++$done;
	}
	$status['at'] = time();
	update_option( 'bh_status', $status, false );
	delete_transient( 'bh_running' );
	if ( $left > 0 && ! wp_next_scheduled( BH_MORE_HOOK ) ) {
		wp_schedule_single_event( time() + 60, BH_MORE_HOOK );
	}
	if ( 0 === $left ) {
		delete_transient( 'bh_summary' );
	}
	return array( 'done' => $done, 'left' => $left, 'errors' => $status['errors'] );
}

function bh_save_day( $slug, $date, array $st ) {
	global $wpdb;
	$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		bh_table(),
		array(
			'product' => $slug,
			'd'       => $date,
			'n'       => $st['n'],
			'lo'      => $st['lo'],
			'eff'     => $st['eff'],
			'med'     => $st['med'],
		)
	);
	update_option( 'bh_o_' . $slug, array( 'date' => $date, 'offers' => $st['offers'] ), false );
}

/** @return array<int, array{d: string, n: int, lo: int, eff: int, med: int}> 古い順 */
function bh_history( $slug, $days = 400 ) {
	global $wpdb;
	static $cache = array();
	if ( isset( $cache[ $slug ] ) ) {
		return $cache[ $slug ];
	}
	$since = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT d, n, lo, eff, med FROM ' . bh_table() . ' WHERE product = %s AND d >= %s ORDER BY d ASC', $slug, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB
	foreach ( $rows as &$r ) {
		foreach ( array( 'n', 'lo', 'eff', 'med' ) as $f ) {
			$r[ $f ] = (int) $r[ $f ];
		}
	}
	return $cache[ $slug ] = $rows;
}

function bh_offers( $slug ) {
	return (array) get_option( 'bh_o_' . $slug, array() );
}

/** 1mL(1g)あたりの値段 */
function bh_unit_price( array $p, $yen ) {
	return $p['size'] > 0 ? $yen / $p['size'] : 0;
}

/**
 * 全商品の最新の最安値と、値下がりの判定(一覧・値下がりページ・トップ用)
 *
 * 値下がり: 今日の最安値が、前の7日間の最安値の中央値より3%以上安い
 * 記録上の最安: 記録が14日分以上あり、今日の最安値がこれまでで一番安い
 *
 * @return array<string, array{last: array|null, days: int, ref: int|null, drop: float|null, low: bool}>
 */
function bh_summary() {
	$cached = get_transient( 'bh_summary' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out = array();
	foreach ( bh_products() as $slug => $p ) {
		$h    = bh_history( $slug );
		$last = $h ? end( $h ) : null;
		$ref  = null;
		$drop = null;
		$low  = false;
		if ( count( $h ) >= 3 ) {
			$prev = array_column( array_slice( $h, -8, 7 ), 'lo' );
			sort( $prev );
			$ref  = $prev[ intdiv( count( $prev ), 2 ) ];
			$drop = $ref > 0 ? round( ( $ref - $last['lo'] ) / $ref * 100, 1 ) : null;
			if ( null !== $drop && $drop < 3 ) {
				$drop = null;
			}
			$low = count( $h ) >= 14 && $last['lo'] <= min( array_column( array_slice( $h, 0, -1 ), 'lo' ) );
		}
		$out[ $slug ] = array(
			'last' => $last,
			'days' => count( $h ),
			'ref'  => $ref,
			'drop' => $drop,
			'low'  => $low,
		);
	}
	set_transient( 'bh_summary', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

/** 今日値下がりした商品(下げ幅の大きい順) */
function bh_drops() {
	$rows = array_filter( bh_summary(), fn( $s ) => null !== $s['drop'] && $s['last'] && $s['last']['d'] === wp_date( 'Y-m-d' ) );
	uasort( $rows, fn( $a, $b ) => $b['drop'] <=> $a['drop'] );
	return $rows;
}

/** 1,234 → 「1,234円」 */
function bh_yen( $yen ) {
	return number_format( (int) $yen ) . '円';
}
