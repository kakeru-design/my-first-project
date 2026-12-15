<?php
/**
 * 価格グラフ(SVG。サーバー側で描く)
 */

defined( 'ABSPATH' ) || exit;

/**
 * 最安値の推移
 *
 * @param array $h bh_history() の結果
 */
function bh_chart_svg( array $h, $label ) {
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
	$ymin = min( array_column( $h, 'lo' ) );
	$ymax = max( array_column( $h, 'lo' ) );
	// 目盛りがきりのよい数になるように、上下に少し余白をとる
	$step = bh_nice_step( ( $ymax - $ymin ) / 4 ?: $ymax / 10 );
	$ymin = max( 0, floor( $ymin / $step ) * $step );
	$ymax = ceil( $ymax / $step ) * $step;
	if ( $ymax <= $ymin ) {
		$ymax = $ymin + $step;
	}
	$x = fn( $d ) => $pl + ( strtotime( $d ) - $t0 ) / $span * ( $w - $pl - $pr );
	$y = fn( $v ) => $pt + ( 1 - ( $v - $ymin ) / ( $ymax - $ymin ) ) * ( $ht - $pt - $pb );

	$line = array();
	foreach ( $h as $r ) {
		$line[] = round( $x( $r['d'] ), 1 ) . ',' . round( $y( $r['lo'] ), 1 );
	}
	$first = $h[0];
	$last  = end( $h );
	$desc  = $label . 'の楽天市場での最安値は、' . wp_date( 'Y年n月j日', $t0 ) . 'の' . bh_yen( $first['lo'] ) . 'から、' . wp_date( 'Y年n月j日', $t1 ) . 'は' . bh_yen( $last['lo'] ) . '。';

	$o  = '<figure class="bh-chart"><svg viewBox="0 0 ' . $w . ' ' . $ht . '" role="img" aria-label="' . esc_attr( $desc ) . '" preserveAspectRatio="xMidYMid meet">';
	for ( $v = $ymin; $v <= $ymax + 1; $v += $step ) {
		$yy = round( $y( $v ), 1 );
		$o .= '<line x1="' . $pl . '" x2="' . ( $w - $pr ) . '" y1="' . $yy . '" y2="' . $yy . '" class="bh-grid"/>';
		$o .= '<text x="' . ( $pl - 6 ) . '" y="' . ( $yy + 4 ) . '" text-anchor="end" class="bh-axis">' . esc_html( bh_yen( $v ) ) . '</text>';
	}
	$o .= '<polyline class="bh-line" points="' . implode( ' ', $line ) . '"/>';
	$lx = round( $x( $last['d'] ), 1 );
	$ly = round( $y( $last['lo'] ), 1 );
	$o .= '<circle cx="' . $lx . '" cy="' . $ly . '" r="4" class="bh-dot"/>';
	$o .= '<text x="' . $pl . '" y="' . ( $ht - 6 ) . '" class="bh-axis">' . esc_html( wp_date( 'Y/n/j', $t0 ) ) . '</text>';
	$o .= '<text x="' . ( $w - $pr ) . '" y="' . ( $ht - 6 ) . '" text-anchor="end" class="bh-axis">' . esc_html( wp_date( 'Y/n/j', $t1 ) ) . '</text>';
	$o .= '</svg><figcaption><span class="bh-key bh-key-line"></span>楽天市場の最安値(税込・送料とポイントは含まない)</figcaption></figure>';
	return $o;
}

function bh_nice_step( $raw ) {
	$raw = max( 10, (float) $raw );
	$pow = pow( 10, floor( log10( $raw ) ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
		if ( $raw <= $m * $pow ) {
			return $m * $pow;
		}
	}
	return 10 * $pow;
}
