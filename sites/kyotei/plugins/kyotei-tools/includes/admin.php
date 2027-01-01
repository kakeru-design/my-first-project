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
function kt_sns_text( $ymd = '' ) {
	$ymd = $ymd ?: kt_today()->format( 'Ymd' );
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
	$lines = array( 'おはようございます、競艇解析のミナモです。', kt_date_label( $ymd ) . 'の注目はこの3レース' );
	foreach ( array_slice( $all, 0, 3 ) as $r ) {
		$lines[] = '・' . kt_venues()[ $r['jcd'] ] . $r['rno'] . 'R(' . $r['program']['deadline'] . ')◎' . $r['pred']['order'][0] . '号艇 ' . round( 100 * $r['pred']['conf'] ) . '%';
	}
	$lines[] = '外れも含めた成績はこちら👇';
	$lines[] = home_url( '/' );
	$lines[] = '#競艇 #ボートレース';
	return implode( "\n", $lines );
}

/**
 * 1万円チャレンジの宣伝文(X・Threads)
 * @param string $kind 'today'(今日の3レース)/ 'result'(最後に結果が出そろった日の収支)
 */
function kt_challenge_sns_text( $kind ) {
	$c = kt_challenge_get();
	if ( ! $c['days'] ) {
		return '';
	}
	$s    = kt_challenge_summary( $c );
	$keys = array_map( 'strval', array_keys( $c['days'] ) ); // 日付のキーは数値になるので文字列にそろえる
	$url  = home_url( '/challenge/' );
	$diff = fn( $v ) => ( $v >= 0 ? '+' : '−' ) . number_format( abs( $v ) ) . '円';
	$foot = array( '※仮想資金です。舟券の購入は20歳以上・無理のない範囲で', '#競艇 #ボートレース' );
	if ( 'today' === $kind ) {
		$ymd = kt_today()->format( 'Ymd' );
		if ( ! isset( $c['days'][ $ymd ] ) ) {
			return '';
		}
		$n     = array_search( $ymd, $keys, true ) + 1;
		$lines = array( '【競艇 1万円チャレンジ ' . $n . '日目】', '残高' . number_format( $s['balance'] ) . '円(' . $diff( $s['balance'] - KT_CH_BUDGET ) . ')', '', '今日の3レース' );
		foreach ( $c['days'][ $ymd ]['keys'] as $key ) {
			$r = kt_challenge_race( $key );
			if ( $r ) {
				$lines[] = '・' . kt_venues()[ $r['jcd'] ] . $r['rno'] . 'R ' . $r['program']['deadline'] . ' ◎' . $r['pred']['order'][0] . '号艇';
			}
		}
		$lines[] = '外れも全部公開👇';
		$lines[] = $url;
		return implode( "\n", array_merge( $lines, $foot ) );
	}
	// 結果: 結果が出そろった最後の日
	foreach ( array_reverse( $s['days'] ) as $d ) {
		if ( $d['pending'] || ! $d['races'] ) {
			continue;
		}
		$hits  = count( array_filter( $d['races'], fn( $x ) => $x['hit'] ) );
		$n     = array_search( (string) $d['ymd'], $keys, true ) + 1;
		$lines = array( '【1万円チャレンジ ' . $n . '日目の結果】', kt_date_label( $d['ymd'] ) . ' 的中' . $hits . '/' . count( $d['races'] ), '収支' . $diff( $d['ret'] - $d['cost'] ) . '→残高' . number_format( $d['balance'] ) . '円' );
		foreach ( $d['races'] as $x ) {
			if ( $x['hit'] && $x['r'] ) {
				$lines[] = '🎯' . kt_venues()[ $x['r']['jcd'] ] . $x['r']['rno'] . 'R ' . number_format( $x['ret'] ) . '円';
			}
		}
		$lines[] = '通算回収率' . kt_pct( $s['ret'], $s['cost'] ) . '(' . $s['races'] . 'レース)';
		$lines[] = '毎日の記録👇';
		$lines[] = $url;
		return implode( "\n", array_merge( $lines, $foot ) );
	}
	return '';
}

