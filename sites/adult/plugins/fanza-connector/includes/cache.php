<?php
/**
 * 表示の速さと安全のための設定
 *
 * - http:// で来たアクセスを https:// へ転送する(同じページが2つの住所で見られないように)
 * - ページキャッシュ(LiteSpeed Cache プラグイン)を入れたとき:
 *   作品の価格やランキングは1日1回(朝5時)更新なので、ページの保存は1時間までにし、
 *   毎朝の価格の記録が終わったら保存したページを全部消して作り直させる。
 *   年齢確認・マイリスト・ガチャ・言語切り替え・閲覧数はブラウザ側(JSとREST)で動くので、ページを保存しても問題ない。
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'template_redirect',
	function () {
		if ( is_ssl() || ( defined( 'WP_CLI' ) && WP_CLI ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return;
		}
		$host = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
		if ( ! in_array( $host, array( 'fanz-pick.com', 'www.fanz-pick.com' ), true ) ) {
			return; // 手元の確認用サイトなどでは何もしない
		}
		wp_safe_redirect( 'https://fanz-pick.com' . ( $_SERVER['REQUEST_URI'] ?? '/' ), 301 );
		exit;
	},
	0
);

// LiteSpeed Cache: ページの保存は1時間まで
add_action(
	'template_redirect',
	function () {
		if ( ! is_admin() && ! is_user_logged_in() ) {
			do_action( 'litespeed_control_set_ttl', HOUR_IN_SECONDS );
		}
	},
	99
);

// 毎朝の価格の記録のあと、保存したページを全部消す(新しい価格で作り直させる)
add_action( FZ_PT_CRON_HOOK, fn() => do_action( 'litespeed_purge_all' ), 99 );

// このプラグインのREST(ガチャなど)は毎回ちがう結果を返すので、ページキャッシュに保存させない
add_filter(
	'rest_post_dispatch',
	function ( $res, $server, $req ) {
		if ( 0 === strpos( (string) $req->get_route(), '/fanza/v1/' ) ) {
			do_action( 'litespeed_control_set_nocache', 'fanza-connector: random result' );
			if ( $res instanceof WP_REST_Response ) {
				$res->header( 'Cache-Control', 'no-store, max-age=0' );
				$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			}
		}
		return $res;
	},
	10,
	3
);
