<?php
/**
 * 設定 → 美容品の価格比較(APIの設定・取得の状況・今すぐ取得・TikTok用の文章)
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_options_page( '美容品の価格比較', '美容品の価格比較', 'manage_options', 'beauty-hikaku', 'bh_admin_page' );
	}
);

add_action(
	'admin_post_bh_save',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません' );
		}
		check_admin_referer( 'bh_save' );
		$old = (array) get_option( 'bh_settings', array() );
		$in  = wp_unslash( $_POST );
		$key = trim( sanitize_text_field( (string) ( $in['access_key'] ?? '' ) ) );
		update_option(
			'bh_settings',
			array(
				'app_id'     => trim( sanitize_text_field( (string) ( $in['app_id'] ?? '' ) ) ),
				'access_key' => '' === $key ? (string) ( $old['access_key'] ?? '' ) : $key,
				'aff_id'     => trim( sanitize_text_field( (string) ( $in['aff_id'] ?? '' ) ) ),
			),
			false
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=beauty-hikaku&saved=1' ) );
		exit;
	}
);

add_action(
	'admin_post_bh_job',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません' );
		}
		check_admin_referer( 'bh_job' );
		$job = sanitize_key( (string) ( $_POST['job'] ?? '' ) );
		$msg = '';
		if ( 'run' === $job ) {
			delete_transient( 'bh_running' );
			$r   = bh_run( 25 );
			$msg = $r['done'] . '商品を取得しました。' . ( $r['left'] > 0 ? '残り' . $r['left'] . '商品は1分後から自動で続けます(もう一度押しても続けられます)。' : '' ) . ( $r['errors'] ? 'エラー: ' . implode( ' / ', array_unique( $r['errors'] ) ) : '' );
		} elseif ( 'test' === $job ) {
			$p   = bh_products()[ array_key_first( bh_products() ) ];
			$st  = bh_fetch_product( $p );
			$msg = is_wp_error( $st ) ? '接続できませんでした: ' . $st->get_error_message() : '接続できました。' . bh_label( $p ) . ' → ' . ( $st ? $st['n'] . '件、最安値 ' . bh_yen( $st['lo'] ) : '当てはまる出品がありませんでした' );
		}
		set_transient( 'bh_admin_msg', $msg, 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=beauty-hikaku' ) );
		exit;
	}
);

/**
 * TikTok用の文章(今日の値下がり)。
 * 画面に出す文字(1枚ずつ)と、投稿の説明文。効果・効能は書かない(薬機法)。
 *
 * @return array{slides: string, caption: string}|null 値下がりがなければ null
 */
function bh_tiktok_text( $limit = 5 ) {
	$drops = array_slice( bh_drops(), 0, $limit, true );
	if ( ! $drops ) {
		return null;
	}
	$md     = wp_date( 'n/j' );
	$slides = array( $md . ' 今日値下がりした' . "\n" . '人気コスメ' . count( $drops ) . '選' );
	$lines  = array();
	$i      = 0;
	foreach ( $drops as $slug => $s ) {
		++$i;
		$p        = bh_product( $slug );
		$slides[] = $i . '. ' . $p['brand'] . "\n" . $p['name'] . "\n" . bh_yen( $s['last']['lo'] ) . '(' . number_format( $s['drop'], 1 ) . '%↓)';
		$lines[]  = $i . '. ' . bh_label( $p ) . ' ' . bh_yen( $s['last']['lo'] ) . '(前の7日間より' . number_format( $s['drop'], 1 ) . '%安い)';
	}
	$slides[] = '価格の推移と' . "\n" . 'お店ごとの最安値は' . "\n" . 'プロフィールのリンクから';
	$caption  = $md . '時点で楽天市場の最安値が下がった人気コスメです。' . "\n" . implode( "\n", $lines ) . "\n" . '※価格は変わることがあります。購入前にお店のページでご確認ください。' . "\n" . '#PR #コスメ #スキンケア #値下げ情報 #楽天';
	return array(
		'slides'  => implode( "\n\n", $slides ),
		'caption' => $caption,
	);
}

function bh_copy_box_html( $id, $title, $text, $rows ) {
	return '<div class="bh-copy" style="margin:12px 0"><p><strong>' . esc_html( $title ) . '</strong> <button type="button" class="button bh-copy-btn" data-target="' . esc_attr( $id ) . '">コピー</button> <span class="bh-copied" style="color:#008a20"></span></p><textarea id="' . esc_attr( $id ) . '" rows="' . (int) $rows . '" class="large-text" readonly>' . esc_textarea( $text ) . '</textarea></div>';
}

