<?php
/**
 * みんなの本命(ログイン不要・1タップの投票)
 *
 * - 締切前のレースで「1着だと思う艇」を1つ選ぶと、みんなの票の割合が見られる。
 * - 自由に書き込める欄は作らない(荒らし・誹謗中傷の見回りが要らないように)。
 * - 票は日ごとに1つのオプション(kt_mv_YYYYMMDD、自動読み込みなし)へ保存。
 *   同じ端末からは同じレースに1票(端末側で記録)。サーバー側でもIPごとに回数を制限する。
 * - 結果が出たら「みんなの本命は何着だったか」とデータ予想の本命を並べて見せる。
 */

defined( 'ABSPATH' ) || exit;

function kt_mv_key( $ymd ) {
	return 'kt_mv_' . preg_replace( '/[^0-9]/', '', (string) $ymd );
}

/** レースの票(艇番 1〜6 => 票数) */
function kt_mv_counts( array $r ) {
	$all = get_option( kt_mv_key( $r['ymd'] ), array() );
	$c   = $all[ kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] ) ] ?? array();
	$out = array();
	for ( $b = 1; $b <= 6; $b++ ) {
		$out[ $b ] = (int) ( $c[ $b ] ?? 0 );
	}
	return $out;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'kyotei/v1',
			'/mv',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'args'                => array( 'race' => array( 'required' => true ) ),
					'callback'            => function ( WP_REST_Request $req ) {
						$r = kt_mv_race( (string) $req->get_param( 'race' ) );
						if ( ! $r ) {
							return new WP_Error( 'kt_mv', 'レースが見つかりません。', array( 'status' => 404 ) );
						}
						$res = rest_ensure_response( array( 'counts' => kt_mv_counts( $r ), 'open' => kt_deadline_ts( $r ) > time() ) );
						$res->header( 'Cache-Control', 'no-store' );
						return $res;
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'args'                => array(
						'race' => array( 'required' => true ),
						'boat' => array( 'required' => true, 'type' => 'integer', 'minimum' => 1, 'maximum' => 6 ),
					),
					'callback'            => function ( WP_REST_Request $req ) {
						$r = kt_mv_race( (string) $req->get_param( 'race' ) );
						if ( ! $r ) {
							return new WP_Error( 'kt_mv', 'レースが見つかりません。', array( 'status' => 404 ) );
						}
						if ( kt_deadline_ts( $r ) <= time() ) {
							return new WP_Error( 'kt_mv', '締切を過ぎたため投票は終わりました。', array( 'status' => 409 ) );
						}
						$key = kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] );
						$ip  = preg_replace( '/[^0-9a-f:.]/i', '', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
						// 同じIPから同じレースへは3票まで(家族・同じ回線を考えて少し余裕を持たせる)、1時間に60票まで
						$k1 = 'kt_mv_' . md5( $ip . '|' . $key );
						$k2 = 'kt_mvh_' . md5( $ip );
						$n1 = (int) get_transient( $k1 );
						$n2 = (int) get_transient( $k2 );
						if ( $n1 >= 3 || $n2 >= 60 ) {
							return new WP_Error( 'kt_mv', 'この回線からの投票が多いため、受け付けられませんでした。', array( 'status' => 429 ) );
						}
						set_transient( $k1, $n1 + 1, DAY_IN_SECONDS );
						set_transient( $k2, $n2 + 1, HOUR_IN_SECONDS );
						$opt = kt_mv_key( $r['ymd'] );
						$all = get_option( $opt, array() );
						$all = is_array( $all ) ? $all : array();
						$b   = (int) $req->get_param( 'boat' );
						$all[ $key ][ $b ] = (int) ( $all[ $key ][ $b ] ?? 0 ) + 1;
						update_option( $opt, $all, false );
						return array( 'counts' => kt_mv_counts( $r ), 'open' => true );
					},
				),
			)
		);
	}
);

/** "YYYYMMDD-JJ-R" からレースを読む */
function kt_mv_race( $key ) {
	if ( ! preg_match( '/^(\d{8})-(\d{2})-(\d{1,2})$/', $key, $m ) ) {
		return null;
	}
	return kt_get_race( $m[1], $m[2], (int) $m[3] );
}

/** 3日より前の票は消す(結果の比較を見せるのは当日〜数日なので) */
add_action(
	'kt_daily_cleanup',
	function () {
		global $wpdb;
		$keep = array();
		for ( $i = 0; $i <= 3; $i++ ) {
			$keep[] = kt_mv_key( kt_today()->modify( "-{$i} day" )->format( 'Ymd' ) );
		}
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'kt_mv_' ) . '2%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $names as $n ) {
			if ( ! in_array( $n, $keep, true ) ) {
				delete_option( $n );
			}
		}
	}
);
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'kt_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'kt_daily_cleanup' );
		}
	}
);

