<?php
/**
 * 楽天市場の商品検索APIから出品価格を取り、モデルごとの相場(中央値など)を出す
 *
 * 必要な設定(設定 → ブランド相場):
 *   アプリID(applicationId)とアクセスキー(accessKey) … 楽天ウェブサービスでアプリを登録すると発行される
 *   アフィリエイトID(affiliateId)                     … 任意。入れると商品リンクが楽天アフィリエイトのリンクになる
 */

defined( 'ABSPATH' ) || exit;

function bs_settings() {
	$s = wp_parse_args(
		(array) get_option( 'bs_settings', array() ),
		array(
			'app_id'     => '',
			'access_key' => '',
			'aff_id'     => '',
			'pages'      => 2,
		)
	);
	// アフィリエイトIDが空なら、Affiliate Toolkit の「楽天アフィリエイトID」を使う
	if ( '' === $s['aff_id'] ) {
		$s['aff_id'] = (string) get_option( 'atk_rakuten_id', '' );
	}
	return $s;
}

function bs_is_configured() {
	$s = bs_settings();
	return '' !== $s['app_id'] && '' !== $s['access_key'];
}

/**
 * 商品検索APIを1回呼ぶ。
 *
 * @return array|WP_Error APIの応答(連想配列)
 */
function bs_api( array $params ) {
	$pre = apply_filters( 'pre_bs_api', null, $params ); // テスト用
	if ( null !== $pre ) {
		return $pre;
	}
	$s = bs_settings();
	if ( ! bs_is_configured() ) {
		return new WP_Error( 'bs_not_configured', 'アプリIDとアクセスキーが未設定です' );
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
		add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $params ) ), BS_API_URL ),
		array(
			'timeout' => 20,
			// アプリ登録で「許可するWebサイト」を設定したときのため、サイトのURLを送る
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
		return new WP_Error( 'bs_api_' . $code, 'APIエラー(' . $code . ')' . ( $msg ? ': ' . $msg : '' ) );
	}
	return $body;
}

/**
 * APIの応答から商品を取り出して、必要な項目だけにする(formatVersion 1・2 のどちらにも対応)
 *
 * @return array<int, array{code: string, name: string, price: int, url: string, img: string, shop: string}>
 */
function bs_parse_items( array $body ) {
	$out = array();
	foreach ( (array) ( $body['Items'] ?? $body['items'] ?? array() ) as $row ) {
		$it = isset( $row['Item'] ) ? $row['Item'] : $row;
		if ( ! is_array( $it ) || empty( $it['itemName'] ) ) {
			continue;
		}
		$img  = '';
		$imgs = (array) ( $it['mediumImageUrls'] ?? array() );
		if ( $imgs ) {
			$img = is_array( $imgs[0] ) ? (string) ( $imgs[0]['imageUrl'] ?? '' ) : (string) $imgs[0];
		}
		$out[] = array(
			'code'  => (string) ( $it['itemCode'] ?? '' ),
			'name'  => (string) $it['itemName'],
			'price' => (int) ( $it['itemPrice'] ?? 0 ),
			'url'   => (string) ( ! empty( $it['affiliateUrl'] ) ? $it['affiliateUrl'] : ( $it['itemUrl'] ?? '' ) ),
			'img'   => preg_replace( '/\?_ex=\d+x\d+$/', '?_ex=300x300', $img ),
			'shop'  => (string) ( $it['shopName'] ?? '' ),
		);
	}
	return $out;
}

