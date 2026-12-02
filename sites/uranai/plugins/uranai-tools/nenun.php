<?php
/**
 * 年間の運勢(12星座・九星)
 *   /unsei/{年}/          一覧
 *   /unsei/{年}/{キー}/   星座(aries…)・九星(ippaku…)ごとのページ
 *
 * 文章は docs/nenun/{年}/{キー}.md(scripts/build-nenun.py で nenun-data.php に変換)。
 * 九星の「年盤での位置・運気の流れ・吉方位・運気が上がりやすい月」はここで計算する。
 * 原稿がない年・キーのページは作らない(404・サイトマップにも出さない)。
 */

defined( 'ABSPATH' ) || exit;

/** 九星のキー(URL)と番号 */
function ut_nenun_star_keys() {
	return array( 'ippaku' => 1, 'jikoku' => 2, 'sanpeki' => 3, 'shiroku' => 4, 'goou' => 5, 'roppaku' => 6, 'shichiseki' => 7, 'happaku' => 8, 'kyushi' => 9 );
}

/** @return array<int, array<string, array>> 年 => キー => 原稿 */
function ut_nenun_all() {
	static $data = null;
	if ( null === $data ) {
		$file = __DIR__ . '/nenun-data.php';
		$data = is_readable( $file ) ? (array) include $file : array();
	}
	return $data;
}

function ut_nenun( $year, $key ) {
	return ut_nenun_all()[ (int) $year ][ $key ] ?? null;
}

function ut_nenun_url( $year, $key = '' ) {
	return home_url( '/unsei/' . (int) $year . '/' . ( $key ? $key . '/' : '' ) );
}

/** キーの表示名(牡羊座/一白水星) */
function ut_nenun_name( $key ) {
	$signs = ut_zodiac_signs();
	if ( isset( $signs[ $key ] ) ) {
		return $signs[ $key ]['name'];
	}
	$stars = ut_nenun_star_keys();
	return isset( $stars[ $key ] ) ? ut_kyusei_stars()[ $stars[ $key ] ]['name'] : '';
}

/** その年(立春〜)の中宮の星 */
function ut_year_center( $year ) {
	return ut_wrap9( 11 - ( (int) $year % 9 ) );
}

/** その年の十二支の方位(宮番号) */
function ut_year_branch_palace( $year ) {
	$palace = array( 1, 8, 8, 3, 4, 4, 9, 2, 2, 7, 6, 6 ); // 子丑寅卯辰巳午未申酉戌亥
	return $palace[ ( ( (int) $year - 4 ) % 12 + 12 ) % 12 ];
}

/**
 * 九星の年運(計算部分)
 * @return array{palace: int, info: array, good: int[], bad: array, months: array}
 */
function ut_nenun_kyusei( $year, $star ) {
	$center = ut_year_center( $year );
	$palace = ut_kyusei_palace( $star, $center );

	// 年の方位: 月盤の計算から「月破」を外し、「歳破」を加える
	$dir = ut_kyusei_directions( $star, $center, 1 );
	$bad = array();
	foreach ( $dir['bad'] as $p => $why ) {
		$why = array_values( array_diff( $why, array( '月破' ) ) );
		if ( $why ) {
			$bad[ $p ] = $why;
		}
	}
	$break = ut_opposite_palace( ut_year_branch_palace( $year ) );
	if ( 5 !== $break ) {
		$bad[ $break ][] = '歳破';
	}
	ksort( $bad );
	$partners = ut_kyusei_good_partners( $star );
	$good     = array();
	foreach ( array( 1, 8, 3, 4, 9, 2, 7, 6 ) as $p ) { // 北から時計回り
		if ( ! isset( $bad[ $p ] ) && in_array( ut_star_at( $p, $center ), $partners, true ) ) {
			$good[] = $p;
		}
	}
	$dir = array( 'good' => $good, 'bad' => $bad );

	// 月ごとの運気(月盤で本命星が入る宮の点数)。2月(立春)〜翌1月
	$palaces = ut_kyusei_palaces();
	$months  = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$m    = 2 + $i;
		$y    = $year + intdiv( $m - 1, 12 );
		$m    = ( $m - 1 ) % 12 + 1;
		$d    = new DateTimeImmutable( sprintf( '%04d-%02d-20 12:00', $y, $m ), wp_timezone() );
		$p    = ut_kyusei_palace( $star, ut_kyusei_getsumei( $d ) );
		$months[] = array( 'year' => $y, 'month' => $m, 'palace' => $p, 'theme' => $palaces[ $p ]['theme'], 'score' => $palaces[ $p ]['score'] );
	}
	return array(
		'center' => $center,
		'palace' => $palace,
		'info'   => $palaces[ $palace ],
		'good'   => $dir['good'],
		'bad'    => $dir['bad'],
		'months' => $months,
	);
}

