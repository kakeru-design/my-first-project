<?php
/**
 * note用の下書きと、note掲載レースの記録
 * 管理画面に「今日の勝負レース3つ」の下書き(印・買い目・選んだ理由)を出す。
 * 「この3レースで確定」を押すと、その日のnote掲載レースとして記録し、成績を別に集計する
 * (確定はそれぞれのレースの締切前だけ。あとから入れ替えない)。
 */

defined( 'ABSPATH' ) || exit;

/** 今日の勝負レース候補(これから締切で、◎の1着の見込みが高い順に3つ) */
function kt_note_candidates( $ymd = '' ) {
	$ymd = $ymd ? $ymd : kt_today()->format( 'Ymd' );
	$all = array();
	foreach ( kt_get_day( $ymd ) as $races ) {
		foreach ( $races as $r ) {
			if ( ! $r['result'] && kt_deadline_ts( $r ) > time() + 30 * MINUTE_IN_SECONDS ) {
				$all[] = $r;
			}
		}
	}
	usort( $all, fn( $a, $b ) => $b['pred']['conf'] <=> $a['pred']['conf'] );
	return array_slice( $all, 0, 3 );
}

/** ◎を選んだ理由(公式データの比べ) */
function kt_note_reason( array $r ) {
	$e    = $r['program']['entries'];
	$top  = $r['pred']['order'][0];
	$me   = $e[ $top ];
	$avg  = array_sum( array_column( $e, 'nat_win' ) ) / max( 1, count( $e ) );
	$mrk  = array_column( $e, 'motor_2', 'boat' );
	arsort( $mrk );
	$mrank = array_search( $top, array_keys( $mrk ), true ) + 1;
	$out   = array();
	$out[] = $top . '号艇・' . $me['name'] . '(' . $me['class'] . ')';
	$out[] = '全国勝率 ' . number_format( $me['nat_win'], 2 ) . '(6艇平均 ' . number_format( $avg, 2 ) . ')';
	if ( $me['loc_win'] > 0 ) {
		$out[] = '当地勝率 ' . number_format( $me['loc_win'], 2 );
	}
	$out[] = 'モーター2連率 ' . number_format( $me['motor_2'], 1 ) . '%(6艇中' . $mrank . '番目)';
	return implode( ' / ', $out );
}

/** note用の下書き(Markdown) */
function kt_note_draft( array $list ) {
	$venues = kt_venues();
	$lines  = array();
	foreach ( $list as $i => $r ) {
		$p       = $r['pred'];
		$lines[] = '### ' . ( $i + 1 ) . '. ' . $venues[ $r['jcd'] ] . ' ' . $r['rno'] . 'R(締切 ' . $r['program']['deadline'] . '・' . $r['program']['name'] . ')';
		$marks   = array();
		foreach ( $p['order'] as $j => $b ) {
			if ( $j < 4 ) {
				$marks[] = array( '◎', '○', '▲', '△' )[ $j ] . $b . '号艇';
			}
		}
		$lines[] = '- 印:' . implode( ' ', $marks ) . '(◎の1着の見込み ' . round( 100 * $p['conf'] ) . '%)';
		$lines[] = '- 買い目(3連単4点):' . implode( ' / ', $p['bets'] );
		$lines[] = '- 堅く行くなら:単勝・複勝 ◎' . $p['order'][0] . '号艇';
		$lines[] = '- ◎の根拠:' . kt_note_reason( $r );
		$lines[] = '- 直前予想(展示タイム・オッズ入り):' . kt_race_url( $r['ymd'], $r['jcd'], $r['rno'] );
		$lines[] = '';
	}
	return implode( "\n", $lines );
}

/** note掲載レースの記録 */
function kt_note_picks() {
	return (array) get_option( 'kt_note_picks', array() );
}

add_action(
	'admin_post_kt_note_fix',
	function () {
		check_admin_referer( 'kt_note_fix' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '権限がありません。' );
		}
		$ymd   = kt_today()->format( 'Ymd' );
		$picks = kt_note_picks();
		if ( empty( $picks[ $ymd ] ) ) {
			$picks[ $ymd ] = array_map( fn( $r ) => array( 'key' => kt_race_key( $r['ymd'], $r['jcd'], $r['rno'] ), 'at' => time() ), kt_note_candidates( $ymd ) );
			update_option( 'kt_note_picks', $picks, false );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=kyotei-tools&note=1' ) );
		exit;
	}
);

