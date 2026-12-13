<?php
/**
 * ホーム画面に追加(PWA)と、プッシュ通知
 *
 * - /manifest.webmanifest と /kt-sw.js(サービスワーカー)をこのプラグインが返す
 * - 通知は Web Push(VAPID)。中身(タイトル・本文・URL)は送らず、通知が届いたらサービスワーカーが
 *   /wp-json/kyotei/v1/push/latest を読んで表示する(暗号化のライブラリが要らない形)
 * - 送る通知: 仮想資金チャレンジの3レースの、締切の約15分前(1日3回まで)
 * - 登録できる送り先は、主なブラウザの通知サーバー(Google・Mozilla・Apple・Microsoft)だけ
 */

defined( 'ABSPATH' ) || exit;

function kt_push_table() {
	global $wpdb;
	return $wpdb->prefix . 'kt_push';
}

function kt_push_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = kt_push_table();
	dbDelta(
		"CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  hash char(40) NOT NULL,
  endpoint text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY hash (hash)
) {$wpdb->get_charset_collate()};"
	);
}
add_action( 'kt_installed', 'kt_push_install' );

/** サイトのパス(WordPressをサブフォルダに置いた場合にも合わせる) */
function kt_pwa_base() {
	return rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . '/';
}

/* ---------------- マニフェスト・サービスワーカー ---------------- */