/** 運気の高い月(点数の高い順に3つ。同点は早い月) */
function ut_nenun_best_months( array $months ) {
	$sorted = $months;
	usort( $sorted, fn( $a, $b ) => $b['score'] <=> $a['score'] ?: ( $a['year'] * 100 + $a['month'] ) <=> ( $b['year'] * 100 + $b['month'] ) );
	return array_slice( $sorted, 0, 3 );
}

function ut_nenun_stars_html( $score ) {
	return '<span class="ut-nenun-score" aria-label="5段階中' . (int) $score . '">' . str_repeat( '★', (int) $score ) . '<span>' . str_repeat( '★', 5 - (int) $score ) . '</span></span>';
}

function ut_nenun_page_html( $year, $key ) {
	$d      = ut_nenun( $year, $key );
	$name   = ut_nenun_name( $key );
	$signs  = ut_zodiac_signs();
	$stars  = ut_nenun_star_keys();
	$is_sig = isset( $signs[ $key ] );
	$k      = $is_sig ? null : ut_nenun_kyusei( $year, $stars[ $key ] );
	$dirs   = ut_direction_names();

	$out  = '<article class="ut-article ut-nenun">';
	$out .= '<header class="ut-sign-hero">';
	$out .= '<p class="ut-sign-symbol" aria-hidden="true">' . esc_html( $is_sig ? $signs[ $key ]['symbol'] : '✦' ) . '</p>';
	$out .= '<h1 class="ut-sign-name">' . esc_html( $name ) . 'の' . (int) $year . '年の運勢</h1>';
	$out .= '<p class="ut-sign-period">' . esc_html( $is_sig ? $signs[ $key ]['period'] . '生まれ' : (int) $year . '年は' . ut_kyusei_stars()[ $k['center'] ]['name'] . 'が中宮の年' ) . '</p>';
	if ( ! empty( $d['keyword'] ) ) {
		$out .= '<p class="ut-nenun-keyword">' . esc_html( $d['keyword'] ) . '</p>';
	}
	$out .= '</header>';

	if ( $k ) {
		$out .= '<section class="ut-nenun-flow"><h2 class="ut-title">' . (int) $year . '年の運気の流れ</h2><dl class="ut-today-list">';
		$out .= '<div><dt>年盤での位置</dt><dd>' . esc_html( 5 === $k['palace'] ? '中宮' : $dirs[ $k['palace'] ] . 'の宮' ) . '</dd></div>';
		$out .= '<div><dt>運気</dt><dd>' . esc_html( $k['info']['theme'] ) . ' ' . ut_nenun_stars_html( $k['info']['score'] ) . '</dd></div>';
		$out .= '</dl><p>' . esc_html( $k['info']['text'] ) . '</p></section>';
	}

	foreach ( array( 'overall' => '総合運', 'love' => '恋愛運', 'work' => '仕事運', 'money' => '金運' ) as $sec => $label ) {
		if ( ! empty( $d[ $sec ] ) ) {
			$out .= '<section><h2 class="ut-title">' . esc_html( $name . 'の' . $year . '年の' . $label ) . '</h2>' . wp_kses_post( $d[ $sec ] ) . '</section>';
		}
	}

	// 運気が上がりやすい月
	$best = $k ? ut_nenun_best_months( $k['months'] ) : array_map( fn( $m ) => array( 'month' => $m[0], 'note' => $m[1] ), (array) ( $d['months'] ?? array() ) );
	if ( $best ) {
		$out .= '<section><h2 class="ut-title">運気が上がりやすい月</h2><ul class="ut-nenun-months">';
		foreach ( $best as $m ) {
			$note = $k ? $m['theme'] . '。' . explode( '。', ut_kyusei_palaces()[ $m['palace'] ]['text'] )[0] . '。' : $m['note'];
			$out .= '<li><b>' . ( $k && $m['year'] !== (int) $year ? (int) $m['year'] . '年' : '' ) . (int) $m['month'] . '月</b><span>' . esc_html( $note ) . '</span></li>';
		}
		$out .= '</ul></section>';
	}

	if ( $k ) {
		$out .= '<section><h2 class="ut-title">' . (int) $year . '年の吉方位・凶方位</h2>';
		$out .= '<p class="ut-dir-row"><b class="ut-dir-label is-good">吉方位</b>';
		$out .= $k['good'] ? implode( '', array_map( fn( $p ) => '<span class="ut-dir is-good">' . esc_html( $dirs[ $p ] ) . '</span>', $k['good'] ) ) : '<span class="ut-dir-none">この年は、年盤での吉方位がありません。月ごとの吉方位を目安にしてくださいね。</span>';
		$out .= '</p><p class="ut-dir-row"><b class="ut-dir-label is-bad">凶方位</b>';
		foreach ( $k['bad'] as $p => $why ) {
			$out .= '<span class="ut-dir is-bad">' . esc_html( $dirs[ $p ] ) . '<small>' . esc_html( implode( '・', $why ) ) . '</small></span>';
		}
		$out .= '</p><p class="ut-note">年盤(立春〜翌年の節分)で見た方位です。引っ越しなど長く影響する移動の目安にどうぞ。旅行などは、無料診断の「今月の吉方位」もあわせて見てくださいね。</p></section>';
	}

	$lucky = array_filter( array( 'ラッキーカラー' => $d['color'] ?? '', 'ラッキーアイテム' => $d['item'] ?? '' ) );
	if ( $lucky ) {
		$out .= '<section><h2 class="ut-title">' . (int) $year . '年のラッキーカラー・アイテム</h2><dl class="ut-today-list">';
		foreach ( $lucky as $label => $v ) {
			$out .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
		}
		$out .= '</dl></section>';
	}

	if ( ! empty( $d['hint'] ) ) {
		$out .= '<section class="ut-nenun-hint"><h2 class="ut-title">月詠灯から、' . (int) $year . '年を過ごすヒント</h2>' . wp_kses_post( $d['hint'] ) . '</section>';
	}

	// 関連ページ
	$out .= '<section><h2 class="ut-title">あわせて見たい</h2><ul class="ut-reading-list">';
	if ( $is_sig ) {
		$out .= '<li><a href="' . esc_url( ut_sign_url( $key ) ) . '"><b>' . esc_html( $name ) . 'の今日の運勢</b><span>毎日0時に更新</span></a></li>';
	} else {
		$out .= '<li><a href="' . esc_url( home_url( '/' ) ) . '#kyusei"><b>九星気学の無料診断</b><span>生年月日から本命星と今月の吉方位がわかります</span></a></li>';
	}
	$out .= '<li><a href="' . esc_url( ut_kichi_year_url( $year ) ) . '"><b>' . (int) $year . '年の天赦日・一粒万倍日</b><span>1年分の開運日カレンダー</span></a></li>';
	$out .= '</ul></section>';

	$out .= ut_nenun_nav_html( $year, $key );
	$out .= '<p class="ut-note">※年間の運勢は、星の巡りから見た傾向の目安です。結果を保証するものではありません。健康・お金・法律などの大切な判断は、専門家にご相談ください。</p>';
	return $out . '</article>';
}

