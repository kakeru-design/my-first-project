<?php
/**
 * 相場グラフ(SVG。JavaScriptを使わず、サーバー側で描く)
 */

defined( 'ABSPATH' ) || exit;

/** 1,234,000 → 「123.4万円」 / 98,000 → 「9.8万円」 */
function bs_man( $yen ) {
	$v = $yen / 10000;
	return ( $v >= 100 ? number_format( $v ) : rtrim( rtrim( number_format( $v, 1 ), '0' ), '.' ) ) . '万円';
}

function bs_yen( $yen ) {
	return number_format( (int) $yen ) . '円';
}

/**
 * 中央値の線と、中央の半分(25%〜75%)の帯
 *
 * @param array $h bs_history() の結果
 */
function bs_chart_svg( array $h, $label ) {
	if ( count( $h ) < 2 ) {
		return '';
	}
	$w   = 640;
	$ht  = 260;
	$pl  = 74;
	$pr  = 12;
	$pt  = 14;
	$pb  = 34;
	$t0  = strtotime( $h[0]['d'] );
	$t1  = strtotime( end( $h )['d'] );
	$span = max( DAY_IN_SECONDS, $t1 - $t0 );
	$ymin = min( array_column( $h, 'p25' ) );
	$ymax = max( array_column( $h, 'p75' ) );
	// 目盛りがきりのよい数になるように、上下に少し余白をとる
	$step = bs_nice_step( ( $ymax - $ymin ) / 4 ?: $ymax / 10 );
	$ymin = max( 0, floor( $ymin / $step ) * $step );
	$ymax = ceil( $ymax / $step ) * $step;
	if ( $ymax <= $ymin ) {
		$ymax = $ymin + $step;
	}
	$x = fn( $d ) => $pl + ( strtotime( $d ) - $t0 ) / $span * ( $w - $pl - $pr );
	$y = fn( $v ) => $pt + ( 1 - ( $v - $ymin ) / ( $ymax - $ymin ) ) * ( $ht - $pt - $pb );

	$band_top = array();
	$band_bot = array();
	$line     = array();
	foreach ( $h as $r ) {
		$band_top[] = round( $x( $r['d'] ), 1 ) . ',' . round( $y( $r['p75'] ), 1 );
		$band_bot[] = round( $x( $r['d'] ), 1 ) . ',' . round( $y( $r['p25'] ), 1 );
		$line[]     = round( $x( $r['d'] ), 1 ) . ',' . round( $y( $r['med'] ), 1 );
	}
	$first = $h[0];
	$last  = end( $h );
	$desc  = $label . 'の中古相場(中央値)は、' . wp_date( 'Y年n月j日', $t0 ) . 'の' . bs_man( $first['med'] ) . 'から、' . wp_date( 'Y年n月j日', $t1 ) . 'は' . bs_man( $last['med'] ) . '。';

	$o  = '<figure class="bs-chart"><svg viewBox="0 0 ' . $w . ' ' . $ht . '" role="img" aria-label="' . esc_attr( $desc ) . '" preserveAspectRatio="xMidYMid meet">';
	for ( $v = $ymin; $v <= $ymax + 1; $v += $step ) {
		$yy = round( $y( $v ), 1 );
		$o .= '<line x1="' . $pl . '" x2="' . ( $w - $pr ) . '" y1="' . $yy . '" y2="' . $yy . '" class="bs-grid"/>';
		$o .= '<text x="' . ( $pl - 6 ) . '" y="' . ( $yy + 4 ) . '" text-anchor="end" class="bs-axis">' . esc_html( bs_man( $v ) ) . '</text>';
	}
	$o .= '<polygon class="bs-band" points="' . implode( ' ', $band_top ) . ' ' . implode( ' ', array_reverse( $band_bot ) ) . '"/>';
	$o .= '<polyline class="bs-line" points="' . implode( ' ', $line ) . '"/>';
	$lx = round( $x( $last['d'] ), 1 );
	$ly = round( $y( $last['med'] ), 1 );
	$o .= '<circle cx="' . $lx . '" cy="' . $ly . '" r="4" class="bs-dot"/>';
	$o .= '<text x="' . $pl . '" y="' . ( $ht - 6 ) . '" class="bs-axis">' . esc_html( wp_date( 'Y/n/j', $t0 ) ) . '</text>';
	$o .= '<text x="' . ( $w - $pr ) . '" y="' . ( $ht - 6 ) . '" text-anchor="end" class="bs-axis">' . esc_html( wp_date( 'Y/n/j', $t1 ) ) . '</text>';
	$o .= '</svg><figcaption><span class="bs-key bs-key-line"></span>中央値 <span class="bs-key bs-key-band"></span>出品価格の中央の半分(25%〜75%)</figcaption></figure>';
	return $o;
}

function bs_nice_step( $raw ) {
	$raw = max( 1000, (float) $raw );
	$pow = pow( 10, floor( log10( $raw ) ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
		if ( $raw <= $m * $pow ) {
			return $m * $pow;
		}
	}
	return 10 * $pow;
}