add_action(
	'init',
	function () {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = kt_pwa_base();
		if ( $base . 'manifest.webmanifest' === $path ) {
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			header( 'Cache-Control: public, max-age=86400' );
			$icon = plugins_url( 'assets/', KT_PLUGIN_FILE );
			echo wp_json_encode(
				array(
					'name'             => get_bloginfo( 'name' ) . '|今日の競艇予想',
					'short_name'       => get_bloginfo( 'name' ),
					'description'      => '今日の競艇全レースのデータ予想と的中実績',
					'start_url'        => $base . '?source=pwa',
					'scope'            => $base,
					'display'          => 'standalone',
					'background_color' => '#ffffff',
					'theme_color'      => '#0b3d91',
					'lang'             => 'ja',
					'icons'            => array(
						array( 'src' => $icon . 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => $icon . 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
						array( 'src' => $icon . 'icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
					),
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			exit;
		}
		if ( $base . 'kt-sw.js' === $path ) {
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Cache-Control: no-cache' );
			header( 'Service-Worker-Allowed: ' . $base );
			$latest = esc_url_raw( rest_url( 'kyotei/v1/push/latest' ) );
			$icon   = esc_url_raw( plugins_url( 'assets/icon-192.png', KT_PLUGIN_FILE ) );
			echo "/* 競艇解析 サービスワーカー(通知のみ。ページは保存しない) */\n";
			echo "self.addEventListener('install',function(){self.skipWaiting();});\n";
			echo "self.addEventListener('activate',function(e){e.waitUntil(self.clients.claim());});\n";
			echo "self.addEventListener('push',function(e){e.waitUntil(fetch(" . wp_json_encode( $latest ) . ",{cache:'no-store'}).then(function(r){return r.json();}).then(function(m){return self.registration.showNotification(m.title,{body:m.body,icon:" . wp_json_encode( $icon ) . ",tag:m.tag,data:{url:m.url}});}).catch(function(){return self.registration.showNotification('競艇解析',{body:'新しいお知らせがあります',icon:" . wp_json_encode( $icon ) . "});}));});\n";
			echo "self.addEventListener('notificationclick',function(e){e.notification.close();var u=(e.notification.data&&e.notification.data.url)||" . wp_json_encode( home_url( '/' ) ) . ";e.waitUntil(self.clients.openWindow(u));});\n";
			exit;
		}
	},
	1
);

add_action(
	'wp_head',
	function () {
		$icon = plugins_url( 'assets/', KT_PLUGIN_FILE );
		echo '<link rel="manifest" href="' . esc_url( kt_pwa_base() . 'manifest.webmanifest' ) . '">' . "\n";
		echo '<meta name="theme-color" content="#0b3d91">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( $icon . 'apple-touch-icon.png' ) . '">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_script( 'kyotei-pwa', plugins_url( 'assets/pwa.js', KT_PLUGIN_FILE ), array(), KT_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'kyotei-pwa',
			'ktPwa',
			array(
				'sw'   => kt_pwa_base() . 'kt-sw.js',
				'base' => kt_pwa_base(),
				'key'  => kt_vapid()['public'],
				'api'  => esc_url_raw( rest_url( 'kyotei/v1/push' ) ),
			)
		);
	}
);

/** 通知の申し込みボタン(チャレンジのページ・トップに置く) */
function kt_push_box_html() {
	return '<div class="kt-push-box"><p><b>締切前に通知でお知らせ</b>仮想資金チャレンジの3レースの締切の約15分前に、スマホ・パソコンに通知します(1日3回まで)。</p>'
		. '<button type="button" class="kt-push-btn" hidden>通知を受け取る</button>'
		. '<p class="kt-push-msg" aria-live="polite"></p>'
		. '<p class="kt-note">iPhoneは、Safariの共有ボタンから「ホーム画面に追加」をして、ホーム画面から開いたときに通知を受け取れます。</p></div>';
}

/* ---------------- VAPID(通知サーバーに送り主を示す鍵) ---------------- */

function kt_b64url( $bin ) {
	return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/** @return array{private: string, public: string} public は base64url(65バイトの公開鍵) */
function kt_vapid() {
	$k = get_option( 'kt_vapid' );
	if ( is_array( $k ) && ! empty( $k['private'] ) && ! empty( $k['public'] ) ) {
		return $k;
	}
	$res = openssl_pkey_new( array( 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC ) );
	if ( ! $res ) {
		return array( 'private' => '', 'public' => '' );
	}
	openssl_pkey_export( $res, $pem );
	$det = openssl_pkey_get_details( $res );
	$pub = "\x04" . str_pad( $det['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $det['ec']['y'], 32, "\0", STR_PAD_LEFT );
	$k   = array( 'private' => $pem, 'public' => kt_b64url( $pub ) );
	update_option( 'kt_vapid', $k, false );
	return $k;
}

/** DER の ECDSA 署名を、JWT 用の r||s(64バイト)に */
function kt_der_to_raw( $der ) {
	$off = 2;
	if ( 0x81 === ord( $der[1] ) ) {
		$off = 3;
	}
	$out = '';
	for ( $i = 0; $i < 2; $i++ ) {
		$len  = ord( $der[ $off + 1 ] );
		$int  = substr( $der, $off + 2, $len );
		$int  = ltrim( $int, "\0" );
		$out .= str_pad( $int, 32, "\0", STR_PAD_LEFT );
		$off += 2 + $len;
	}
	return $out;
}

/** 通知サーバー(aud)ごとの JWT */
function kt_vapid_jwt( $aud ) {
	$k    = kt_vapid();
	$head = kt_b64url( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
	$body = kt_b64url( wp_json_encode( array( 'aud' => $aud, 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => home_url( '/' ) ), JSON_UNESCAPED_SLASHES ) );
	$sig  = '';
	openssl_sign( $head . '.' . $body, $sig, $k['private'], OPENSSL_ALGO_SHA256 );
	return $head . '.' . $body . '.' . kt_b64url( kt_der_to_raw( $sig ) );
}

/** 登録してよい送り先(主なブラウザの通知サーバー) */
function kt_push_endpoint_ok( $url ) {
	$p = wp_parse_url( (string) $url );
	if ( empty( $p['scheme'] ) || 'https' !== $p['scheme'] || empty( $p['host'] ) || strlen( (string) $url ) > 1000 ) {
		return false;
	}
	foreach ( array( 'fcm.googleapis.com', 'push.services.mozilla.com', 'web.push.apple.com', 'notify.windows.com' ) as $h ) {
		if ( $p['host'] === $h || str_ends_with( $p['host'], '.' . $h ) ) {
			return true;
		}
	}
	return false;
}

/* ---------------- 申し込み・解除・最新の通知 ---------------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'kyotei/v1',
			'/push',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => function ( WP_REST_Request $req ) {
						global $wpdb;
						$ep = (string) $req->get_param( 'endpoint' );
						if ( ! kt_push_endpoint_ok( $ep ) ) {
							return new WP_Error( 'kt_push', 'この通知の送り先には対応していません。', array( 'status' => 400 ) );
						}
						$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
						$lim = 'kt_push_rl_' . md5( $ip );
						$cnt = (int) get_transient( $lim );
						if ( $cnt >= 10 ) {
							return new WP_Error( 'kt_push', 'しばらくしてからお試しください。', array( 'status' => 429 ) );
						}
						set_transient( $lim, $cnt + 1, HOUR_IN_SECONDS );
						if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . kt_push_table() ) >= 50000 ) { // phpcs:ignore WordPress.DB
							return new WP_Error( 'kt_push', '受付を休止しています。', array( 'status' => 503 ) );
						}
						$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . kt_push_table() . ' (hash, endpoint, created_at) VALUES (%s, %s, %s)', sha1( $ep ), $ep, current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB
						return array( 'ok' => true );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => '__return_true',
					'callback'            => function ( WP_REST_Request $req ) {
						global $wpdb;
						$wpdb->delete( kt_push_table(), array( 'hash' => sha1( (string) $req->get_param( 'endpoint' ) ) ) );
						return array( 'ok' => true );
					},
				),
			)
		);
		register_rest_route(
			'kyotei/v1',
			'/push/latest',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					$m = get_option( 'kt_push_latest' );
					$r = rest_ensure_response( is_array( $m ) ? $m : array( 'title' => get_bloginfo( 'name' ), 'body' => '今日の競艇予想を見る', 'url' => home_url( '/' ), 'tag' => 'kt' ) );
					$r->header( 'Cache-Control', 'no-store' );
					return $r;
				},
			)
		);
	}
);

/* ---------------- 送信 ---------------- */

/**
 * 全員に通知を送る(中身は kt_push_latest に置き、通知サーバーには空で送る)
 * @return array{sent: int, removed: int, failed: int}
 */
function kt_push_send( $title, $body, $url, $tag = 'kt' ) {
	global $wpdb;
	update_option( 'kt_push_latest', array( 'title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag, 'time' => time() ), false );
	$k = kt_vapid();
	if ( ! $k['private'] ) {
		return array( 'sent' => 0, 'removed' => 0, 'failed' => 0 );
	}
	$out  = array( 'sent' => 0, 'removed' => 0, 'failed' => 0 );
	$jwts = array();
	$rows = (array) $wpdb->get_results( 'SELECT id, endpoint FROM ' . kt_push_table() . ' ORDER BY id LIMIT 2000', ARRAY_A ); // phpcs:ignore WordPress.DB
	foreach ( $rows as $row ) {
		$p   = wp_parse_url( $row['endpoint'] );
		$aud = $p['scheme'] . '://' . $p['host'];
		if ( ! isset( $jwts[ $aud ] ) ) {
			$jwts[ $aud ] = kt_vapid_jwt( $aud );
		}
		$res  = wp_remote_post(
			$row['endpoint'],
			array(
				'timeout' => 5,
				'headers' => array(
					'TTL'           => '900',
					'Urgency'       => 'high',
					'Authorization' => 'vapid t=' . $jwts[ $aud ] . ', k=' . $k['public'],
				),
				'body'    => '',
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			$wpdb->delete( kt_push_table(), array( 'id' => (int) $row['id'] ) ); // 解除された送り先
			++$out['removed'];
		} elseif ( $code >= 200 && $code < 300 ) {
			++$out['sent'];
		} else {
			++$out['failed'];
		}
	}
	return $out;
}

/** チャレンジのレースの締切の約15分前に通知(5分ごとの予定で確認) */
function kt_push_due() {
	if ( ! function_exists( 'kt_challenge_get' ) ) {
		return;
	}
	$ymd = kt_today()->format( 'Ymd' );
	$c   = kt_challenge_get();
	$day = $c['days'][ $ymd ] ?? null;
	if ( ! $day ) {
		return;
	}
	$sent = (array) get_option( 'kt_push_sent', array() );
	$vn   = kt_venues();
	foreach ( $day['keys'] as $key ) {
		if ( isset( $sent[ $key ] ) ) {
			continue;
		}
		$r = kt_challenge_race( $key );
		if ( ! $r ) {
			continue;
		}
		$left = kt_deadline_ts( $r ) - time();
		if ( $left > 20 * MINUTE_IN_SECONDS || $left < 3 * MINUTE_IN_SECONDS ) {
			continue;
		}
		$sent[ $key ] = time();
		update_option( 'kt_push_sent', array_slice( $sent, -60, null, true ), false );
		$pd  = ! empty( $r['pred2'] ) ? $r['pred2'] : $r['pred'];
		$res = kt_push_send(
			'まもなく締切 ' . $vn[ $r['jcd'] ] . (int) $r['rno'] . 'R(' . $r['program']['deadline'] . ')',
			'チャレンジのレース。本命◎' . (int) $r['pred']['order'][0] . '号艇 / 買い目 ' . implode( ' ', $r['pred']['bets'] ) . ( ! empty( $r['pred2'] ) ? '(直前予想の◎は' . (int) $pd['order'][0] . '号艇)' : '' ),
			kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] ),
			'kt-' . $key
		);
		kt_log( '通知 ' . $vn[ $r['jcd'] ] . (int) $r['rno'] . 'R', $res['sent'] );
	}
}
add_action( 'kt_cron_prerace', 'kt_push_due', 20 );
