<?php
/**
 * レースページの見やすさ
 *   - 1R〜12Rの帯(終了・的中・あと◯分・締切時刻)
 *   - 水面の1行(天候・風・波・気温・水温。直前情報→結果の順に使う)
 *   - 6艇の中でいちばん良い数字に印(kt-best)
 *   - スタート展示の図(展示のSTを、スタートラインからの距離で描く)
 *   - 予想・直前・結果のタブ(JSがないときは全部そのまま並ぶ)
 */

defined( 'ABSPATH' ) || exit;

/** 数値の中でいちばん良い艇番の一覧(同じ値は全部)。$dir='max' か 'min' */
function kt_best_boats( array $vals, $dir = 'max' ) {
	$vals = array_filter( $vals, fn( $v ) => null !== $v && '' !== $v && is_numeric( $v ) && ( 'max' !== $dir || $v > 0 ) );
	if ( count( $vals ) < 2 ) {
		return array();
	}
	$best = 'max' === $dir ? max( $vals ) : min( $vals );
	return array_keys( array_filter( $vals, fn( $v ) => abs( $v - $best ) < 1e-9 ) );
}

/** 印付きのセル(いちばん良い数字なら、数字を赤い丸で囲む)。$sub は数字の下の小さい文字 */
function kt_best_td( $text, $is_best, $sub = '' ) {
	return '<td' . ( $is_best ? ' class="kt-best" title="6艇の中でいちばん"' : '' ) . '>' . ( $is_best ? '<span class="kt-bv">' . $text . '</span>' : $text ) . $sub . '</td>';
}

/* 展示STの数値化は verify.php の kt_st_value() を使う */

/** 1R〜12Rの帯 */
function kt_race_strip_html( array $r ) {
	$day = kt_get_day( $r['ymd'] )[ $r['jcd'] ] ?? array();
	if ( ! $day ) {
		return '';
	}
	$now = time();
	$out = '<nav class="kt-rstrip" aria-label="この場のレース"><ol>';
	foreach ( $day as $rno => $x ) {
		$cur = (int) $rno === (int) $r['rno'];
		$dl  = kt_deadline_ts( $x );
		if ( $x['result'] ) {
			$hit   = ! empty( kt_shown_settle( $x )['bet_hit'] );
			$state = $hit ? '<em class="is-hit">的中</em>' : '<em>終了</em>';
			$cls   = $hit ? 'is-hit' : 'is-done';
		} elseif ( $dl > $now && $dl - $now <= 3600 ) {
			$state = '<em class="kt-countdown" data-deadline="' . (int) $dl . '">あと' . (int) ceil( ( $dl - $now ) / 60 ) . '分</em>';
			$cls   = 'is-soon';
		} elseif ( $dl <= $now ) {
			$state = '<em>締切</em>';
			$cls   = 'is-done';
		} else {
			$state = '<em>' . esc_html( $x['program']['deadline'] ) . '</em>';
			$cls   = '';
		}
		$inner = '<b>' . (int) $rno . 'R</b>' . $state;
		$out  .= '<li class="' . $cls . ( $cur ? ' is-current' : '' ) . '">' . ( $cur ? '<span aria-current="page">' . $inner . '</span>' : '<a href="' . esc_url( kt_race_url( $r['ymd'], $r['jcd'], $rno ) ) . '">' . $inner . '</a>' ) . '</li>';
	}
	return $out . '</ol></nav>';
}

