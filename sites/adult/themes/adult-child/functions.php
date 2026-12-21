<?php
/**
 * Adult Child テーマ関数
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Google SafeSearch 向けにアダルトサイトであることを明示 */
add_action(
	'wp_head',
	function () {
		echo '<meta name="rating" content="adult">' . "\n";
	},
	1
);

/* 比較表の行(動画配信・アダルトサービス向け) */
add_filter(
	'atk_table_columns',
	function () {
		return array(
			'price'    => '月額料金',
			'bonus'    => '無料期間・特典',
			'devices'  => '対応端末',
			'payments' => '支払い方法',
		);
	}
);

/* ------------------------------------------------------------------
 * トップページ(動画だけ): ガチャ(最上部) → イチオシ女優 → 注目女優 → よく見られている作品 → 今日の値下げ → 終了間近 → 人気作品 → 新着作品 → グッズ → 女優・ジャンルから探す
 * 同人・漫画・ゲームは混ぜず、ヘッダーの売り場タブから各売り場のページ(/doujin/ など)へ。
 * イチオシ女優は 設定 → FANZA連携 から差し替える。
 * ------------------------------------------------------------------ */
add_action(
	'affiliate_base_front_top',
	function () {
		if ( ! function_exists( 'fz_featured_html' ) ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<p class="atk-warning">FANZA Connector プラグインを有効化してください。</p>';
			}
			return;
		}
		// FANZA連携の設定前(審査中など)は、一般の閲覧者にサイトの紹介を表示する
		if ( ! fz_is_configured() ) {
			echo adult_child_intro_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo do_shortcode( '[fanza_gacha]' ); // ガチャは見つけやすいように一番上
		echo fz_featured_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo do_shortcode( '[fanza_trending period="week" count="5"]' );
		// トップは動画だけ。同人・漫画・ゲームはヘッダーの売り場タブから各売り場のページへ
		echo do_shortcode( '[fanza_most_viewed floor="videoa" hits="8"]' );
		echo do_shortcode( '[fanza_price_drops floor="videoa" hits="8" more="' . esc_url( home_url( '/sale/videoa/' ) ) . '"]' );
		echo do_shortcode( '[fanza_ending_soon floor="videoa" hits="8" more="' . esc_url( home_url( '/sale/videoa/#ending' ) ) . '"]' );
		echo do_shortcode( '[fanza_items floor="videoa" title="人気の作品" sub="いま売れている作品" sort="rank" hits="8"]' );
		echo do_shortcode( '[fanza_items floor="videoa" title="新着作品" sub="最近配信された作品" sort="date" hits="8"]' );
		echo do_shortcode( '[fanza_goods title="人気のアダルトグッズ" sub="FANZA通販で売れているグッズ" sort="rank" hits="4" more="' . esc_url( home_url( '/goods/' ) ) . '"]' ); // 一覧は /goods/
		echo do_shortcode( '[fanza_browse]' );
	}
);

/* ヘッダー: 売り場の切り替え(動画・同人・漫画・ゲーム)と検索フォーム */
add_action(
	'affiliate_base_header_after',
	function () {
		$multi = function_exists( 'fz_floors' ) && count( fz_floors() ) > 1;
		$cur   = $multi ? fz_current_floor() : '';
		if ( $multi ) {
			echo '<nav class="header-floors" aria-label="売り場">' . fz_floor_nav_html( is_front_page() ? 'videoa' : $cur ) . '</nav>'; // phpcs:ignore
		}
		$ph = array( 'videoa' => '品番・女優名・キーワードで探す', 'doujin' => '同人を作品名・サークル・キーワードで探す', 'comic' => '漫画を作品名・作者・キーワードで探す', 'pcgame' => 'ゲームを作品名・ブランド・キーワードで探す' );
		?>
		<form class="header-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( $multi ) : ?><input type="hidden" name="fz_floor" value="<?php echo esc_attr( $cur ); ?>"><?php endif; ?>
			<input type="search" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php echo esc_attr( $ph[ $cur ] ?? $ph['videoa'] ); ?>" aria-label="検索">
			<button type="submit">検索</button>
		</form>
		<?php if ( function_exists( 'fz_extra_view' ) ) : ?>
		<nav class="header-tools" aria-label="探す">
			<a href="<?php echo esc_url( home_url( '/search/' ) ); ?>">絞り込み検索</a>
			<a href="<?php echo esc_url( home_url( '/sale/' ) ); ?>">今日の値下げ</a>
			<a href="<?php echo esc_url( home_url( '/goods/' ) ); ?>">アダルトグッズ</a>
			<a href="<?php echo esc_url( home_url( '/mylist/' ) ); ?>">♡ お気に入り<span class="fz-fav-count" hidden></span></a>
		</nav>
		<?php endif; ?>
		<?php
	}
);

