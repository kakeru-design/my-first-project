<?php
/**
 * 会員コード(noteのメンバーシップ等で毎月配る合言葉)で、直前予想の期待値を見せる
 *
 * - 初期設定はオフ。オフの間は今までどおり全部を誰でも見られる。
 * - オンにすると、直前予想の「買い目・オッズ・期待値」の表と、トップの期待値の候補は
 *   コードを入れた人だけに見える(無料で見せるレース番号は設定で決める)。
 *   朝の予想・出走表・展示・結果・的中実績は、オンでも全部公開のまま。
 *   結果が出たレースと過去の日の期待値は、答え合わせのため誰でも見られる。
 * - コードはクッキーにそのまま残さず、HMAC(サイトの秘密鍵で作る署名)を保存する。
 *   コードを変えると、前のコードで入った人は自動で見られなくなる。
 */

defined( 'ABSPATH' ) || exit;

const KT_MEMBER_COOKIE = 'kt_member';

function kt_member_opts() {
	$o = get_option( 'kt_member', array() );
	return ( is_array( $o ) ? $o : array() ) + array(
		'on'   => 0,
		'code' => '',
		'url'  => '',
		'free' => '6',
	);
}

/** 会員だけの表示がオンか(コードが空ならオフ扱い) */
function kt_member_gate_on() {
	$o = kt_member_opts();
	return ! empty( $o['on'] ) && '' !== $o['code'];
}

function kt_member_sig( $code ) {
	return hash_hmac( 'sha256', 'kt-member|' . $code, wp_salt( 'auth' ) );
}

/** いま見ている人が会員か(オフなら全員true) */
function kt_is_member() {
	if ( ! kt_member_gate_on() || current_user_can( 'manage_options' ) ) {
		return true;
	}
	$c = isset( $_COOKIE[ KT_MEMBER_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ KT_MEMBER_COOKIE ] ) ) : '';
	return '' !== $c && hash_equals( kt_member_sig( kt_member_opts()['code'] ), $c );
}

/** 無料で見せるレース番号 */
function kt_member_free_rnos() {
	return array_filter( array_map( 'intval', preg_split( '/[^0-9]+/', (string) kt_member_opts()['free'] ) ) );
}

/** このレースの期待値を見せてよいか(結果が出たレースは答え合わせのため誰でも見られる) */
function kt_member_can_see( array $r ) {
	return ! empty( $r['result'] ) || kt_is_member() || in_array( (int) $r['rno'], kt_member_free_rnos(), true );
}

function kt_member_url() {
	return home_url( '/member/' );
}

/** 会員でない人に出す案内 */
function kt_member_lock_html( $what = '直前の買い目・オッズ・期待値' ) {
	$o    = kt_member_opts();
	$free = kt_member_free_rnos();
	return '<div class="kt-lock"><p class="kt-lock-title">🔒 ' . esc_html( $what ) . 'は会員向けです</p>'
		. '<p>会員コードを入れると見られます。' . ( $free ? esc_html( implode( '・', array_map( fn( $n ) => $n . 'R', $free ) ) ) . 'はどなたでも見られます。' : '' ) . '朝の予想・展示・結果・的中実績は、すべて無料で公開しています。</p>'
		. '<p class="kt-lock-btns"><a class="kt-btn" href="' . esc_url( add_query_arg( 'back', rawurlencode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ), kt_member_url() ) ) . '">会員コードを入れる</a>'
		. ( $o['url'] ? '<a class="kt-btn is-sub" href="' . esc_url( $o['url'] ) . '" target="_blank" rel="noopener">コードの受け取り方(note)</a>' : '' ) . '</p></div>';
}

// ===== /member/ ページ =====
add_action(
	'init',
	function () {
		add_rewrite_rule( '^member/?$', 'index.php?kt_view=member', 'top' );
	},
	9
);
add_filter( 'kt_view_resolve', fn( $x, $view ) => 'member' === $view ? array( 'view' => 'member' ) : $x, 10, 2 );
add_filter( 'kt_view_url', fn( $u, $v ) => 'member' === $v['view'] ? kt_member_url() : $u, 10, 2 );
add_filter(
	'kt_view_meta',
	fn( $m, $v ) => 'member' === $v['view'] ? array(
		'title'   => '会員コードの入力|競艇解析',
		'desc'    => '競艇解析の会員コードを入力するページです。',
		'crumb'   => array( array( '', '会員コード' ) ),
		'noindex' => true,
	) : $m,
	10,
	2
);
add_filter( 'kt_view_html', fn( $h, $v ) => 'member' === $v['view'] ? kt_member_page_html() : $h, 10, 2 );

