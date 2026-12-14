<?php
/**
 * 設定 → ブランド相場(APIの設定・取得の状況・今すぐ取得)
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_options_page( 'ブランド相場', 'ブランド相場', 'manage_options', 'brand-souba', 'bs_admin_page' );
	}
);

add_action(
	'admin_post_bs_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません' );
		}
		check_admin_referer( 'bs_save' );
		$old = bs_settings();
		$in  = wp_unslash( $_POST );
		$key = trim( sanitize_text_field( (string) ( $in['access_key'] ?? '' ) ) );
		update_option(
			'bs_settings',
			array(
				'app_id'     => trim( sanitize_text_field( (string) ( $in['app_id'] ?? '' ) ) ),
				// 空欄のまま保存したときは、前のアクセスキーを残す(画面には表示しないため)
				'access_key' => '' === $key ? $old['access_key'] : $key,
				'aff_id'     => trim( sanitize_text_field( (string) ( $in['aff_id'] ?? '' ) ) ),
				'pages'      => max( 1, min( 5, (int) ( $in['pages'] ?? 2 ) ) ),
			),
			false
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=brand-souba&saved=1' ) );
		exit;
	}
);

add_action(
	'admin_post_bs_job',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません' );
		}
		check_admin_referer( 'bs_job' );
		$job = sanitize_key( (string) ( $_POST['job'] ?? '' ) );
		$msg = '';
		if ( 'run' === $job ) {
			delete_transient( 'bs_running' );
			$r   = bs_run( 25 );
			$msg = $r['done'] . 'モデルを取得しました。' . ( $r['left'] > 0 ? '残り' . $r['left'] . 'モデルは1分後から自動で続けます(もう一度押しても続けられます)。' : '' ) . ( $r['errors'] ? 'エラー: ' . implode( ' / ', array_unique( $r['errors'] ) ) : '' );
		} elseif ( 'test' === $job ) {
			$m  = bs_models()[ array_key_first( bs_models() ) ];
			$st = bs_fetch_model( $m );
			$msg = is_wp_error( $st ) ? '接続できませんでした: ' . $st->get_error_message() : '接続できました。' . bs_model_label( $m ) . ' → ' . ( $st ? $st['n'] . '件、中央値 ' . bs_yen( $st['med'] ) : '当てはまる出品が3件未満でした' );
		}
		set_transient( 'bs_admin_msg', $msg, 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=brand-souba' ) );
		exit;
	}
);

function bs_admin_page() {
	$s      = bs_settings();
	$status = (array) get_option( 'bs_status', array() );
	$msg    = get_transient( 'bs_admin_msg' );
	delete_transient( 'bs_admin_msg' );
	?>
	<div class="wrap">
		<h1>ブランド相場</h1>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success"><p>保存しました。</p></div>
		<?php endif; ?>
		<?php if ( $msg ) : ?>
			<div class="notice notice-info"><p><?php echo esc_html( $msg ); ?></p></div>
		<?php endif; ?>

		<h2>楽天ウェブサービスの設定</h2>
		<p>楽天ウェブサービスでアプリを登録すると発行される「アプリID」と「アクセスキー」を入れてください。アフィリエイトIDは任意です(入れると、出品へのリンクが楽天アフィリエイトのリンクになります)。</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bs_save' ); ?>
			<input type="hidden" name="action" value="bs_save">
			<table class="form-table">
				<tr><th><label for="bs-app">アプリID(applicationId)</label></th><td><input id="bs-app" name="app_id" class="regular-text" value="<?php echo esc_attr( $s['app_id'] ); ?>" autocomplete="off"></td></tr>
				<tr><th><label for="bs-key">アクセスキー(accessKey)</label></th><td><input id="bs-key" name="access_key" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $s['access_key'] ? '設定済み(変えるときだけ入力)' : ''; ?>"></td></tr>
				<tr><th><label for="bs-aff">アフィリエイトID(affiliateId)</label></th><td><input id="bs-aff" name="aff_id" class="regular-text" value="<?php echo esc_attr( $s['aff_id'] ); ?>" autocomplete="off"></td></tr>
				<tr><th><label for="bs-pages">1モデルあたりの取得ページ数</label></th><td><input id="bs-pages" name="pages" type="number" min="1" max="5" value="<?php echo (int) $s['pages']; ?>"> ページ(1ページ30件。多いほど正確になりますが、取得に時間がかかります)</td></tr>
			</table>
			<?php submit_button( '保存' ); ?>
		</form>

		<h2>取得の状況</h2>
		<p>毎朝5時台に全<?php echo count( bs_models() ); ?>モデルを自動で取得します(1秒に1回の制限があるため、数分に分けて取得します)。</p>
		<?php if ( $status ) : ?>
			<p>最後の取得: <?php echo esc_html( $status['date'] ?? '' ); ?>(<?php echo isset( $status['at'] ) ? esc_html( wp_date( 'H:i', (int) $status['at'] ) ) : ''; ?>) / 取得済み <?php echo count( (array) ( $status['done'] ?? array() ) ); ?> / <?php echo count( bs_models() ); ?> モデル</p>
			<?php if ( ! empty( $status['errors'] ) ) : ?>
				<ul>
					<?php foreach ( (array) $status['errors'] as $k => $e ) : ?>
						<li><?php echo esc_html( $k . ': ' . $e ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:640px">
				<thead><tr><th>モデル</th><th>今日の件数</th><th>記録日数</th></tr></thead>
				<tbody>
				<?php $sum = bs_summary(); ?>
				<?php foreach ( bs_models() as $k => $m ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( bs_model_url( $m ) ); ?>" target="_blank"><?php echo esc_html( bs_model_label( $m ) ); ?></a></td>
						<td><?php echo esc_html( (string) ( $status['done'][ $k ] ?? '未取得' ) ); ?></td>
						<td><?php echo (int) ( $sum[ $k ]['days'] ?? 0 ); ?>日</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
			<?php wp_nonce_field( 'bs_job' ); ?>
			<input type="hidden" name="action" value="bs_job">
			<button class="button" name="job" value="test">接続を確かめる(1モデルだけ取得、記録はしない)</button>
			<button class="button button-primary" name="job" value="run">今すぐ取得する</button>
		</form>
	</div>
	<?php
}
