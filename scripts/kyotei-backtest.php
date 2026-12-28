<?php
/**
 * 競艇解析: 予想モデルの検証(過去の公式データで的中率・回収率を出す)
 * 使い方: php scripts/kyotei-backtest.php <LZHを置いたフォルダ> [k] [local] [motor]
 *   フォルダには bYYMMDD.lzh(番組表)と kYYMMDD.lzh(競走成績)を入れる。
 */
define( 'ABSPATH', '/' );
class WP_Error { public function __construct( public $c = '', public $m = '' ) {} }
function apply_filters( $h, $v ) { global $KT_OVERRIDE; return $KT_OVERRIDE ? array_merge( $v, $KT_OVERRIDE ) : $v; }
$base = dirname( __DIR__ ) . '/sites/kyotei/plugins/kyotei-tools/includes/';
require $base . 'lzh.php';
require $base . 'parse.php';
function get_option( $k, $d = false ) { return array(); }
function update_option( ...$a ) {}
require $base . 'model2.php';
require $base . 'predict.php';

$dir = $argv[1] ?? '.';
$KT_OVERRIDE = array();
foreach ( array( 2 => 'k', 3 => 'local', 4 => 'motor' ) as $i => $key ) {
	if ( isset( $argv[ $i ] ) ) {
		$KT_OVERRIDE[ $key ] = (float) $argv[ $i ];
	}
}
$n = $win = $hit = $cost = $ret = 0;
$ll = 0.0;
$cal = array();
$conf = array();
foreach ( glob( $dir . '/b*.lzh' ) as $bf ) {
	$kf = $dir . '/k' . substr( basename( $bf ), 1 );
	if ( ! is_file( $kf ) ) {
		continue;
	}
	$prog = kt_parse_program( kt_lzh_extract( file_get_contents( $bf ) ) );
	$res  = kt_parse_results( kt_lzh_extract( file_get_contents( $kf ) ) );
	foreach ( $prog as $jcd => $v ) {
		foreach ( $v['races'] as $rno => $race ) {
			if ( count( $race['entries'] ) < 6 || empty( $res[ $jcd ][ $rno ]['order'] ) ) {
				continue;
			}
			$p = kt_predict( $race['entries'] );
			$s = kt_settle( $p, $res[ $jcd ][ $rno ] );
			$w = kt_winner_of( $res[ $jcd ][ $rno ] );
			if ( $w ) {
				$ll += -log( max( 1e-6, $p['prob'][ $w ] ?? 1e-6 ) );
				$bin = min( 9, (int) floor( $p['conf'] * 10 ) );
				$cal[ $bin ]['n']   = ( $cal[ $bin ]['n'] ?? 0 ) + 1;
				$cal[ $bin ]['hit'] = ( $cal[ $bin ]['hit'] ?? 0 ) + ( $w === $p['order'][0] ? 1 : 0 );
				$cal[ $bin ]['p']   = ( $cal[ $bin ]['p'] ?? 0 ) + $p['conf'];
			}
			++$n;
			$win  += $s['win_hit'] ? 1 : 0;
			$hit  += $s['bet_hit'] ? 1 : 0;
			$cost += $s['cost'];
			$ret  += $s['return'];
			$band = $p['conf'] >= 0.6 ? 'conf60+' : ( $p['conf'] >= 0.45 ? 'conf45-60' : 'conf<45' );
			$conf[ $band ]['n']    = ( $conf[ $band ]['n'] ?? 0 ) + 1;
			$conf[ $band ]['win']  = ( $conf[ $band ]['win'] ?? 0 ) + ( $s['win_hit'] ? 1 : 0 );
			$conf[ $band ]['cost'] = ( $conf[ $band ]['cost'] ?? 0 ) + $s['cost'];
			$conf[ $band ]['ret']  = ( $conf[ $band ]['ret'] ?? 0 ) + $s['return'];
		}
	}
}
function kt_winner_of( $r ) { foreach ( $r['order'] as $o ) { if ( 1 === $o['place'] ) { return $o['boat']; } } return 0; }
printf( "logloss=%.4f  ", $ll / max( 1, $n ) );
printf( "races=%d  ◎1着=%.1f%%  3連単4点的中=%.1f%%  回収率=%.1f%%\n", $n, 100 * $win / max( 1, $n ), 100 * $hit / max( 1, $n ), 100 * $ret / max( 1, $cost ) );
ksort( $cal );
if ( getenv( 'CAL' ) ) {
	foreach ( $cal as $b => $c ) {
		printf( "  予想%.0f%%台: %5dレース  予想平均%.1f%% → 実際%.1f%%\n", $b * 10, $c['n'], 100 * $c['p'] / $c['n'], 100 * $c['hit'] / $c['n'] );
	}
}
ksort( $conf );
foreach ( $conf as $b => $c ) {
	printf( "  %-10s races=%5d ◎1着=%.1f%% 回収率=%.1f%%\n", $b, $c['n'], 100 * $c['win'] / $c['n'], 100 * $c['ret'] / $c['cost'] );
}