/** note掲載レースの成績(確定した時刻がそのレースの締切前のものだけ) */
function kt_note_record() {
	$sum = array( 'n' => 0, 'win' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0 );
	foreach ( kt_note_picks() as $ymd => $list ) {
		$day = kt_get_day( $ymd );
		foreach ( $list as $p ) {
			[ , $jcd, $rno ] = explode( '-', $p['key'] );
			$r               = $day[ $jcd ][ (int) $rno ] ?? null;
			if ( ! $r || ! $r['settle'] || $p['at'] >= kt_deadline_ts( $r ) ) {
				continue;
			}
			$s = $r['settle'];
			++$sum['n'];
			$sum['win']  += $s['win_hit'] ? 1 : 0;
			$sum['hit']  += $s['bet_hit'] ? 1 : 0;
			$sum['cost'] += $s['cost'];
			$sum['ret']  += $s['return'];
		}
	}
	return $sum;
}

/** 管理画面の欄 */
function kt_note_admin_html() {
	$ymd    = kt_today()->format( 'Ymd' );
	$picks  = kt_note_picks()[ $ymd ] ?? array();
	$out    = '<h2>note用の下書き(今日の勝負レース3つ)</h2>';
	if ( $picks ) {
		$day  = kt_get_day( $ymd );
		$list = array();
		foreach ( $picks as $p ) {
			[ , $jcd, $rno ] = explode( '-', $p['key'] );
			if ( isset( $day[ $jcd ][ (int) $rno ] ) ) {
				$list[] = $day[ $jcd ][ (int) $rno ];
			}
		}
		$out .= '<p>今日のnote掲載レースは確定済みです(' . esc_html( wp_date( 'G:i', (int) $picks[0]['at'] ) ) . ')。この3レースの成績は、サイトの的中実績に「note掲載レース」として集計されます。</p>';
	} else {
		$list = kt_note_candidates( $ymd );
		$out .= '<p>締切まで30分以上あるレースから、◎の1着の見込みが高い順に3つ選んでいます。noteに載せるときは「この3レースで確定」を押してください(成績を記録します。確定後は入れ替えできません)。</p>';
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'kt_note_fix', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="kt_note_fix"><button class="button button-primary">この3レースで確定</button></form>';
	}
	$out .= '<textarea id="kt-note" readonly rows="16" class="large-text kt-copy-src">' . esc_textarea( kt_note_draft( $list ) ) . '</textarea>'
		. '<p><button type="button" class="button button-primary kt-copy" data-target="kt-note">コピー</button> <span class="kt-copy-msg" aria-live="polite"></span></p>';
	$rec  = kt_note_record();
	if ( $rec['n'] ) {
		$out .= '<p>note掲載レースの成績:' . (int) $rec['n'] . 'レース / ◎1着率 ' . kt_pct( $rec['win'], $rec['n'] ) . ' / 3連単的中率 ' . kt_pct( $rec['hit'], $rec['n'] ) . ' / 回収率 ' . kt_pct( $rec['ret'], $rec['cost'] ) . '</p>';
	}
	return $out;
}

/* ---------------- Amazon(競艇の本・観戦グッズ) ---------------- */

function kt_books_html() {
	$amazon  = function_exists( 'atk_amazon_tag' ) && atk_amazon_tag();
	$rakuten = function_exists( 'atk_rakuten_id' ) && atk_rakuten_id();
	if ( ! $amazon && ! $rakuten ) {
		return '';
	}
	$items = array(
		'競艇 予想 本'          => '競艇の予想の本',
		'ボートレース 入門'     => 'ボートレースの入門書',
		'データ分析 入門 本'    => 'データ分析の入門書',
		'双眼鏡 スポーツ観戦'   => '観戦用の双眼鏡',
	);
	$out = '<section class="kt-section kt-books"><h2 class="kt-h2">もっと楽しむためのアイテム<small>通販サイトで探す</small></h2><p class="atk-pr-notice"><span class="atk-pr-label">PR</span>この枠のリンクはアフィリエイトリンクです(' . esc_html( implode( '・', array_filter( array( $amazon ? 'Amazonアソシエイト' : '', $rakuten ? '楽天アフィリエイト' : '' ) ) ) ) . ')。</p><ul class="kt-chips">';
	foreach ( $items as $kw => $label ) {
		if ( $amazon ) {
			$out .= '<li>' . atk_amazon_link_html( $kw, $label ) . '</li>';
		}
		if ( $rakuten ) {
			$out .= '<li>' . atk_rakuten_link_html( $kw, $label ) . '</li>';
		}
	}
	return $out . '</ul></section>';
}
add_shortcode( 'kyotei_books', 'kt_books_html' );
