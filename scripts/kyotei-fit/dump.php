<?php
// LZH(番組表b・競走成績k)→ 1レース1行のJSON。選手の過去成績(その日より前だけ)も付ける。
define( 'ABSPATH', '/' );
class WP_Error { public function __construct( ...$a ) {} }
$base = '/home/user/my-first-project/sites/kyotei/plugins/kyotei-tools/includes/';
require $base . 'lzh.php';
require $base . 'parse.php';
$dir = $argv[1];
$out = fopen( $argv[2], 'w' );
$files = glob( $dir . '/b*.lzh' );
sort( $files );
$hist = array(); // toban => [n, win, top2, top3, st_sum, st_n, course=>[n,win]]
foreach ( $files as $bf ) {
	$ymd = '20' . substr( basename( $bf ), 1, 6 );
	$kf  = $dir . '/k' . substr( basename( $bf ), 1 );
	if ( ! is_file( $kf ) ) {
		continue;
	}
	$prog = kt_parse_program( kt_lzh_extract( file_get_contents( $bf ) ) );
	$res  = kt_parse_results( kt_lzh_extract( file_get_contents( $kf ) ) );
	$upd  = array();
	foreach ( $prog as $jcd => $v ) {
		foreach ( $v['races'] as $rno => $race ) {
			$rr = $res[ $jcd ][ $rno ] ?? null;
			if ( count( $race['entries'] ) !== 6 || empty( $rr['order'] ) ) {
				continue;
			}
			$byb = array();
			foreach ( $rr['order'] as $o ) {
				$byb[ (int) $o['boat'] ] = $o;
			}
			$ents = array();
			foreach ( $race['entries'] as $b => $e ) {
				$h      = $hist[ $e['toban'] ] ?? null;
				$o      = $byb[ $b ] ?? array();
				$ents[] = array(
					'b' => $b, 'toban' => $e['toban'], 'cls' => $e['class'], 'age' => $e['age'], 'wt' => $e['weight'],
					'nw' => $e['nat_win'], 'n2' => $e['nat_2'], 'lw' => $e['loc_win'], 'l2' => $e['loc_2'],
					'm2' => $e['motor_2'], 'b2' => $e['boat_2'], 'ser' => $e['series'],
					'h_n' => $h ? $h['n'] : 0, 'h_win' => $h ? $h['win'] : 0, 'h_t3' => $h ? $h['t3'] : 0,
					'h_st' => $h && $h['stn'] ? $h['st'] / $h['stn'] : null, 'h_stn' => $h ? $h['stn'] : 0,
					'h_c' => $h ? $h['c'] : array(),
					'place' => $o['place'] ?? null, 'course' => $o['course'] ?? null, 'ex' => $o['exhibit'] ?? null, 'st' => $o['st'] ?? null,
				);
				$upd[] = array( $e['toban'], $b, $o );
			}
			$tri = $rr['payouts']['sanrentan'] ?? array();
			fwrite( $out, json_encode( array( 'ymd' => $ymd, 'jcd' => $jcd, 'rno' => $rno, 'name' => $race['name'], 'day' => $v['day'], 'wind' => $rr['wind']['m'] ?? null, 'wave' => $rr['wave'] ?? null, 'kima' => $rr['kimarite'] ?? '', 'tri' => $tri, 'tan' => $rr['payouts']['tansho'] ?? array(), 'e' => $ents ), JSON_UNESCAPED_UNICODE ) . "\n" );
		}
	}
	// その日の結果を、翌日以降の「過去成績」に足す(同じ日のレースには使わない)
	foreach ( $upd as [ $t, $b, $o ] ) {
		$p = $o['place'] ?? null;
		if ( ! isset( $hist[ $t ] ) ) {
			$hist[ $t ] = array( 'n' => 0, 'win' => 0, 't3' => 0, 'st' => 0, 'stn' => 0, 'c' => array() );
		}
		$hist[ $t ]['n']++;
		$hist[ $t ]['win'] += 1 === $p ? 1 : 0;
		$hist[ $t ]['t3']  += is_int( $p ) && $p <= 3 ? 1 : 0;
		$st = is_numeric( $o['st'] ?? null ) ? (float) $o['st'] : null;
		if ( null !== $st && $st > 0 && $st < 1 ) {
			$hist[ $t ]['st'] += $st;
			$hist[ $t ]['stn']++;
		}
		$cc = ! empty( $o['course'] ) ? (int) $o['course'] : (int) $b;
		$hist[ $t ]['c'][ $cc ][0] = ( $hist[ $t ]['c'][ $cc ][0] ?? 0 ) + 1;
		$hist[ $t ]['c'][ $cc ][1] = ( $hist[ $t ]['c'][ $cc ][1] ?? 0 ) + ( 1 === $p ? 1 : 0 );
		$hist[ $t ]['c'][ $cc ][2] = ( $hist[ $t ]['c'][ $cc ][2] ?? 0 ) + ( is_int( $p ) && $p <= 3 ? 1 : 0 );
	}
	fwrite( STDERR, $ymd . ' ' );
}
fclose( $out );