/** 商品がこのモデルに当てはまるか(名前と価格で判定) */
function bs_item_matches( array $m, array $item ) {
	if ( $item['price'] < (int) $m['min'] || $item['price'] > (int) $m['max'] ) {
		return false;
	}
	$name = bs_norm( $item['name'] );
	foreach ( array_merge( bs_common_ng(), (array) $m['ng'] ) as $ng ) {
		if ( '' !== $ng && false !== strpos( $name, bs_norm( $ng ) ) ) {
			return false;
		}
	}
	foreach ( (array) $m['must'] as $any ) {
		$hit = false;
		foreach ( (array) $any as $w ) {
			if ( false !== strpos( $name, bs_norm( $w ) ) ) {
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

/**
 * 状態のランク(ブランド店の表記: N・S・SA・A・AB・B・BC・C)を4つの区分にまとめる
 *
 * @return string new(新品・未使用)| mint(新品同様・S)| good(A・AB)| used(B以下)| ''(不明)
 */
function bs_item_rank( $name ) {
	$n = mb_convert_kana( (string) $name, 'asKV', 'UTF-8' );
	if ( preg_match( '/新品同様|未使用に近い|極美品/u', $n ) ) {
		return 'mint';
	}
	if ( preg_match( '/新品|未使用|新古品/u', $n ) ) {
		return 'new';
	}
	if ( preg_match( '/(?<![A-Za-z])(SA|S|AB|A|BC|B|C|N)\s*ランク|ランク\s*(?::|：)?\s*(SA|S|AB|A|BC|B|C|N)(?![A-Za-z])|\[(SA|S|AB|A|BC|B|C|N)\]/u', $n, $mm ) ) {
		$r = strtoupper( (string) ( $mm[1] ?: ( $mm[2] ?? '' ) ?: ( $mm[3] ?? '' ) ) );
		return array( 'N' => 'new', 'S' => 'mint', 'SA' => 'mint', 'A' => 'good', 'AB' => 'good', 'B' => 'used', 'BC' => 'used', 'C' => 'used' )[ $r ] ?? '';
	}
	if ( preg_match( '/美品/u', $n ) ) {
		return 'good';
	}
	return '';
}

function bs_rank_labels() {
	return array(
		'new'  => '新品・未使用',
		'mint' => '新品同様・Sランク',
		'good' => '美品・Aランク',
		'used' => '使用感あり・Bランク以下',
	);
}

/** 並べた数値の分位点(線形補間) */
function bs_quantile( array $sorted, $q ) {
	$n = count( $sorted );
	if ( ! $n ) {
		return 0;
	}
	$pos = ( $n - 1 ) * $q;
	$lo  = (int) floor( $pos );
	$hi  = (int) ceil( $pos );
	return (int) round( $sorted[ $lo ] + ( $sorted[ $hi ] - $sorted[ $lo ] ) * ( $pos - $lo ) );
}

/**
 * 当てはまる商品から、その日の相場を出す。
 * 8件以上あるときは、極端に高い・安い出品(四分位範囲の1.5倍より外)を外してから計算する。
 *
 * @return array{n: int, med: int, p25: int, p75: int, lo: int, ranks: array<string, array{n: int, med: int}>, items: array}|null
 */
function bs_stats( array $items ) {
	if ( count( $items ) < 3 ) {
		return null;
	}
	usort( $items, fn( $a, $b ) => $a['price'] <=> $b['price'] );
	$prices = array_column( $items, 'price' );
	if ( count( $prices ) >= 8 ) {
		$q1    = bs_quantile( $prices, 0.25 );
		$q3    = bs_quantile( $prices, 0.75 );
		$iqr   = $q3 - $q1;
		$items = array_values( array_filter( $items, fn( $it ) => $it['price'] >= $q1 - 1.5 * $iqr && $it['price'] <= $q3 + 1.5 * $iqr ) );
		$prices = array_column( $items, 'price' );
	}
	$ranks = array();
	foreach ( array_keys( bs_rank_labels() ) as $rk ) {
		$p = array_column( array_filter( $items, fn( $it ) => $rk === $it['rank'] ), 'price' );
		if ( count( $p ) >= 2 ) {
			$ranks[ $rk ] = array( 'n' => count( $p ), 'med' => bs_quantile( array_values( $p ), 0.5 ) );
		}
	}
	return array(
		'n'     => count( $prices ),
		'med'   => bs_quantile( $prices, 0.5 ),
		'p25'   => bs_quantile( $prices, 0.25 ),
		'p75'   => bs_quantile( $prices, 0.75 ),
		'lo'    => $prices[0],
		'ranks' => $ranks,
		'items' => $items,
	);
}

/**
 * 1モデルぶんの出品を集めて相場を出す。
 *
 * @return array|WP_Error|null bs_stats() の結果。当てはまる出品が少なければ null
 */
function bs_fetch_model( array $m ) {
	$pages = max( 1, min( 5, (int) bs_settings()['pages'] ) );
	$all   = array();
	for ( $p = 1; $p <= $pages; $p++ ) {
		$body = bs_api(
			array(
				'keyword'   => $m['kw'],
				'minPrice'  => (int) $m['min'],
				'maxPrice'  => (int) $m['max'],
				'page'      => $p,
			)
		);
		if ( is_wp_error( $body ) ) {
			return $all ? bs_stats( array_values( $all ) ) : $body;
		}
		foreach ( bs_parse_items( $body ) as $it ) {
			if ( $it['price'] > 0 && bs_item_matches( $m, $it ) ) {
				$it['rank'] = bs_item_rank( $it['name'] );
				$all[ '' !== $it['code'] ? $it['code'] : md5( $it['url'] ) ] = $it;
			}
		}
		if ( $p >= (int) ( $body['pageCount'] ?? 1 ) ) {
			break;
		}
	}
	return bs_stats( array_values( $all ) );
}
