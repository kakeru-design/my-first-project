<?php
/**
 * 公式キャラクター「水瀬ミナモ」の吹き出しと、ミナモの口調のSNS投稿文
 *
 * - 吹き出しは予想ページの「展開予測」「直前予想」「結果」に出す。
 *   文はその場のデータ(見込み・展示・結果)から作り、外れたときも正直に言う。
 * - 画像は assets/chara/{表情}.webp(neutral / smile / thinking / surprised / wry / determined)。
 * - 設定: docs/kyotei/character.md
 */

defined( 'ABSPATH' ) || exit;

const KT_CHARA_NAME = 'ミナモ';

/** 吹き出し */
function kt_chara_html( $text, $expr = 'neutral' ) {
	if ( '' === trim( (string) $text ) ) {
		return '';
	}
	$ok   = array( 'neutral', 'smile', 'thinking', 'surprised', 'wry', 'determined' );
	$expr = in_array( $expr, $ok, true ) ? $expr : 'neutral';
	$src  = plugins_url( 'assets/chara/' . $expr . '.webp', KT_PLUGIN_FILE );
	return '<div class="kt-chara"><img src="' . esc_url( $src ) . '" width="56" height="56" alt="" loading="lazy" decoding="async">'
		. '<p><b>' . esc_html( KT_CHARA_NAME ) . '</b>' . esc_html( $text ) . '</p></div>';
}

/** 展示のときの風(m)。なければ null */
function kt_chara_wind( array $r ) {
	$m = $r['pred2']['before']['wind']['m'] ?? null;
	return is_numeric( $m ) ? (float) $m : null;
}

/** 展開予測のひとこと */
function kt_chara_tenkai_html( array $r, array $t ) {
	$s = $t['scenarios'] ?? array();
	if ( ! $s || $r['result'] ) {
		return '';
	}
	$a = $s[0];
	$p = (float) $a['prob'];
	if ( $p >= 0.5 ) {
		$text = '本線は' . $a['boat'] . '号艇の' . $a['kimarite'] . '。見込み' . round( 100 * $p ) . '%と高めなので、まずはここから考えます。';
		$expr = 'smile';
	} elseif ( $p >= 0.3 && isset( $s[1] ) ) {
		$text = $a['boat'] . '号艇の' . $a['kimarite'] . '(' . round( 100 * $p ) . '%)が本線。' . ( $s[1]['prob'] >= 0.2
			? $s[1]['boat'] . '号艇の' . $s[1]['kimarite'] . '(' . round( 100 * $s[1]['prob'] ) . '%)も十分ありそうです。'
			: '崩れるなら' . $s[1]['boat'] . '号艇の' . $s[1]['kimarite'] . '(' . round( 100 * $s[1]['prob'] ) . '%)です。' );
		$expr = 'neutral';
	} else {
		$text = '見込みが割れていて、本命がはっきりしないレースです。点数を広げるより、見送るのもひとつの手です。';
		$expr = 'thinking';
	}
	$w = kt_chara_wind( $r );
	if ( null !== $w && $w >= 6 ) {
		$text .= '風が' . rtrim( rtrim( number_format( $w, 1 ), '0' ), '.' ) . 'mと強めなので、ターンで流れる艇が出やすいです。';
		$expr  = 'thinking';
	}
	return kt_chara_html( $text, $expr );
}

/** 直前予想のひとこと */
function kt_chara_prerace_html( array $r ) {
	$p2 = $r['pred2'] ?? null;
	if ( ! $p2 || empty( $p2['order'] ) ) {
		return '';
	}
	$boats = $p2['before']['boats'] ?? array();
	$ex    = array_map( fn( $x ) => ! empty( $x['exhibit'] ) ? $x['exhibit'] : null, $boats );
	$bex   = kt_best_boats( $ex, 'min' );
	$a     = (int) ( $r['pred']['order'][0] ?? 0 );
	$b     = (int) $p2['order'][0];
	if ( $a && $a !== $b ) {
		$text = '展示を見て、◎を' . $a . '号艇から' . $b . '号艇に変えました。' . ( in_array( $b, $bex, true ) ? '展示タイムがいちばん良かったのが決め手です。' : '' );
		$expr = 'determined';
	} elseif ( in_array( $b, $bex, true ) ) {
		$text = '◎は朝と同じ' . $b . '号艇です。展示タイムもいちばんで、裏付けが取れました。';
		$expr = 'smile';
	} else {
		$text = '◎は朝と同じ' . $b . '号艇です。' . ( $bex ? '展示タイムは' . implode( '・', $bex ) . '号艇がいちばん。気になる存在です。' : '' );
		$expr = 'neutral';
	}
	// 枠なりでない進入
	$moved = array();
	foreach ( $boats as $bt => $x ) {
		if ( isset( $x['course'] ) && is_numeric( $x['course'] ) && (int) $x['course'] !== (int) $bt ) {
			$moved[] = $bt . '号艇が' . (int) $x['course'] . 'コース';
		}
	}
	if ( $moved ) {
		$text .= '展示では' . implode( '、', array_slice( $moved, 0, 2 ) ) . 'に入りました。本番の進入にも注意です。';
		$expr  = 'surprised';
	}
	return kt_chara_html( $text, $expr );
}

