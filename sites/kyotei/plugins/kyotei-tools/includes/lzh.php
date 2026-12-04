<?php
/**
 * LZH(-lh5-)の展開
 * ボートレース公式の配布データ(番組表・競走成績)は LZH 形式で配られるため、PHPだけで展開する。
 * 対応: ヘッダーレベル0/1/2、圧縮方式 -lh5-(と無圧縮 -lh0-)。
 */

defined( 'ABSPATH' ) || exit;

/**
 * LZHアーカイブの最初のファイルを展開する
 * @return string|WP_Error 展開したデータ
 */
function kt_lzh_extract( $data ) {
	$len = strlen( $data );
	if ( $len < 24 ) {
		return new WP_Error( 'kt_lzh', 'LZHのデータが短すぎます。' );
	}
	$level  = ord( $data[20] );
	$method = substr( $data, 2, 5 );
	$packed = unpack( 'V', substr( $data, 7, 4 ) )[1];
	$orig   = unpack( 'V', substr( $data, 11, 4 ) )[1];

	if ( 0 === $level || 1 === $level ) {
		$pos = ord( $data[0] ) + 2;
		if ( 1 === $level ) {
			// 拡張ヘッダー(サイズは packed に含まれる)
			$next = unpack( 'v', substr( $data, $pos - 2, 2 ) )[1];
			while ( $next > 0 && $pos + $next <= $len ) {
				$packed -= $next;
				$size    = $next;
				$next    = unpack( 'v', substr( $data, $pos + $size - 2, 2 ) )[1];
				$pos    += $size;
			}
		}
	} elseif ( 2 === $level ) {
		$pos = unpack( 'v', substr( $data, 0, 2 ) )[1];
	} else {
		return new WP_Error( 'kt_lzh', 'このLZHのヘッダー形式には対応していません。' );
	}
	$body = substr( $data, $pos, $packed );

	if ( '-lh0-' === $method ) {
		return substr( $body, 0, $orig );
	}
	if ( '-lh5-' !== $method ) {
		return new WP_Error( 'kt_lzh', 'この圧縮方式には対応していません: ' . $method );
	}
	return kt_lh5_decode( $body, $orig );
}

/** -lh5- の展開(LHAの huf.c と同じ手順。ハフマン符号は長さから正準符号を組み立てて読む) */
function kt_lh5_decode( $in, $orig ) {
	$NC = 510;
	$NT = 19;
	$NP = 14;
	$bytes = array_values( unpack( 'C*', $in ) ?: array() );
	$nbyte = count( $bytes );
	$bpos  = 0; // 読んだビット数

	$getbits = function ( $n ) use ( &$bpos, $bytes, $nbyte ) {
		$v = 0;
		for ( $i = 0; $i < $n; $i++ ) {
			$byte = intdiv( $bpos, 8 );
			$bit  = $byte < $nbyte ? ( $bytes[ $byte ] >> ( 7 - ( $bpos & 7 ) ) ) & 1 : 0;
			$v    = ( $v << 1 ) | $bit;
			++$bpos;
		}
		return $v;
	};

	// 符号長の配列 → 正準ハフマンの復号表(長さごとの先頭符号と記号の並び)
	$build = function ( array $lens ) {
		$max   = 0;
		$count = array_fill( 0, 17, 0 );
		foreach ( $lens as $l ) {
			if ( $l > 0 ) {
				++$count[ $l ];
				$max = max( $max, $l );
			}
		}
		$syms = array();
		for ( $l = 1; $l <= $max; $l++ ) {
			$syms[ $l ] = array();
		}
		foreach ( $lens as $s => $l ) {
			if ( $l > 0 ) {
				$syms[ $l ][] = $s;
			}
		}
		$first = array();
		$code  = 0;
		for ( $l = 1; $l <= $max; $l++ ) {
			$first[ $l ] = $code;
			$code        = ( $code + $count[ $l ] ) << 1;
		}
		return array( 'max' => $max, 'first' => $first, 'syms' => $syms, 'count' => $count );
	};
	$decode = function ( $t ) use ( $getbits ) {
		if ( isset( $t['single'] ) ) {
			return $t['single'];
		}
		$code = 0;
		for ( $l = 1; $l <= $t['max']; $l++ ) {
			$code = ( $code << 1 ) | $getbits( 1 );
			$idx  = $code - $t['first'][ $l ];
			if ( $idx >= 0 && $idx < $t['count'][ $l ] ) {
				return $t['syms'][ $l ][ $idx ];
			}
		}
		return 0;
	};

	$read_pt = function ( $nn, $nbit, $special ) use ( $getbits, $build ) {
		$n = $getbits( $nbit );
		if ( 0 === $n ) {
			return array( 'single' => $getbits( $nbit ), 'lens' => array_fill( 0, $nn, 0 ) );
		}
		$lens = array_fill( 0, $nn, 0 );
		$i    = 0;
		while ( $i < $n && $i < $nn ) {
			$c = $getbits( 3 );
			if ( 7 === $c ) {
				while ( 1 === $getbits( 1 ) ) {
					++$c;
				}
			}
			$lens[ $i++ ] = $c;
			if ( $i === $special ) {
				$z = $getbits( 2 );
				while ( $z-- > 0 && $i < $nn ) {
					$lens[ $i++ ] = 0;
				}
			}
		}
		$t         = $build( $lens );
		$t['lens'] = $lens;
		return $t;
	};

	$read_c = function ( $pt ) use ( $getbits, $build, $decode, $NC, $NT ) {
		$n = $getbits( 9 );
		if ( 0 === $n ) {
			return array( 'single' => $getbits( 9 ) );
		}
		$lens = array_fill( 0, $NC, 0 );
		$i    = 0;
		while ( $i < $n ) {
			$c = $decode( $pt );
			if ( $c <= 2 ) {
				$z = 0 === $c ? 1 : ( 1 === $c ? $getbits( 4 ) + 3 : $getbits( 9 ) + 20 );
				while ( $z-- > 0 && $i < $NC ) {
					$lens[ $i++ ] = 0;
				}
			} else {
				$lens[ $i++ ] = $c - 2;
			}
		}
		return $build( $lens );
	};

	$out   = '';
	$olen  = 0;
	$left  = 0;
	$ctab  = null;
	$ptab  = null;
	while ( $olen < $orig ) {
		if ( 0 === $left ) {
			$left = $getbits( 16 );
			$tt   = $read_pt( $NT, 5, 3 );
			$ctab = $read_c( $tt );
			$ptab = $read_pt( $NP, 4, -1 );
		}
		--$left;
		$c = $decode( $ctab );
		if ( $c <= 255 ) {
			$out .= chr( $c );
			++$olen;
			continue;
		}
		$mlen = $c - 253;
		$p    = $decode( $ptab );
		if ( $p > 1 ) {
			$p = ( 1 << ( $p - 1 ) ) + $getbits( $p - 1 );
		}
		$from = $olen - $p - 1;
		for ( $k = 0; $k < $mlen && $olen < $orig; $k++ ) {
			$out .= $out[ $from + $k ];
			++$olen;
		}
	}
	return $out;
}