/** 戻り先(サイト内のパスだけ) */
function kt_member_back() {
	$b = isset( $_REQUEST['back'] ) ? rawurldecode( sanitize_text_field( wp_unslash( $_REQUEST['back'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return ( '' !== $b && '/' === $b[0] && '/' !== ( $b[1] ?? '' ) ) ? $b : '/';
}

function kt_member_page_html() {
	$o   = kt_member_opts();
	$msg = sanitize_key( $_GET['m'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$out = '<article class="kt-member"><h1 class="kt-title">会員コードの入力</h1>';
	if ( ! kt_member_gate_on() ) {
		return $out . '<p>いまは、すべての予想をどなたでも見られます。会員コードは必要ありません。</p><p class="kt-more"><a href="' . esc_url( home_url( '/' ) ) . '">今日の予想を見る ›</a></p></article>';
	}
	$notes = array(
		'ok'   => array( 'is-ok', '会員コードを確認しました。この端末では、直前予想の期待値まで見られます。' ),
		'ng'   => array( 'is-ng', '会員コードが違います。最新のコード(毎月変わります)をご確認ください。' ),
		'wait' => array( 'is-ng', '入力が続いたため、しばらく入力できません。10分ほどおいてからお試しください。' ),
	);
	if ( isset( $notes[ $msg ] ) ) {
		$out .= '<p class="kt-member-msg ' . $notes[ $msg ][0] . '">' . esc_html( $notes[ $msg ][1] ) . '</p>';
	}
	if ( kt_is_member() && 'ok' !== $msg ) {
		$out .= '<p class="kt-member-msg is-ok">この端末は会員コードを確認済みです。</p>';
	}
	$back = kt_member_back();
	$out .= '<form class="kt-member-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="kt_member_login"><input type="hidden" name="back" value="' . esc_attr( rawurlencode( $back ) ) . '">'
		. '<label for="kt-mcode">会員コード</label><div><input id="kt-mcode" name="code" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" required maxlength="64"><button class="kt-btn" type="submit">確認する</button></div></form>';
	$out .= '<ul class="kt-member-points"><li>会員コードを入れると、直前予想の<b>買い目・オッズ・期待値</b>と、トップの<b>期待値の高い買い目</b>が見られます。</li>'
		. '<li>朝の予想・出走表・展示・結果・的中実績は、会員でなくても全部見られます。</li>'
		. '<li>コードは毎月変わります。確認した端末(ブラウザ)ごとに、次にコードが変わるまで有効です。</li>'
		. '<li>期待値はデータからの推定で、的中や利益を保証するものではありません。舟券の購入は20歳以上の方に限られます。</li></ul>';
	if ( $o['url'] ) {
		$out .= '<p class="kt-more"><a href="' . esc_url( $o['url'] ) . '" target="_blank" rel="noopener">会員コードの受け取り方(note) ›</a></p>';
	}
	return $out . '<p class="kt-more"><a href="' . esc_url( home_url( $back ) ) . '">元のページに戻る ›</a></p></article>';
}

/** コードの確認(ログインしていない人も使うので nopriv も登録。入力の回数をIPごとに制限) */
function kt_member_login() {
	$back = kt_member_back();
	$ip   = preg_replace( '/[^0-9a-f:.]/i', '', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$key  = 'kt_mtry_' . md5( $ip );
	$n    = (int) get_transient( $key );
	$to   = fn( $m ) => add_query_arg( array( 'm' => $m, 'back' => rawurlencode( $back ) ), kt_member_url() );
	if ( $n >= 8 ) {
		wp_safe_redirect( $to( 'wait' ) );
		exit;
	}
	$code = trim( sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$o    = kt_member_opts();
	if ( kt_member_gate_on() && '' !== $code && hash_equals( $o['code'], $code ) ) {
		setcookie(
			KT_MEMBER_COOKIE,
			kt_member_sig( $o['code'] ),
			array(
				'expires'  => time() + 40 * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		delete_transient( $key );
		wp_safe_redirect( home_url( $back ) . ( '/' === $back ? '' : '#tab-before' ) );
		exit;
	}
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
	wp_safe_redirect( $to( 'ng' ) );
	exit;
}
add_action( 'admin_post_nopriv_kt_member_login', 'kt_member_login' );
add_action( 'admin_post_kt_member_login', 'kt_member_login' );

// 会員だけの表示がオンのとき、レースページとトップをブラウザ以外(共有キャッシュ)に残さない
add_action(
	'send_headers',
	function () {
		if ( kt_member_gate_on() && function_exists( 'kt_view' ) && ( kt_view() || is_front_page() ) ) {
			header( 'Cache-Control: private, max-age=0' );
			header( 'Vary: Cookie', false );
		}
	}
);

// ===== 管理画面の設定 =====
add_action(
	'admin_post_kt_member_save',
	function () {
		check_admin_referer( 'kt_member_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません。' );
		}
		update_option(
			'kt_member',
			array(
				'on'   => empty( $_POST['on'] ) ? 0 : 1,
				'code' => trim( sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) ) ),
				'url'  => esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ),
				'free' => preg_replace( '/[^0-9,]/', '', (string) wp_unslash( $_POST['free'] ?? '' ) ),
			),
			false
		);
		wp_safe_redirect( admin_url( 'admin.php?page=kyotei-tools&member=1#kt-member' ) );
		exit;
	}
);

function kt_member_admin_html() {
	$o = kt_member_opts();
	ob_start();
	?>
	<h2 id="kt-member">会員コード(直前予想の期待値を会員向けにする)</h2>
	<?php if ( isset( $_GET['member'] ) ) : // phpcs:ignore ?>
		<div class="notice notice-success inline"><p>会員コードの設定を保存しました。</p></div>
	<?php endif; ?>
	<p>オンにすると、直前予想の「買い目・オッズ・期待値」とトップの「期待値の高い買い目」が、会員コードを入れた人だけに見えます。朝の予想・展示・結果・的中実績は公開のままです。<br>
	<b>AdSenseの審査が終わるまではオフのままにしてください</b>(審査中に見られない部分が増えると、内容が少ないと判断されることがあるため)。管理者としてログインしている間は、オンでも全部見えます。</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'kt_member_save' ); ?>
		<input type="hidden" name="action" value="kt_member_save">
		<table class="form-table" role="presentation">
			<tr><th>会員だけの表示</th><td><label><input type="checkbox" name="on" value="1" <?php checked( ! empty( $o['on'] ) ); ?>> オンにする</label></td></tr>
			<tr><th><label for="kt-m-code">今月の会員コード</label></th><td><input id="kt-m-code" name="code" type="text" class="regular-text" value="<?php echo esc_attr( $o['code'] ); ?>" autocomplete="off"><p class="description">noteのメンバーシップ限定記事などで会員に伝える合言葉です。毎月変えると、前のコードは使えなくなります。空にするとオフと同じです。</p></td></tr>
			<tr><th><label for="kt-m-url">コードの受け取り方のURL</label></th><td><input id="kt-m-url" name="url" type="url" class="regular-text" value="<?php echo esc_attr( $o['url'] ); ?>" placeholder="https://note.com/..."><p class="description">noteのメンバーシップのページなど。会員でない人への案内に出します。</p></td></tr>
			<tr><th><label for="kt-m-free">無料で見せるレース</label></th><td><input id="kt-m-free" name="free" type="text" value="<?php echo esc_attr( $o['free'] ); ?>" style="width:8em"> R<p class="description">カンマ区切り(例: 6 や 1,6,12)。空なら全レース会員向け。</p></td></tr>
		</table>
		<p><button class="button button-primary">会員コードの設定を保存</button> <a href="<?php echo esc_url( kt_member_url() ); ?>" target="_blank">入力ページを見る</a></p>
	</form>
	<?php
	return ob_get_clean();
}