/** 結果のひとこと(外れも正直に) */
function kt_chara_result_html( array $r ) {
	if ( ! $r['result'] ) {
		return '';
	}
	$s   = $r['settle'] ?? array();
	$top = (int) ( $r['pred']['order'][0] ?? 0 );
	$win = 0;
	foreach ( $r['result']['order'] ?? array() as $o ) {
		if ( 1 === $o['place'] ) {
			$win = (int) $o['boat'];
		}
	}
	if ( ! empty( $s['bet_hit'] ) ) {
		[ $combo, $yen ] = kt_trifecta( $r['result'] );
		return kt_chara_html( '3連単' . $combo . 'が的中しました(' . number_format( $yen ) . '円)。データどおりの決着です。', 'smile' );
	}
	if ( ! empty( $s['win_hit'] ) ) {
		return kt_chara_html( '朝の予想の本命' . $top . '号艇は1着でしたが、3連単は外れました。2着・3着の読みを見直します。', 'wry' );
	}
	$k = (string) ( $r['result']['kimarite'] ?? '' );
	$m = $win ? ( $r['pred']['marks'][ $win ] ?? '' ) : '';
	return kt_chara_html( '3連単は外れました。勝ったのは' . ( $win ? $win . '号艇の' . ( '' !== $k ? $k : '1着' ) : '' ) . 'で、朝の予想では' . ( '' !== $m ? $m . 'の評価' : '印なし' ) . 'でした。見直す点として記録します。', 'wry' );
}

/* ------------------------------------------------------------------
 * SNS投稿文(ミナモの口調)
 * ------------------------------------------------------------------ */

/** 1日分の成績(朝の予想。締切後に作った予想は入れない) */
function kt_chara_day_stats( $ymd ) {
	$st = array( 'n' => 0, 'win' => 0, 'hit' => 0, 'cost' => 0, 'ret' => 0, 'hits' => array() );
	foreach ( (array) kt_get_day( $ymd ) as $races ) {
		foreach ( $races as $r ) {
			$s = $r['settle'] ?? null;
			if ( ! $s || ! empty( $s['backfill'] ) || ! empty( $r['pred']['backfill'] ) || empty( $r['pred']['made_at'] ) ) {
				continue;
			}
			++$st['n'];
			$st['win']  += ! empty( $s['win_hit'] ) ? 1 : 0;
			$st['hit']  += ! empty( $s['bet_hit'] ) ? 1 : 0;
			$st['cost'] += (int) $s['cost'];
			$st['ret']  += (int) $s['return'];
			if ( ! empty( $s['bet_hit'] ) ) {
				[ $combo, $yen ] = kt_trifecta( $r['result'] );
				$st['hits'][]    = array( kt_venues()[ $r['jcd'] ] . (int) $r['rno'] . 'R', $combo, (int) $yen );
			}
		}
	}
	usort( $st['hits'], fn( $a, $b ) => $b[2] <=> $a[2] );
	return $st;
}

/** 前日の結果報告(翌朝に投稿) */
function kt_sns_report_text( $d = null ) {
	$d   = $d instanceof DateTimeImmutable ? $d : kt_today()->modify( '-1 day' );
	$ymd = $d->format( 'Ymd' );
	$st  = kt_chara_day_stats( $ymd );
	if ( ! $st['n'] ) {
		return '';
	}
	$mon   = kt_record( $d->format( 'Y-m-01' ) );
	$lines = array(
		'【ミナモの結果報告 ' . kt_date_label( $ymd ) . '】',
		'3連単 的中' . $st['hit'] . '/' . $st['n'] . 'レース・回収率' . kt_pct( $st['ret'], $st['cost'] ),
		'本命◎の1着 ' . $st['win'] . '/' . $st['n'],
	);
	foreach ( array_slice( $st['hits'], 0, 2 ) as $h ) {
		$lines[] = '🎯' . $h[0] . ' ' . $h[1] . ' ' . number_format( $h[2] ) . '円';
	}
	$lines[] = $st['ret'] >= $st['cost'] ? 'プラスで終えられました。' : '回収率は100%に届きませんでした。';
	if ( $mon['n'] ) {
		$lines[] = (int) $d->format( 'n' ) . '月の通算回収率 ' . kt_pct( $mon['ret'], $mon['cost'] );
	}
	$lines[] = '外れも全部公開しています👇';
	$lines[] = home_url( '/record/' );
	$lines[] = '#競艇 #ボートレース';
	return implode( "\n", $lines );
}