/** ほかの星座・九星へのリンク */
function ut_nenun_nav_html( $year, $current = '' ) {
	$data  = ut_nenun_all()[ (int) $year ] ?? array();
	$signs = ut_zodiac_signs();
	$out   = '';
	foreach ( array( '12星座' => array_keys( $signs ), '九星' => array_keys( ut_nenun_star_keys() ) ) as $label => $keys ) {
		$links = '';
		foreach ( $keys as $key ) {
			if ( isset( $data[ $key ] ) && $key !== $current ) {
				$links .= '<a href="' . esc_url( ut_nenun_url( $year, $key ) ) . '">' . ( isset( $signs[ $key ] ) ? '<span class="ut-symbol" aria-hidden="true">' . esc_html( $signs[ $key ]['symbol'] ) . '</span>' : '' ) . esc_html( ut_nenun_name( $key ) ) . '</a>';
			}
		}
		if ( $links ) {
			$out .= '<section class="ut-other-signs"><h2 class="ut-title">' . esc_html( $label ) . 'の' . (int) $year . '年の運勢</h2><nav class="ut-sign-nav">' . $links . '</nav></section>';
		}
	}
	return $out;
}

function ut_nenun_index_html( $year ) {
	$out  = '<article class="ut-article ut-nenun">';
	$out .= '<h1 class="ut-page-title">' . (int) $year . '年の運勢|12星座・九星気学</h1>';
	$out .= '<p>' . (int) $year . '年のあなたの運勢を、12星座と九星気学の両方からまとめました。総合運・恋愛運・仕事運・金運と、運気が上がりやすい月、ラッキーカラーもご紹介します。九星気学は、立春(' . (int) $year . '年2月4日ごろ)から1年が始まります。</p>';
	$out .= '<p class="ut-more"><a class="atk-button" href="' . esc_url( home_url( '/' ) ) . '#kyusei">本命星がわからない方は無料診断へ</a></p>';
	$out .= ut_nenun_nav_html( $year );
	return $out . '</article>';
}

/** ページを用意している年 */
function ut_nenun_years() {
	return array_map( 'intval', array_keys( array_filter( ut_nenun_all() ) ) );
}

/** サイトマップ用 */
function ut_nenun_urls() {
	$urls = array();
	foreach ( ut_nenun_all() as $year => $keys ) {
		if ( $keys ) {
			$urls[] = ut_nenun_url( $year );
			foreach ( array_keys( $keys ) as $key ) {
				$urls[] = ut_nenun_url( $year, $key );
			}
		}
	}
	return $urls;
}
