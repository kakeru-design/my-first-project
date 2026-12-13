<?php
/**
 * 管理画面: 競艇解析(取り込みの手動実行・状況・SNS投稿文)
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_menu_page( '競艇解析', '競艇解析', 'manage_options', 'kyotei-tools', 'kt_render_admin', 'dashicons-chart-line', 3 );
	}
);

add_action(
	'admin_post_kt_run',
	function () {
		check_admin_referer( 'kt_run' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません。' );
		}
		@set_time_limit( 300 ); // phpcs:ignore
		$today = kt_today();
		$job   = sanitize_key( $_POST['job'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		switch ( $job ) {
			case 'program_today':
				kt_log( '今日の番組表(手動)', kt_import_program( $today ) );
				break;
			case 'program_tomorrow':
				kt_log( '明日の番組表(手動)', kt_import_program( $today->modify( '+1 day' ) ) );
				break;
			case 'results_today':
				kt_log( '今日の結果・終わった場(手動)', kt_import_results( $today ) );
				kt_log( '今日の結果・開催中の場(手動)', kt_import_results_pages( $today, 200 ) );
				break;
			case 'results_yesterday':
				kt_log( '前日の結果(手動)', kt_import_results( $today->modify( '-1 day' ) ) );
				break;
			case 'racers':
				kt_log( '選手ページの集計(手動)', kt_racers_rebuild() );
				break;
			case 'eyecatch':
				delete_option( 'kt_eyecatch_done' );
				kt_log( '記事のアイキャッチ(設定した数)', kt_eyecatch_apply() );
				break;
			case 'push_test':
				$res = kt_push_send( 'テスト通知', '競艇解析の通知のテストです。', home_url( '/challenge/' ), 'kt-test' );
				kt_log( 'テスト通知(送れた数)', $res['sent'] );
				break;
			case 'backfill':
				// 過去7日分(レース場の傾向を作るため。的中実績には入れない)
				for ( $i = 7; $i >= 1; $i-- ) {
					$d = $today->modify( "-{$i} day" );
					kt_log( $d->format( 'n/j' ) . 'の番組表(過去分)', kt_import_program( $d, true ) );
					kt_log( $d->format( 'n/j' ) . 'の結果(過去分)', kt_import_results( $d ) );
				}
				break;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=kyotei-tools&done=1' ) );
		exit;
	}
);

/** X・Threads用の「今日の注目レース」投稿文 */
function kt_sns_text() {
	$ymd = kt_today()->format( 'Ymd' );
	$day = kt_get_day( $ymd );
	if ( ! $day ) {
		return '';
	}
	$all = array();
	foreach ( $day as $races ) {
		foreach ( $races as $r ) {
			$all[] = $r;
		}
	}
	usort( $all, fn( $a, $b ) => $b['pred']['conf'] <=> $a['pred']['conf'] );
	$lines = array( kt_date_label( $ymd ) . 'のデータ注目レース' );
	foreach ( array_slice( $all, 0, 3 ) as $r ) {
		$lines[] = '・' . kt_venues()[ $r['jcd'] ] . $r['rno'] . 'R(' . $r['program']['deadline'] . ')◎' . $r['pred']['order'][0] . '号艇 ' . round( 100 * $r['pred']['conf'] ) . '%';
	}
	$lines[] = '';
	$lines[] = '全レースの予想と的中実績はこちら';
	$lines[] = home_url( '/' );
	$lines[] = '#競艇 #ボートレース #競艇予想';
	return implode( "\n", $lines );
}

function kt_render_admin() {
	$log = array_reverse( (array) get_option( 'kt_log', array() ) );
	?>
	<div class="wrap">
		<h1>競艇解析</h1>
		<?php if ( isset( $_GET['done'] ) ) : // phpcs:ignore ?>
			<div class="notice notice-success"><p>実行しました。下の「取り込みの記録」で結果を確認してください。</p></div>
		<?php endif; ?>
		<p>毎日自動で、7:30に今日の番組表、21:00に明日の番組表、23:40に今日の結果、7:00に前日の結果を取り込みます(日本時間)。<br>
		アクセスが少ないと自動の実行が遅れることがあります。その場合は、サーバーの「Cron設定」で wp-cron.php を定期的に呼び出す設定をしてください。</p>
		<h2>手動で取り込む</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'kt_run' ); ?>
			<input type="hidden" name="action" value="kt_run">
			<p>
				<button class="button button-primary" name="job" value="program_today">今日の番組表を取り込む</button>
				<button class="button" name="job" value="results_today">今日の結果を取り込む</button>
				<button class="button" name="job" value="program_tomorrow">明日の番組表を取り込む</button>
				<button class="button" name="job" value="results_yesterday">前日の結果を取り込む</button>
			</p>
			<p><button class="button" name="job" value="backfill">過去7日分を取り込む(最初の1回だけ)</button><br>
			<small>レース場の傾向の集計用です。過去分の予想は「的中実績」には入りません(あとから計算した予想を実績に混ぜないため)。少し時間がかかります。</small></p>
			<p><button class="button" name="job" value="racers">選手ページの集計を今すぐ作る</button>
			<button class="button" name="job" value="push_test">テスト通知を送る</button>
			<button class="button" name="job" value="eyecatch">記事のアイキャッチを今すぐ設定する</button><br>
			<small>過去90日分のレースは、15分ごとに1日ずつ自動で取り込みます(いま <?php echo esc_html( get_option( 'kt_history_cursor', '' ) ? get_option( 'kt_history_cursor' ) . 'まで' : '開始前' ); ?>)。終わると選手ページの集計を自動で作り直します。
			通知の登録数: <?php global $wpdb; echo (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . kt_push_table() ); // phpcs:ignore WordPress.DB ?>件</small></p>
		</form>
		<?php echo kt_note_admin_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<h2>今日のSNS投稿文(X・Threads)</h2>
		<textarea readonly rows="9" class="large-text" onclick="this.select()"><?php echo esc_textarea( kt_sns_text() ); ?></textarea>
		<h2>取り込みの記録</h2>
		<table class="widefat striped"><thead><tr><th>日時</th><th>内容</th><th>結果</th></tr></thead><tbody>
		<?php foreach ( $log as $l ) : ?>
			<tr><td><?php echo esc_html( $l['time'] ); ?></td><td><?php echo esc_html( $l['what'] ); ?></td><td><?php echo esc_html( $l['msg'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	</div>
	<?php
}