/* 検索結果ページで FANZA の作品も表示 */
add_action(
	'affiliate_base_before_loop',
	function () {
		if ( is_search() && function_exists( 'fz_items' ) && '' !== get_search_query( false ) ) {
			$fk = function_exists( 'fz_current_floor' ) ? fz_current_floor() : 'videoa';
			echo '<section class="fz-section">' . ( count( fz_floors() ) > 1 ? '<p class="fz-note">' . esc_html( fz_floor_catalog()[ $fk ]['name'] ) . 'の検索結果</p>' : '' ) . fz_items_html( fz_items( array( 'floor_key' => $fk, 'keyword' => get_search_query( false ), 'hits' => 20, 'sort' => 'match' ) ) ) . '</section>'; // phpcs:ignore
			echo '<h2 class="section-title">サイト内の記事</h2>';
		}
	}
);

add_action(
	'affiliate_base_footer_notes',
	function () {
		echo '<p><span class="age-badge">18</span> 当サイトは18歳未満の方の閲覧を固く禁止しています。</p>';
	}
);

/* ------------------------------------------------------------------
 * 年齢確認ゲート
 * Cookie で30日間記憶。ログイン中のユーザーと検索エンジンのクローラーには表示しない(JSのみで制御)。
 * ------------------------------------------------------------------ */
add_action(
	'wp_body_open',
	function () {
		if ( is_user_logged_in() ) {
			return;
		}
		$leave = apply_filters( 'adult_child_age_gate_leave_url', 'https://www.google.com/' );
		?>
		<div class="age-gate" id="age-gate" role="dialog" aria-modal="true" aria-labelledby="age-gate-title" hidden>
			<div class="age-gate-box">
				<span class="age-badge">18</span>
				<h2 id="age-gate-title">年齢確認</h2>
				<p>このサイトには成人向けの内容が含まれます。<br>18歳未満の方はご利用いただけません。</p>
				<div class="age-gate-actions">
					<button type="button" class="age-gate-yes" id="age-gate-yes">18歳以上です(入場する)</button>
					<a class="age-gate-no" href="<?php echo esc_url( $leave ); ?>" rel="nofollow">18歳未満です(退出する)</a>
				</div>
			</div>
		</div>
		<script>
		(function () {
			var key = 'age_verified=1';
			if (document.cookie.indexOf(key) !== -1) return;
			var gate = document.getElementById('age-gate');
			gate.hidden = false;
			document.documentElement.classList.add('age-gate-open');
			document.getElementById('age-gate-yes').focus();
			document.getElementById('age-gate-yes').addEventListener('click', function () {
				document.cookie = key + '; max-age=' + (60 * 60 * 24 * 30) + '; path=/; SameSite=Lax';
				gate.hidden = true;
				document.documentElement.classList.remove('age-gate-open');
			});
		})();
		</script>
		<?php
	},
	1
);

/* トップは主役コンテンツを最上部に出すため、サイト名の大きな帯は出さない(サイト名はヘッダーの h1) */
add_filter( 'affiliate_base_show_hero', '__return_false' );

/** サイトの紹介(FANZA連携の設定前にトップへ表示) */
function adult_child_intro_html() {
	$items = array(
		array( '毎日の値下げ情報', '昨日より安くなった作品を毎日チェックしてまとめます。' ),
		array( 'セール終了間近', '見逃したくないセールを、終わる前にお知らせします。' ),
		array( 'イチオシ女優', '編集部が選んだ注目の女優と、その代表作を紹介します。' ),
		array( '人気・新着作品', 'いま売れている作品と、最近配信された作品をまとめて見られます。' ),
	);
	$out  = '<section class="fz-intro"><h2 class="fz-section-title">ファンズピックについて</h2>';
	$out .= '<p>ファンズピックは、FANZAの作品が好きなファンの目線で、セール・値下げ・おすすめ作品の情報をまとめる非公式の情報サイトです。作品情報は準備ができしだい、毎日自動で更新していきます。</p>';
	$out .= '<ul class="fz-intro-list">';
	foreach ( $items as [ $t, $d ] ) {
		$out .= '<li><b>' . esc_html( $t ) . '</b><span>' . esc_html( $d ) . '</span></li>';
	}
	$out .= '</ul><p class="fz-intro-note">※当サイトはFANZA(DMM)の公式サイトではありません。価格やセール期間は変わることがあるため、購入前に販売ページでご確認ください。</p></section>';
	return $out;
}

/* ------------------------------------------------------------------
 * 言語の切り替え(ヘッダー右上の地球のボタン。画面の言葉だけを英語・中国語・韓国語に置き換える)
 * ------------------------------------------------------------------ */
add_action(
	'wp_enqueue_scripts',
	function () {
		$ver = wp_get_theme()->get( 'Version' );
		wp_enqueue_script( 'adult-child-lang', get_stylesheet_directory_uri() . '/assets/lang.js', array(), $ver, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
);

/* 成人向けサイトなので AdSense は絶対に出さない(設定にIDが入っても読み込まない) */
add_filter( 'atk_adsense_show', '__return_false', 99 );