function bh_admin_page() {
	$s      = bh_settings();
	$raw    = (array) get_option( 'bh_settings', array() );
	$status = (array) get_option( 'bh_status', array() );
	$msg    = get_transient( 'bh_admin_msg' );
	delete_transient( 'bh_admin_msg' );
	?>
	<div class="wrap">
		<h1>美容品の価格比較</h1>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success"><p>保存しました。</p></div>
		<?php endif; ?>
		<?php if ( $msg ) : ?>
			<div class="notice notice-info"><p><?php echo esc_html( $msg ); ?></p></div>
		<?php endif; ?>

		<h2>TikTok用の文章(今日の値下がり)</h2>
		<?php $tt = bh_tiktok_text(); ?>
		<?php if ( $tt ) : ?>
			<p>画面に出す文字は、空行で区切った1かたまりが1枚です。商品の画像は楽天の商品ページから使わず、自分で撮った写真か文字だけの画面にしてください(画像の権利のため)。</p>
			<?php echo bh_copy_box_html( 'bh-tt-slides', '画面に出す文字', $tt['slides'], 12 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo bh_copy_box_html( 'bh-tt-caption', '投稿の説明文', $tt['caption'], 9 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php else : ?>
			<p>今日は値下がりした商品がありません(記録が3日分たまると判定を始めます)。</p>
		<?php endif; ?>
		<script>
		document.querySelectorAll('.bh-copy-btn').forEach(function (b) {
			b.addEventListener('click', function () {
				var t = document.getElementById(b.dataset.target), done = b.parentNode.querySelector('.bh-copied');
				var ok = function () { done.textContent = 'コピーしました'; setTimeout(function () { done.textContent = ''; }, 2000); };
				if (navigator.clipboard) { navigator.clipboard.writeText(t.value).then(ok, function () { t.select(); document.execCommand('copy'); ok(); }); }
				else { t.select(); document.execCommand('copy'); ok(); }
			});
		});
		</script>

		<h2>楽天ウェブサービスの設定</h2>
		<p>楽天ウェブサービスでアプリを登録すると発行される「アプリID」と「アクセスキー」を入れてください。アフィリエイトIDが空のときは、「設定 → 一般」の楽天アフィリエイトIDを使います。</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bh_save' ); ?>
			<input type="hidden" name="action" value="bh_save">
			<table class="form-table">
				<tr><th><label for="bh-app">アプリID(applicationId)</label></th><td><input id="bh-app" name="app_id" class="regular-text" value="<?php echo esc_attr( $s['app_id'] ); ?>" autocomplete="off"></td></tr>
				<tr><th><label for="bh-key">アクセスキー(accessKey)</label></th><td><input id="bh-key" name="access_key" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $s['access_key'] ? '設定済み(変えるときだけ入力)' : ''; ?>"></td></tr>
				<tr><th><label for="bh-aff">アフィリエイトID(任意)</label></th><td><input id="bh-aff" name="aff_id" class="regular-text" value="<?php echo esc_attr( (string) ( $raw['aff_id'] ?? '' ) ); ?>" autocomplete="off" placeholder="<?php echo $s['aff_id'] ? '空欄 =「設定 → 一般」のIDを使用中' : ''; ?>"></td></tr>
			</table>
			<?php submit_button( '保存' ); ?>
		</form>

		<h2>取得の状況</h2>
		<p>毎朝6時台に全<?php echo count( bh_products() ); ?>商品を自動で取得します。</p>
		<?php if ( $status ) : ?>
			<p>最後の取得: <?php echo esc_html( $status['date'] ?? '' ); ?> / 取得済み <?php echo count( (array) ( $status['done'] ?? array() ) ); ?> / <?php echo count( bh_products() ); ?> 商品</p>
			<?php if ( ! empty( $status['errors'] ) ) : ?>
				<ul>
					<?php foreach ( (array) $status['errors'] as $k => $e ) : ?>
						<li><?php echo esc_html( $k . ': ' . $e ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:640px">
				<thead><tr><th>商品</th><th>今日の件数</th><th>記録日数</th></tr></thead>
				<tbody>
				<?php $sum = bh_summary(); ?>
				<?php foreach ( bh_products() as $k => $p ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( bh_product_url( $p ) ); ?>" target="_blank"><?php echo esc_html( bh_label( $p ) ); ?></a></td>
						<td><?php echo esc_html( (string) ( $status['done'][ $k ] ?? '未取得' ) ); ?></td>
						<td><?php echo (int) ( $sum[ $k ]['days'] ?? 0 ); ?>日</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
			<?php wp_nonce_field( 'bh_job' ); ?>
			<input type="hidden" name="action" value="bh_job">
			<button class="button" name="job" value="test">接続を確かめる(1商品だけ取得、記録はしない)</button>
			<button class="button button-primary" name="job" value="run">今すぐ取得する</button>
		</form>
	</div>
	<?php
}