/** 水面の1行(直前情報があればそれ、なければ結果の気象) */
function kt_race_conditions_html( array $r ) {
	$b = $r['pred2']['before'] ?? null;
	if ( $b ) {
		$src = '展示時点';
		$w   = array( $b['weather'] ?? '', $b['wind']['dir'] ?? '', $b['wind']['m'] ?? null, $b['wave'] ?? null, $b['temp'] ?? null, $b['water_temp'] ?? null );
	} elseif ( $r['result'] ) {
		$res = $r['result'];
		$src = 'レース時点';
		$w   = array( $res['weather'] ?? '', $res['wind']['dir'] ?? '', $res['wind']['m'] ?? null, $res['wave'] ?? null, null, null );
	} else {
		return '<p class="kt-cond is-wait">水面の情報(天候・風・波)は、展示のあとに出します。</p>';
	}
	[ $weather, $dir, $wind, $wave, $temp, $wtemp ] = $w;
	$items = array();
	if ( '' !== $weather ) {
		$items[] = '<span>' . esc_html( $weather ) . '</span>';
	}
	if ( null !== $wind ) {
		$items[] = '<span' . ( $wind >= 6 ? ' class="is-strong"' : '' ) . '>風 ' . esc_html( trim( $dir . ' ' . $wind ) ) . 'm</span>';
	}
	if ( null !== $wave ) {
		$items[] = '<span' . ( $wave >= 6 ? ' class="is-strong"' : '' ) . '>波 ' . esc_html( $wave ) . 'cm</span>';
	}
	if ( null !== $temp ) {
		$items[] = '<span>気温 ' . esc_html( $temp ) . '℃</span>';
	}
	if ( null !== $wtemp ) {
		$items[] = '<span>水温 ' . esc_html( $wtemp ) . '℃</span>';
	}
	if ( ! $items ) {
		return '';
	}
	$strong = ( null !== $wind && $wind >= 6 ) || ( null !== $wave && $wave >= 6 );
	return '<p class="kt-cond">' . implode( '', $items ) . '<small>' . esc_html( $src ) . '</small></p>'
		. ( $strong ? '<p class="kt-note kt-cond-note">風6m以上・波6cm以上のレースは、1コースの1着率が5割を下回る傾向があります(<a href="' . esc_url( home_url( '/kaze-nami/' ) ) . '">風と波の集計</a>)。</p>' : '' );
}

/** スタート展示の図(コース順。右端の線がスタートライン、線に近いほどSTが速い) */
function kt_st_chart_html( array $r ) {
	$boats = $r['pred2']['before']['boats'] ?? array();
	if ( ! $boats ) {
		return '';
	}
	$rows = array();
	foreach ( $boats as $no => $x ) {
		if ( empty( $x['course'] ) ) {
			continue;
		}
		$rows[ (int) $x['course'] ] = array( (int) $no, (string) ( $x['st'] ?? '' ), kt_st_value( $x['st'] ?? '' ) );
	}
	if ( count( $rows ) < 2 ) {
		return '';
	}
	ksort( $rows );
	$vals = array();
	foreach ( $rows as $c => $row ) {
		if ( null !== $row[2] && $row[2] >= 0 ) {
			$vals[ $row[0] ] = $row[2];
		}
	}
	$best    = kt_best_boats( $vals, 'min' );
	$changed = array_filter( $rows, fn( $row, $c ) => $row[0] !== $c, ARRAY_FILTER_USE_BOTH );
	$out     = '<div class="kt-stchart" role="img" aria-label="スタート展示のST">';
	foreach ( $rows as $c => [ $no, $st, $v ] ) {
		// 艇の右端の位置(%)。ST 0.00 が線(90%)、0.40 で 12%。それより遅い・不明は 10%(艇が左にはみ出して見えなくならないように)
		$pos  = null === $v ? 10 : max( 10, min( 100, 90 - ( $v / 0.40 ) * 78 ) );
		$out .= '<div class="kt-st-row' . ( in_array( $no, $best, true ) ? ' is-best' : '' ) . ( null !== $v && $v < 0 ? ' is-f' : '' ) . '">'
			. '<span class="kt-st-c">' . (int) $c . '</span>'
			. '<span class="kt-st-lane"><span class="kt-st-boat" style="left:' . esc_attr( number_format( $pos, 1, '.', '' ) ) . '%">' . kt_boat_html( $no ) . '</span></span>'
			. '<span class="kt-st-v">' . esc_html( '' !== $st ? $st : '-' ) . '</span></div>';
	}
	$out .= '</div>';
	$note = '左の数字は展示で入ったコース。右の線がスタートラインで、線に近いほどST(スタートのタイミング)が速いことを示します。'
		. ( $changed ? '<b>艇番とコースが入れ替わっています(前づけなど)。</b>' : '' )
		. 'スタート展示は本番前の練習で、本番では変わることがあります。';
	return '<section class="kt-section kt-st-section"><h2 class="kt-h2">スタート展示<small>進入順</small></h2>' . $out . '<p class="kt-note">' . $note . ( $changed ? ' 進入の傾向は「<a href="' . esc_url( home_url( '/shinnyu-wakunari/' ) ) . '">進入は枠なりが基本?</a>」' : '' ) . '</p></section>';
}

