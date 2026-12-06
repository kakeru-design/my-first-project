<?php
/**
 * /kantei/  月詠灯の個別鑑定(無料・自動)
 *
 * 生年月日と相談したいテーマから、星座・九星気学・誕生日のデータを組み合わせて
 * その人向けの鑑定文を出す。生年月日は保存せず、URL(?birth=)で受け渡すだけ。
 * 最後に、月詠灯(運営者)本人による有料の個別鑑定への案内を出す
 * (依頼先URLは 設定 → 一般 の「月詠灯の個別鑑定の依頼先URL」。未設定なら提携先の占いサービスを案内)。
 */

defined( 'ABSPATH' ) || exit;

/** 相談のテーマ */
function ut_kantei_themes() {
	return array(
		'overall' => '全体運',
		'love'    => '恋愛',
		'work'    => '仕事',
		'money'   => 'お金',
	);
}

function ut_kantei_theme_from_request() {
	$t = isset( $_GET['t'] ) ? sanitize_key( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return isset( ut_kantei_themes()[ $t ] ) ? $t : 'overall';
}

/** 鑑定に使う年(12月に入ったら翌年の運勢を見せる。原稿がある年だけ) */
function ut_kantei_year() {
	$years = ut_nenun_years();
	if ( ! $years ) {
		return 0;
	}
	$today = ut_today();
	$want  = (int) $today->format( 'Y' ) + ( (int) $today->format( 'n' ) >= 12 ? 1 : 0 );
	if ( in_array( $want, $years, true ) ) {
		return $want;
	}
	$past = array_filter( $years, fn( $y ) => $y <= $want );
	return $past ? max( $past ) : min( $years );
}

function ut_kantei_url( $birth = '', $theme = '' ) {
	$url = home_url( '/kantei/' );
	if ( $birth ) {
		$url = add_query_arg( array( 'birth' => $birth, 't' => $theme ?: 'overall' ), $url ) . '#kantei-result';
	}
	return $url;
}

/* 設定 → 一般: 有料の個別鑑定の依頼先(ココナラの出品ページなど) */
add_action(
	'admin_init',
	function () {
		register_setting( 'general', 'ut_kantei_request_url', array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw', 'default' => '' ) );
		add_settings_field(
			'ut_kantei_request_url',
			'月詠灯の個別鑑定の依頼先URL',
			function () {
				echo '<input type="url" class="regular-text" name="ut_kantei_request_url" value="' . esc_attr( get_option( 'ut_kantei_request_url', '' ) ) . '" placeholder="https://coconala.com/services/...">';
				echo '<p class="description">ココナラなどの出品ページのURL。入れると、/kantei/ の鑑定結果の下に「月詠灯に直接相談する」ボタンが出ます。空のときは提携先の占いサービスを案内します。</p>';
			},
			'general'
		);
	}
);

/** フォーム */
function ut_kantei_form_html( $birth, $theme ) {
	$out  = '<form class="ut-form ut-kantei-form" method="get" action="' . esc_url( home_url( '/kantei/' ) ) . '#kantei-result">';
	$out .= '<label for="ut-kantei-birth">生年月日</label>';
	$out .= '<input id="ut-kantei-birth" type="date" name="birth" required min="1901-01-01" max="' . esc_attr( ut_today()->format( 'Y-m-d' ) ) . '" value="' . esc_attr( $birth ? $birth->format( 'Y-m-d' ) : '' ) . '">';
	$out .= '<fieldset class="ut-kantei-themes"><legend>いちばん気になること</legend>';
	foreach ( ut_kantei_themes() as $k => $label ) {
		$out .= '<label><input type="radio" name="t" value="' . esc_attr( $k ) . '"' . checked( $theme, $k, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	$out .= '</fieldset>';
	$out .= '<button type="submit">月詠灯に占ってもらう</button></form>';
	$out .= '<p class="ut-note">※入力した生年月日は保存しません。</p>';
	return $out;
}

/** 依頼・相談への案内 */
function ut_kantei_request_html() {
	$url = (string) get_option( 'ut_kantei_request_url', '' );
	if ( $url ) {
		return '<div class="ut-upsell ut-kantei-request"><p class="ut-upsell-title">あなたの状況に合わせて、もっと詳しく</p>'
			. '<p>ここまでは、生年月日から自動でお出しした鑑定です。実際のお悩みや、お相手のこと・迷っている選択肢などを書いていただければ、月詠灯が一つひとつ読んで、文章でお返事する個別鑑定(有料)も受け付けています。</p>'
			. '<div class="atk-button-wrap"><a class="atk-button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">月詠灯に直接相談する</a></div>'
			. '<p class="ut-note">※外部の鑑定サービスのページが開きます。</p></div>';
	}
	$slug = apply_filters( 'ut_upsell_slug', 'coconala-mail' );
	if ( function_exists( 'atk_link' ) && atk_link( $slug ) && ! atk_is_placeholder( atk_link( $slug ) ) ) {
		return '<div class="ut-upsell"><p class="ut-upsell-title"><span class="atk-pr-label">PR</span>もっと詳しく知りたい方へ</p>'
			. '<p>具体的なお悩みは、プロの占い師に直接相談できます。</p>'
			. atk_button_html( $slug, 'プロの占い師に相談してみる' ) . '</div>';
	}
	return '';
}

/** 結果をSNSでシェア(生年月日は載せない) */
function ut_kantei_share_html( $sign_name, $star_name, $year, $keyword ) {
	$text = '月詠灯に占ってもらいました🌙 私は' . $sign_name . '×' . $star_name . ( $keyword ? '。' . $year . '年のキーワードは「' . $keyword . '」' : '' ) . ' #運勢日和 #月詠灯';
	$url  = home_url( '/kantei/' );
	$x    = 'https://twitter.com/intent/tweet?' . http_build_query( array( 'text' => $text, 'url' => $url ), '', '&', PHP_QUERY_RFC3986 );
	$line = 'https://social-plugins.line.me/lineit/share?' . http_build_query( array( 'url' => $url ), '', '&', PHP_QUERY_RFC3986 );
	$th   = 'https://www.threads.net/intent/post?' . http_build_query( array( 'text' => $text . ' ' . $url ), '', '&', PHP_QUERY_RFC3986 );
	return '<div class="ut-kantei-share"><p>結果をシェアする</p>'
		. '<a href="' . esc_url( $x ) . '" target="_blank" rel="noopener">X</a>'
		. '<a href="' . esc_url( $th ) . '" target="_blank" rel="noopener">Threads</a>'
		. '<a href="' . esc_url( $line ) . '" target="_blank" rel="noopener">LINE</a></div>';
}

/** 鑑定結果 */
function ut_kantei_result_html( DateTimeImmutable $birth, $theme ) {
	$signs   = ut_zodiac_signs();
	$prof    = ut_sign_profiles();
	$stars   = ut_kyusei_stars();
	$m       = (int) $birth->format( 'n' );
	$d       = (int) $birth->format( 'j' );
	$key     = ut_zodiac_of( $birth );
	$sign    = $signs[ $key ];
	$honmei  = ut_kyusei_honmei( $birth );
	$star    = $stars[ $honmei ];
	$skey    = (string) array_search( $honmei, ut_nenun_star_keys(), true );
	$b       = ut_birthday( $m, $d );
	$num     = ut_birth_numbers()[ $b['num'] ];
	$year    = ut_kantei_year();
	$ns      = $year ? ut_nenun( $year, $key ) : null;
	$nk      = $year && $skey ? ut_nenun( $year, $skey ) : null;
	$themes  = ut_kantei_themes();
	$label   = $themes[ $theme ];
	$today   = ut_today();
	$r       = ut_ranking_entry( $key, $today );

	$out  = '<section class="ut-kantei-result" id="kantei-result">';
	$out .= '<p class="ut-kantei-voice">こんにちは、月詠灯です。' . esc_html( $birth->format( 'Y年n月j日' ) ) . '生まれのあなたを、星座と九星気学の両方から読ませていただきますね。</p>';

	// あなたの星
	$out .= '<h2 class="ut-title">あなたの星</h2><div class="ut-detail"><dl class="ut-today-list">';
	$out .= '<div><dt>星座</dt><dd><a href="' . esc_url( ut_sign_url( $key ) ) . '">' . esc_html( $sign['symbol'] . ' ' . $sign['name'] ) . '</a>(' . esc_html( $prof[ $key ]['element'] ) . 'のエレメント/守護星:' . esc_html( $prof[ $key ]['ruler'] ) . ')</dd></div>';
	$out .= '<div><dt>本命星(九星気学)</dt><dd>' . esc_html( $star['name'] ) . '</dd></div>';
	$out .= '<div><dt>誕生数</dt><dd>' . (int) $b['num'] . '</dd></div>';
	$out .= '<div><dt>誕生石</dt><dd>' . esc_html( ut_birthstones()[ $m ] ) . '</dd></div>';
	$out .= '</dl></div>';

	// あなたという人
	$out .= '<h2 class="ut-title">あなたという人</h2><div class="ut-detail">';
	$out .= '<p>' . esc_html( $sign['name'] . 'のあなたは、' . $prof[ $key ]['nature'] ) . '</p>';
	$out .= '<p>' . esc_html( '九星気学では' . $star['name'] . '。' . $star['nature'] . $star['inner'] ) . '</p>';
	$out .= '<p>' . esc_html( '誕生日(' . $m . '月' . $d . '日)からみると、' . $num['trait'] ) . '</p>';
	if ( 'love' === $theme ) {
		$out .= '<p class="ut-detail-flow"><b>恋愛の傾向</b>' . esc_html( $num['love'] ) . '</p>';
	} elseif ( 'work' === $theme ) {
		$out .= '<p class="ut-detail-flow"><b>向いている仕事</b>' . esc_html( $num['work'] ) . '</p>';
	}
	$out .= '</div>';

	// その年のテーマ別の運勢
	if ( $ns ) {
		$out .= '<h2 class="ut-title">' . (int) $year . '年の' . esc_html( 'overall' === $theme ? '運勢' : $label . '運' ) . '</h2><div class="ut-detail">';
		if ( ! empty( $ns['keyword'] ) ) {
			$out .= '<p class="ut-kantei-keyword">キーワードは「' . esc_html( $ns['keyword'] ) . '」</p>';
		}
		$out .= '<h3 class="ut-kantei-sub">星座(' . esc_html( $sign['name'] ) . ')から</h3>' . wp_kses_post( $ns[ $theme ] ?? '' );
		if ( $nk && ! empty( $nk[ $theme ] ) ) {
			$out .= '<h3 class="ut-kantei-sub">九星気学(' . esc_html( $star['name'] ) . ')から</h3>' . wp_kses_post( $nk[ $theme ] );
		}
		if ( ! empty( $ns['months'] ) ) {
			$out .= '<h3 class="ut-kantei-sub">運気が上がりやすい月</h3><ul class="ut-kantei-months">';
			foreach ( $ns['months'] as $mo ) {
				$out .= '<li><b>' . (int) $mo[0] . '月</b>' . esc_html( $mo[1] ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '<p class="ut-kantei-more"><a href="' . esc_url( ut_nenun_url( $year, $key ) ) . '">' . esc_html( $sign['name'] . 'の' . $year . '年の運勢をくわしく' ) . '</a>';
		if ( $skey ) {
			$out .= ' / <a href="' . esc_url( ut_nenun_url( $year, $skey ) ) . '">' . esc_html( $star['name'] . 'の' . $year . '年の運勢' ) . '</a>';
		}
		$out .= '</p></div>';
	}

	// 今日のあなた
	if ( $r ) {
		$dd   = ut_sign_detail( $r, $today );
		$out .= '<h2 class="ut-title">今日のあなた(' . esc_html( $today->format( 'n月j日' ) ) . ')</h2><div class="ut-detail">';
		$out .= '<p>' . esc_html( '今日の' . $sign['name'] . 'は12星座中' . $r['rank'] . '位。' . $r['text'] ) . '</p>';
		foreach ( $dd['cats'] as $k => $c ) {
			if ( 'overall' === $theme || $k === $theme ) {
				$out .= '<p class="ut-detail-flow"><b>' . esc_html( $c['label'] ) . ' ' . ut_stars( $c['stars'] ) . '</b>' . esc_html( $c['text'] ) . '</p>';
			}
		}
		$out .= '<p class="ut-detail-flow"><b>おすすめの時間帯</b>' . esc_html( $dd['time'][0] . '(' . $dd['time'][1] . ')' ) . '</p>';
		$out .= '</div>';
	}

	// 月詠灯からひとこと
	if ( $ns && ! empty( $ns['hint'] ) ) {
		$out .= '<h2 class="ut-title">月詠灯からひとこと</h2><div class="ut-detail ut-kantei-hint">' . wp_kses_post( $ns['hint'] );
		$lucky = array_filter( array( 'ラッキーカラー' => $ns['color'] ?? '', 'ラッキーアイテム' => $ns['item'] ?? '' ) );
		if ( $lucky ) {
			$out .= '<dl class="ut-today-list">';
			foreach ( $lucky as $k => $v ) {
				$out .= '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
			}
			$out .= '</dl>';
		}
		$out .= '</div>';
	}

	$out .= ut_kantei_request_html();
	$out .= ut_kantei_share_html( $sign['name'], $star['name'], $year, $ns['keyword'] ?? '' );

	$notes = array( '※生年月日から自動で作成した鑑定文です。占いは娯楽・参考としてお楽しみください。' );
	if ( $b['edge'] ) {
		$notes[] = '※星座の境目の日の生まれです。生まれた年や時刻によっては、となりの星座になる場合があります。';
	}
	if ( ut_kyusei_near_boundary( $birth ) ) {
		$notes[] = '※節入り(季節の変わり目)の前後の生まれです。生まれた時刻によって本命星が変わる場合があります。';
	}
	foreach ( $notes as $n ) {
		$out .= '<p class="ut-note">' . esc_html( $n ) . '</p>';
	}
	return $out . '</section>';
}

/** ページ本文 */
function ut_kantei_page_html() {
	$birth = ut_birth_from_request();
	$theme = ut_kantei_theme_from_request();
	$has   = isset( $_GET['birth'] ); // phpcs:ignore WordPress.Security.NonceVerification

	$out  = '<article class="ut-article ut-kantei">';
	$out .= '<header class="ut-sign-hero"><p class="ut-sign-symbol" aria-hidden="true">☾</p>';
	$out .= '<h1 class="ut-sign-name">月詠灯の個別鑑定</h1>';
	$out .= '<p class="ut-sign-period">生年月日と、いま気になっていることを教えてください</p></header>';
	$out .= '<div class="ut-detail"><p>星座・九星気学・誕生日の3つから、あなたのためだけの鑑定文をお出しします。性格、' . (int) ut_kantei_year() . '年の流れ、運気が上がりやすい月、そして今日のあなたまで。無料で、何度でもどうぞ。</p>';
	$out .= ut_kantei_form_html( $birth, $theme ) . '</div>';
	if ( $has && ! $birth ) {
		$out .= '<p class="ut-error" id="kantei-result">生年月日を正しく入力してください(1901年以降)。</p>';
	}
	if ( $birth ) {
		$out .= ut_kantei_result_html( $birth, $theme );
	}
	return $out . '</article>';
}