/** コピーボタンつきの文章欄。$x が true なら X の文字数(半角1・全角2・URL23、上限280)を出す */
function kt_copy_box_html( $id, $title, $text, $rows = 9, $x = false, $empty = '' ) {
	$out = '<h2>' . esc_html( $title ) . '</h2>';
	if ( '' === trim( $text ) ) {
		return $out . '<p>' . esc_html( $empty ?: 'まだありません。' ) . '</p>';
	}
	$out .= '<textarea id="' . esc_attr( $id ) . '" readonly rows="' . (int) $rows . '" class="large-text kt-copy-src"' . ( $x ? ' data-x="1"' : '' ) . '>' . esc_textarea( $text ) . '</textarea>';
	return $out . '<p><button type="button" class="button button-primary kt-copy" data-target="' . esc_attr( $id ) . '">コピー</button> <span class="kt-copy-msg" aria-live="polite"></span>' . ( $x ? ' <span class="kt-x-count"></span>' : '' ) . '</p>';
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
		<?php echo kt_member_admin_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		echo '<p>投稿文は、公式キャラクター「水瀬ミナモ」の口調です(設定: docs/kyotei/character.md)。アイコン用の画像は plugins/kyotei-tools/assets/chara/ にあります。</p>';
		echo kt_copy_box_html( 'kt-sns', '今日の注目レース(朝に投稿)', kt_sns_text(), 9, true, '今日の番組表がまだ取り込まれていません。' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo kt_copy_box_html( 'kt-sns-report', '昨日の結果報告(朝に投稿・外れも含む)', kt_sns_report_text(), 11, true, '昨日の結果がまだ取り込まれていません(毎朝7時ごろに取り込みます)。' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo kt_copy_box_html( 'kt-ch-today', '1万円チャレンジの宣伝文(今日の3レース・朝に投稿)', kt_challenge_sns_text( 'today' ), 12, true, '今日のチャレンジのレースがまだ決まっていません(前日21時か、今日の朝7時半ごろに決まります)。' ); // phpcs:ignore
		echo kt_copy_box_html( 'kt-ch-result', '1万円チャレンジの宣伝文(結果・夜か翌朝に投稿)', kt_challenge_sns_text( 'result' ), 12, true, 'まだ結果が出そろった日がありません。' ); // phpcs:ignore
		?>
		<script>
		(function () {
			function xlen(t) {
				var n = 0;
				t = t.replace(/https?:\/\/\S+/g, function () { n += 23; return ''; });
				for (var ch of t) { n += /[\u0000-\u10FF\u2000-\u200D\u2010-\u201F\u2032-\u2037]/.test(ch) ? 1 : 2; }
				return n;
			}
			document.querySelectorAll('.kt-copy-src[data-x]').forEach(function (ta) {
				var el = ta.parentNode.querySelector('#' + ta.id + ' ~ p .kt-x-count') || ta.nextElementSibling.querySelector('.kt-x-count');
				var n = xlen(ta.value);
				el.textContent = 'Xの文字数: ' + n + ' / 280' + (n > 280 ? '(長すぎます。少し削ってください)' : '');
				el.style.color = n > 280 ? '#d63638' : '#666';
			});
			document.addEventListener('click', function (e) {
				var b = e.target.closest('.kt-copy');
				if (!b) return;
				var ta = document.getElementById(b.dataset.target);
				var msg = b.parentNode.querySelector('.kt-copy-msg');
				function done(ok) { msg.textContent = ok ? 'コピーしました' : 'コピーできませんでした。文章を選んでコピーしてください'; setTimeout(function () { msg.textContent = ''; }, 2500); }
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(ta.value).then(function () { done(true); }, function () { ta.select(); done(document.execCommand('copy')); });
				} else {
					ta.select();
					done(document.execCommand('copy'));
				}
			});
		})();
		</script>
		<h2>取り込みの記録</h2>
		<table class="widefat striped"><thead><tr><th>日時</th><th>内容</th><th>結果</th></tr></thead><tbody>
		<?php foreach ( $log as $l ) : ?>
			<tr><td><?php echo esc_html( $l['time'] ); ?></td><td><?php echo esc_html( $l['what'] ); ?></td><td><?php echo esc_html( $l['msg'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	</div>
	<?php
}