/** タブの見出し */
function kt_race_tabs_nav_html( array $r ) {
	$tabs = array(
		'yosou'  => array( '予想', true ),
		'before' => array( $r['pred2'] ? '直前・展示' : '直前(展示待ち)', true ),
		'result' => array( $r['result'] ? '結果' : '結果(レース後)', true ),
	);
	$def  = $r['result'] ? 'result' : ( $r['pred2'] ? 'before' : 'yosou' );
	$out  = '<div class="kt-tabs" role="tablist" data-default="' . esc_attr( $def ) . '">';
	foreach ( $tabs as $k => [ $label ] ) {
		$out .= '<a role="tab" href="#tab-' . esc_attr( $k ) . '" data-tab="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</a>';
	}
	return $out . '</div>';
}

/** タブの切り替え(JSのないときは全部の中身がそのまま並ぶ) */
function kt_race_tabs_js() {
	return '<script>(function(){var w=document.querySelector(".kt-race");if(!w)return;var nav=w.querySelector(".kt-tabs");if(!nav)return;var ps=w.querySelectorAll(".kt-panel");w.classList.add("kt-tabs-on");'
		. 'function show(k,scroll){var ok=false;ps.forEach(function(p){var on=p.dataset.panel===k;p.hidden=!on;ok=ok||on;});if(!ok)return false;nav.querySelectorAll("[data-tab]").forEach(function(a){var on=a.dataset.tab===k;a.classList.toggle("is-on",on);a.setAttribute("aria-selected",on?"true":"false");});if(scroll)nav.scrollIntoView({block:"start",behavior:"smooth"});return true;}'
		. 'function fromHash(){var h=location.hash.slice(1);if(!h)return false;if(h.indexOf("tab-")===0)return show(h.slice(4),false);var el=document.getElementById(h);var p=el&&el.closest(".kt-panel");if(p){show(p.dataset.panel,false);setTimeout(function(){el.scrollIntoView();},0);return true;}return false;}'
		. 'nav.addEventListener("click",function(e){var a=e.target.closest("[data-tab]");if(!a)return;e.preventDefault();show(a.dataset.tab,false);history.replaceState(null,"","#tab-"+a.dataset.tab);});'
		. 'window.addEventListener("hashchange",fromHash);if(!fromHash())show(nav.dataset.default,false);'
		. 'setInterval(function(){var n=Date.now()/1000;w.querySelectorAll(".kt-countdown").forEach(function(e){var m=Math.ceil((+e.dataset.deadline-n)/60);e.textContent=m>0?"あと"+m+"分":"締切";});},30000);})();</script>';
}

/**
 * トップ: 今日の的中(3連単が当たったレースの払戻)を横に流す帯
 * 朝の予想・直前予想のうち、表示している方(kt_shown_settle)で数える
 */
function kt_hits_ticker_html( array $day ) {
	$venues = kt_venues();
	$hits   = array();
	foreach ( $day as $jcd => $races ) {
		foreach ( $races as $x ) {
			if ( $x['result'] && ! empty( kt_shown_settle( $x )['bet_hit'] ) ) {
				[ , $yen ] = kt_trifecta( $x['result'] );
				$hits[]    = array( kt_deadline_ts( $x ), $x, (int) $yen );
			}
		}
	}
	if ( ! $hits ) {
		return '';
	}
	usort( $hits, fn( $a, $b ) => $b[0] <=> $a[0] );
	$all   = count( $hits );
	$hits  = array_slice( $hits, 0, 20 );
	$items = '';
	foreach ( $hits as [ , $x, $yen ] ) {
		$items .= '<a href="' . esc_url( kt_race_url( $x['ymd'], $x['jcd'], $x['rno'] ) ) . '"><b>' . esc_html( $venues[ $x['jcd'] ] . ' ' . (int) $x['rno'] . 'R' ) . '</b>' . esc_html( number_format( $yen ) ) . '円</a>';
	}
	// 流すために同じ並びを2回つなげる(2つめは読み上げない)
	return '<div class="kt-ticker" aria-label="今日の3連単の的中"><span class="kt-ticker-label">今日の的中<b>' . $all . '</b></span>'
		. '<div class="kt-ticker-view"><div class="kt-ticker-track' . ( count( $hits ) < 4 ? ' is-still' : '' ) . '" style="--n:' . count( $hits ) . '">' . $items . ( count( $hits ) >= 4 ? '<span aria-hidden="true" class="kt-ticker-dup">' . $items . '</span>' : '' ) . '</div></div></div>';
}