/** レースページの「みんなの本命」 */
function kt_mv_html( array $r ) {
	$counts = kt_mv_counts( $r );
	$total  = array_sum( $counts );
	$open   = kt_deadline_ts( $r ) > time();
	if ( ! $open && ! $total ) {
		return ''; // 締切後で票がないなら出さない
	}
	$key  = kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] );
	$p    = $r['program'];
	$out  = '<section class="kt-section kt-mv" data-race="' . esc_attr( $key ) . '" data-api="' . esc_url( rest_url( 'kyotei/v1/mv' ) ) . '" data-open="' . ( $open ? '1' : '0' ) . '">';
	$out .= '<h2 class="kt-h2">みんなの本命<small>1着だと思う艇に1票</small></h2>';
	$out .= '<div class="kt-mv-grid">';
	for ( $b = 1; $b <= 6; $b++ ) {
		$pct  = $total ? round( 100 * $counts[ $b ] / $total ) : 0;
		$out .= '<button type="button" class="kt-mv-btn" data-boat="' . $b . '"' . ( $open ? '' : ' disabled' ) . '>'
			. kt_boat_html( $b ) . '<span class="kt-mv-name">' . esc_html( $p['entries'][ $b ]['name'] ?? '' ) . '</span>'
			. '<span class="kt-mv-bar"><i style="width:' . (int) $pct . '%"></i></span><span class="kt-mv-pct">' . ( $total ? (int) $pct . '%' : '' ) . '</span></button>';
	}
	$out .= '</div><p class="kt-mv-total">' . ( $total ? '投票 ' . (int) $total . '票' : ( $open ? 'まだ投票がありません。最初の1票をどうぞ。' : '' ) ) . '</p>';

	// 結果との比較
	if ( $r['result'] && $total ) {
		$places = function_exists( 'kt_result_places' ) ? kt_result_places( $r['result'] ) : array();
		$top    = array_keys( $counts, max( $counts ), true );
		$crowd  = (int) $top[0];
		$data   = (int) ( kt_shown_pred( $r )['order'][0] ?? 0 );
		$place  = fn( $b ) => isset( $places[ $b ] ) && is_numeric( $places[ $b ] ) ? (int) $places[ $b ] . '着' : '着外';
		$out   .= '<p class="kt-mv-vs"><span>みんなの本命 ' . kt_boat_html( $crowd ) . ' <b>' . esc_html( $place( $crowd ) ) . '</b></span><span>データの本命 ' . kt_boat_html( $data ) . ' <b>' . esc_html( $place( $data ) ) . '</b></span></p>';
	}
	$out .= '<p class="kt-note">投票はログイン不要・無料で、舟券の購入とは関係ありません。1つの端末から1レース1票です。票の割合は訪れた方の予想で、当サイトのデータ予想とは別のものです。</p></section>';
	if ( $open ) {
		$out .= '<script>(function(){var s=document.currentScript.previousElementSibling;if(!s||!s.classList.contains("kt-mv"))return;var race=s.dataset.race,api=s.dataset.api,ls="kt_mv_"+race,mine=null;try{mine=localStorage.getItem(ls);}catch(e){}'
			. 'function draw(c){var t=0,k;for(k in c)t+=c[k];s.querySelectorAll(".kt-mv-btn").forEach(function(b){var n=c[b.dataset.boat]||0,p=t?Math.round(100*n/t):0;b.querySelector("i").style.width=p+"%";b.querySelector(".kt-mv-pct").textContent=t?p+"%":"";b.classList.toggle("is-mine",mine===b.dataset.boat);if(mine)b.disabled=true;});s.querySelector(".kt-mv-total").textContent=t?"投票 "+t+"票"+(mine?"(あなたの票: "+mine+"号艇)":""):"まだ投票がありません。最初の1票をどうぞ。";s.classList.toggle("is-voted",!!mine);}'
			. 'fetch(api+"?race="+encodeURIComponent(race),{cache:"no-store"}).then(function(r){return r.json();}).then(function(j){if(j.counts)draw(j.counts);}).catch(function(){});'
			. 's.addEventListener("click",function(e){var b=e.target.closest(".kt-mv-btn");if(!b||mine)return;mine=b.dataset.boat;try{localStorage.setItem(ls,mine);}catch(e){}s.querySelectorAll(".kt-mv-btn").forEach(function(x){x.disabled=true;});'
			. 'fetch(api,{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({race:race,boat:+mine})}).then(function(r){return r.json();}).then(function(j){if(j.counts)draw(j.counts);else{s.querySelector(".kt-mv-total").textContent=j.message||"投票できませんでした。";}}).catch(function(){s.querySelector(".kt-mv-total").textContent="通信できませんでした。";});});})();</script>';
	}
	return $out;
}
