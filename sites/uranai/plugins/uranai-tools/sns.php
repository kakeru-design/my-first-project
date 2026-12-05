<?php
/**
 * SNS(Instagram・Threads)の自動投稿用データ
 *
 * 日ごとに「投稿する時刻・画像(JPEG 1080×1350)・キャプション」を用意し、
 *   GET /wp-json/uranai/v1/sns?date=YYYY-MM-DD   (date 省略で今日。days=2 で翌日分も)
 * で返す。Muse などの投稿ツールはこれを読んで、時刻どおりに投稿する。
 *
 * 投稿の種類
 *   ranking   毎日 7:00   今日の12星座ランキング(3枚)
 *   pick      水・土 20:00 ピック占い(表紙+結果3枚+まとめ。文章は docs/sns/pick/*.md → pick-data.php)
 *   nenun-*   12月8日〜 12:00 来年の運勢(星座・九星を1日1つ)。12月7日と1月1日は一覧
 *
 * 画像は uploads/ut-sns/{日付}/ に保存し、14日たったら消す。
 * フォントは fonts/ のしっぽり明朝・Zen角ゴシック New(SIL Open Font License)。
 */

defined( 'ABSPATH' ) || exit;

const UT_SNS_W = 1080;
const UT_SNS_H = 1350;

/* ------------------------------------------------------------------
 * 画像の部品
 * ------------------------------------------------------------------ */

function ut_sns_font( $kind = 'body' ) {
	$files = array(
		'title' => 'ShipporiMincho-Bold.ttf',
		'bold'  => 'ZenKakuGothicNew-Bold.ttf',
		'body'  => 'ZenKakuGothicNew-Medium.ttf',
	);
	return __DIR__ . '/fonts/' . ( $files[ $kind ] ?? $files['body'] );
}

function ut_sns_color( $im, $hex, $alpha = 0 ) {
	$hex = ltrim( $hex, '#' );
	return imagecolorallocatealpha( $im, hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), $alpha );
}

/** 夜空の背景(深い紫のグラデーション+星+金の細い枠) */
function ut_sns_canvas( $seed ) {
	$im = imagecreatetruecolor( UT_SNS_W, UT_SNS_H );
	imagealphablending( $im, true );
	for ( $y = 0; $y < UT_SNS_H; $y++ ) {
		$t = $y / UT_SNS_H;
		$c = imagecolorallocate( $im, (int) ( 0x2B + ( 0x16 - 0x2B ) * $t ), (int) ( 0x1A + ( 0x0D - 0x1A ) * $t ), (int) ( 0x4A + ( 0x2A - 0x4A ) * $t ) );
		imageline( $im, 0, $y, UT_SNS_W, $y, $c );
	}
	mt_srand( crc32( (string) $seed ) );
	for ( $i = 0; $i < 110; $i++ ) {
		$x = mt_rand( 0, UT_SNS_W );
		$y = mt_rand( 0, UT_SNS_H );
		$r = mt_rand( 1, 4 );
		imagefilledellipse( $im, $x, $y, $r, $r, ut_sns_color( $im, mt_rand( 0, 3 ) ? '#F3EFFA' : '#C9A227', mt_rand( 30, 95 ) ) );
	}
	mt_srand();
	$gold = ut_sns_color( $im, '#C9A227', 40 );
	imagesetthickness( $im, 2 );
	imagerectangle( $im, 40, 40, UT_SNS_W - 41, UT_SNS_H - 41, $gold );
	imagerectangle( $im, 52, 52, UT_SNS_W - 53, UT_SNS_H - 53, ut_sns_color( $im, '#C9A227', 95 ) );
	imagesetthickness( $im, 1 );
	// 下の署名
	ut_sns_text( $im, '運勢日和  unsei-biyori.com', 24, UT_SNS_H - 112, '#C9A227', 'body' );
	return $im;
}

function ut_sns_width( $text, $size, $font ) {
	$b = imagettfbbox( $size, 0, $font, $text );
	return $b[2] - $b[0];
}

/** 日本語の折り返し(行頭に句読点・閉じかっこが来ないようにする) */
function ut_sns_wrap( $text, $size, $font, $max_w ) {
	$out = array();
	foreach ( preg_split( "/\n/u", (string) $text ) as $para ) {
		$chars = preg_split( '//u', $para, -1, PREG_SPLIT_NO_EMPTY );
		$line  = '';
		foreach ( $chars as $ch ) {
			if ( '' !== $line && ut_sns_width( $line . $ch, $size, $font ) > $max_w && false === mb_strpos( '、。,.!?！？」』)）ー〜・ぁぃぅぇぉっゃゅょァィゥェォッャュョ', $ch ) ) {
				$out[] = $line;
				$line  = '';
			}
			$line .= $ch;
		}
		$out[] = $line;
	}
	return $out;
}

/**
 * 文字を書く。$y は1行目の上端。戻り値は書き終わった下端の y。
 * $align: center / left(左端は $x)
 */
function ut_sns_text( $im, $text, $size, $y, $color, $kind = 'body', $align = 'center', $x = 110, $max_w = 860, $lh = 1.65 ) {
	$font  = ut_sns_font( $kind );
	$col   = is_int( $color ) ? $color : ut_sns_color( $im, $color );
	$line_h = (int) round( $size * 1.333 * $lh );
	foreach ( ut_sns_wrap( $text, $size, $font, $max_w ) as $line ) {
		$w  = ut_sns_width( $line, $size, $font );
		$lx = 'center' === $align ? (int) ( ( UT_SNS_W - $w ) / 2 ) : $x;
		imagettftext( $im, $size, 0, $lx, (int) ( $y + $size * 1.333 ), $col, $font, $line );
		$y += $line_h;
	}
	return $y;
}

/** 角丸の四角 */
function ut_sns_round_rect( $im, $x1, $y1, $x2, $y2, $r, $fill, $border = null ) {
	if ( null !== $border ) {
		ut_sns_round_rect( $im, $x1 - 3, $y1 - 3, $x2 + 3, $y2 + 3, $r + 3, $border );
	}
	imagefilledrectangle( $im, $x1 + $r, $y1, $x2 - $r, $y2, $fill );
	imagefilledrectangle( $im, $x1, $y1 + $r, $x2, $y2 - $r, $fill );
	foreach ( array( array( $x1 + $r, $y1 + $r ), array( $x2 - $r, $y1 + $r ), array( $x1 + $r, $y2 - $r ), array( $x2 - $r, $y2 - $r ) ) as $c ) {
		imagefilledellipse( $im, $c[0], $c[1], $r * 2, $r * 2, $fill );
	}
}

/** 金の小さな飾り線 */
function ut_sns_rule( $im, $y, $w = 160 ) {
	$gold = ut_sns_color( $im, '#C9A227', 30 );
	imageline( $im, (int) ( ( UT_SNS_W - $w ) / 2 ), $y, (int) ( ( UT_SNS_W + $w ) / 2 ), $y, $gold );
	imagefilledellipse( $im, (int) ( UT_SNS_W / 2 ), $y, 9, 9, $gold );
}

/* ------------------------------------------------------------------
 * 画像のデザイン(1枚ごと)。$s = array( 'type' => ..., ...データ )
 * ------------------------------------------------------------------ */

function ut_sns_render( array $s, $seed ) {
	$im   = ut_sns_canvas( $seed );
	$gold = '#C9A227';
	$lav  = '#F3EFFA';
	$soft = '#CFC4EA';
	switch ( $s['type'] ) {
		case 'cover':
			$y = 230;
			if ( ! empty( $s['kicker'] ) ) {
				$y = ut_sns_text( $im, $s['kicker'], 32, $y, $gold, 'bold' ) + 30;
			}
			ut_sns_rule( $im, $y );
			$y = ut_sns_text( $im, $s['title'], (int) ( $s['size'] ?? 64 ), $y + 50, $lav, 'title', 'center', 110, 860, 1.35 ) + 30;
			if ( ! empty( $s['lead'] ) ) {
				$y = ut_sns_text( $im, $s['lead'], 34, $y + 10, $soft, 'body', 'center', 110, 820 ) + 20;
			}
			if ( ! empty( $s['big'] ) ) {
				$y = ut_sns_text( $im, $s['big'], 46, $y + 40, $gold, 'title', 'center', 110, 860, 1.4 );
			}
			if ( ! empty( $s['foot'] ) ) {
				ut_sns_text( $im, $s['foot'], 30, UT_SNS_H - 250, $soft, 'body' );
			}
			break;

		case 'ranking_top': // 1〜3位
			$y = ut_sns_text( $im, $s['date'], 32, 120, $gold, 'bold' );
			$y = ut_sns_text( $im, '今日の12星座ランキング', 56, $y + 6, $lav, 'title' ) + 30;
			foreach ( $s['rows'] as $i => $r ) {
				$h = 0 === $i ? 300 : 240;
				ut_sns_round_rect( $im, 110, $y, UT_SNS_W - 110, $y + $h, 24, ut_sns_color( $im, 0 === $i ? '#4A2F86' : '#38235F' ), 0 === $i ? ut_sns_color( $im, $gold ) : null );
				$ty = ut_sns_text( $im, $r['rank'] . '位  ' . $r['name'], 0 === $i ? 54 : 42, $y + 26, 0 === $i ? $gold : $lav, 'title', 'left', 150 );
				ut_sns_text( $im, $r['text'], 0 === $i ? 30 : 27, $ty, $lav, 'body', 'left', 150, UT_SNS_W - 300, 1.55 );
				$y += $h + 28;
			}
			break;

		case 'ranking_rest': // 4〜12位
			$y = ut_sns_text( $im, $s['date'], 30, 110, $gold, 'bold' );
			$y = ut_sns_text( $im, '4位〜12位', 48, $y + 4, $lav, 'title' ) + 24;
			foreach ( $s['rows'] as $r ) {
				ut_sns_text( $im, $r['rank'] . '位', 34, $y, $gold, 'bold', 'left', 130 );
				ut_sns_text( $im, $r['name'], 36, $y - 2, $lav, 'title', 'left', 240 );
				ut_sns_text( $im, $r['note'], 25, $y + 4, $soft, 'body', 'left', 470, 500, 1.3 );
				$y += 103;
			}
			break;

		case 'pick_cover':
			$y = ut_sns_text( $im, 'ピック占い', 32, 150, $gold, 'bold' );
			$y = ut_sns_text( $im, $s['theme'], mb_strlen( $s['theme'] ) > 12 ? 44 : 52, $y + 10, $lav, 'title', 'center', 90, 900, 1.35 );
			$y = ut_sns_text( $im, '直感で1枚、選んでください', 34, $y + 20, $soft, 'body' ) + 70;
			$cw = 250;
			$gap = 45;
			$x0 = (int) ( ( UT_SNS_W - ( $cw * 3 + $gap * 2 ) ) / 2 );
			foreach ( $s['cards'] as $i => $kanji ) {
				$x = $x0 + $i * ( $cw + $gap );
				ut_sns_round_rect( $im, $x, $y, $x + $cw, $y + 400, 20, ut_sns_color( $im, '#3A2468' ), ut_sns_color( $im, $gold ) );
				imagerectangle( $im, $x + 18, $y + 18, $x + $cw - 18, $y + 382, ut_sns_color( $im, $gold, 70 ) );
				$f = ut_sns_font( 'title' );
				$w = ut_sns_width( $kanji, 96, $f );
				imagettftext( $im, 96, 0, (int) ( $x + ( $cw - $w ) / 2 ), $y + 250, ut_sns_color( $im, $gold ), $f, $kanji );
				$n = (string) ( $i + 1 );
				$w = ut_sns_width( $n, 44, ut_sns_font( 'bold' ) );
				imagettftext( $im, 44, 0, (int) ( $x + ( $cw - $w ) / 2 ), $y + 490, ut_sns_color( $im, $lav ), ut_sns_font( 'bold' ), $n );
			}
			ut_sns_text( $im, '結果は次の画像から  →', 30, UT_SNS_H - 215, $soft, 'body' );
			break;

		case 'pick_result':
			$y = ut_sns_text( $im, $s['num'] . '  「' . $s['kanji'] . '」を選んだあなたへ', 34, 170, $gold, 'bold' ) + 20;
			ut_sns_rule( $im, $y );
			$y = ut_sns_text( $im, $s['title'], 54, $y + 40, $lav, 'title', 'center', 110, 860, 1.35 ) + 30;
			$y = ut_sns_text( $im, $s['body'], 33, $y, $lav, 'body', 'left', 140, 800, 1.7 ) + 36;
			ut_sns_round_rect( $im, 140, $y, UT_SNS_W - 140, $y + 210, 20, ut_sns_color( $im, '#3D2770' ) );
			$yy = ut_sns_text( $im, '開運アクション', 26, $y + 24, $gold, 'bold', 'left', 180 );
			$yy = ut_sns_text( $im, $s['action'], 30, $yy - 6, $lav, 'body', 'left', 180, 720, 1.4 );
			ut_sns_text( $im, 'ラッキーカラー  ' . $s['color'], 28, $yy + 8, $lav, 'body', 'left', 180, 720 );
			break;

		case 'nenun_list': // 星座・九星のキーワード一覧
			$y = ut_sns_text( $im, $s['kicker'], 30, 120, $gold, 'bold' );
			$y = ut_sns_text( $im, $s['title'], 46, $y + 6, $lav, 'title' ) + 30;
			$row = (int) floor( ( UT_SNS_H - 230 - $y ) / max( 1, count( $s['rows'] ) ) );
			foreach ( $s['rows'] as $r ) {
				ut_sns_text( $im, $r['name'], 34, $y, $gold, 'title', 'left', 120 );
				ut_sns_text( $im, $r['keyword'], 28, $y + 4, $lav, 'body', 'left', 340, 620, 1.3 );
				$y += $row;
			}
			break;

		case 'text': // 見出し+本文
			$y = ut_sns_text( $im, $s['kicker'] ?? '', 30, 170, $gold, 'bold' ) + 10;
			ut_sns_rule( $im, $y );
			$y = ut_sns_text( $im, $s['title'], 50, $y + 40, $lav, 'title', 'center', 110, 860, 1.35 ) + 40;
			foreach ( (array) $s['items'] as $item ) {
				if ( is_array( $item ) ) {
					$y = ut_sns_text( $im, $item[0], 28, $y, $gold, 'bold', 'left', 140 );
					$y = ut_sns_text( $im, $item[1], 31, $y - 4, $lav, 'body', 'left', 140, 800, 1.6 ) + 26;
				} else {
					$y = ut_sns_text( $im, $item, 33, $y, $lav, 'body', 'left', 140, 800, 1.8 ) + 26;
				}
			}
			break;

		case 'cta':
			$y = ut_sns_text( $im, $s['kicker'] ?? '月詠灯より', 30, 300, $gold, 'bold' ) + 10;
			ut_sns_rule( $im, $y );
			$y = ut_sns_text( $im, $s['title'], 50, $y + 50, $lav, 'title', 'center', 110, 860, 1.4 ) + 40;
			$y = ut_sns_text( $im, $s['body'], 32, $y, $soft, 'body', 'center', 130, 820, 1.8 ) + 60;
			ut_sns_round_rect( $im, 200, $y, UT_SNS_W - 200, $y + 110, 55, ut_sns_color( $im, $gold ) );
			ut_sns_text( $im, $s['button'] ?? 'プロフィールのリンクから', 32, $y + 26, '#2B1A4A', 'bold' );
			break;
	}
	return $im;
}

/* ------------------------------------------------------------------
 * 投稿の中身(画像の設計図+キャプション)
 * ------------------------------------------------------------------ */

/** ピック占いの原稿(pick-data.php) */
function ut_sns_pick_sets() {
	static $sets = null;
	if ( null === $sets ) {
		$file = __DIR__ . '/pick-data.php';
		$sets = is_readable( $file ) ? array_values( (array) include $file ) : array();
	}
	return $sets;
}

/** その日の投稿の一覧 */
function ut_sns_posts( DateTimeImmutable $day ) {
	$day   = $day->setTime( 0, 0 );
	$ymd   = $day->format( 'Y-m-d' );
	$label = $day->format( 'n月j日' ) . '(' . ut_weekday( $day ) . ')';
	$site  = home_url( '/' );
	$posts = array();

	// 1. 毎朝のランキング
	$r    = ut_zodiac_ranking( $day );
	$g    = ut_greetings();
	$msg  = str_replace( '{top}', $r[0]['name'], $g[ (int) floor( ut_rand( 'greet-' . $ymd, 'g' ) * count( $g ) ) % count( $g ) ] );
	$rest = array();
	foreach ( array_slice( $r, 3 ) as $x ) {
		$rest[] = array( 'rank' => $x['rank'], 'name' => $x['name'], 'note' => 'ラッキーカラー ' . ( is_array( $x['color'] ) ? $x['color'][0] : $x['color'] ) );
	}
	$posts[] = array(
		'kind'      => 'ranking',
		'time'      => '07:00',
		'slides'    => array(
			array(
				'type' => 'ranking_top',
				'date' => $day->format( 'Y年n月j日' ) . '(' . ut_weekday( $day ) . ')',
				'rows' => array_map( fn( $x ) => array( 'rank' => $x['rank'], 'name' => $x['name'], 'text' => ut_x_short( $x['text'], 0 === $x['rank'] - 1 ? 70 : 44 ) ), array_slice( $r, 0, 3 ) ),
			),
			array( 'type' => 'ranking_rest', 'date' => $label, 'rows' => $rest ),
			array(
				'type'   => 'cta',
				'kicker' => '月詠灯からのひとこと',
				'title'  => 'あなたの星座は何位でしたか?',
				'body'   => $msg . "\n\n恋愛運・仕事運・金運と、ラッキーアイテムはサイトで見られます。",
			),
		),
		'instagram' => implode(
			"\n",
			array(
				'🌙' . $label . 'の12星座ランキング',
				'',
				'1位 ' . $r[0]['name'],
				'2位 ' . $r[1]['name'],
				'3位 ' . $r[2]['name'],
				'',
				$msg,
				'',
				'あなたの星座は何位でしたか? コメントで教えてくださいね。',
				'恋愛運・仕事運・金運はプロフィールのリンクから。',
				'',
				'#今日の運勢 #星座占い #12星座占い #12星座ランキング #占い #開運 #運勢日和',
			)
		),
		'threads'   => ut_threads_compose(
			array(
				'🌙' . $label . 'の12星座ランキング',
				'',
				'1位 ' . $r[0]['name'],
				array( 'opt' => '「' . ut_x_short( $r[0]['text'], 60 ) . '」' ),
				'2位 ' . $r[1]['name'],
				'3位 ' . $r[2]['name'],
				'',
				'あなたの星座は何位でしたか?',
				$site,
				'#今日の運勢 #星座占い',
			)
		),
	);

	// 2. ピック占い(水曜・土曜の夜)
	$sets = ut_sns_pick_sets();
	$dow  = (int) $day->format( 'N' );
	if ( $sets && in_array( $dow, array( 3, 6 ), true ) ) {
		// 2026年12月5日(土)を1回目として、水・土ごとに docs/sns/pick の番号順に進む(年末年始の回が12〜1月に来るように)
		$start = new DateTimeImmutable( '2026-12-05', new DateTimeZone( 'Asia/Tokyo' ) );
		$weeks = intdiv( (int) $start->diff( $day )->format( '%r%a' ), 7 );
		$n     = max( 0, $weeks * 2 + ( 3 === $dow ? 1 : 0 ) );
		$set   = $sets[ $n % count( $sets ) ];
		$cards = array_map( fn( $c ) => $c['kanji'], $set['cards'] );
		$slides = array( array( 'type' => 'pick_cover', 'theme' => $set['theme'], 'cards' => $cards ) );
		foreach ( $set['cards'] as $i => $c ) {
			$slides[] = array_merge( array( 'type' => 'pick_result', 'num' => $i + 1 ), $c );
		}
		$slides[] = array(
			'type'  => 'cta',
			'title' => 'どのカードを選びましたか?',
			'body'  => "選んだ番号を、コメントでそっと教えてくださいね。\n\n毎日の12星座ランキングと、九星気学の無料診断はサイトで。",
		);
		$posts[] = array(
			'kind'      => 'pick',
			'time'      => '20:00',
			'slides'    => $slides,
			'instagram' => implode(
				"\n",
				array(
					'🕯ピック占い「' . $set['theme'] . '」',
					'',
					'直感で1枚、選んでみてください。',
					'1 「' . $cards[0] . '」 / 2 「' . $cards[1] . '」 / 3 「' . $cards[2] . '」',
					'',
					'結果は画像をスワイプして見てくださいね。',
					'選んだ番号を、コメントで教えてもらえたらうれしいです。',
					'',
					'あとで見返したい方は保存しておいてくださいね。',
					'',
					'#ピック占い #タロット占い #占い #今日の運勢 #開運 #直感 #運勢日和',
				)
			),
			'threads'   => ut_threads_compose(
				array(
					'🕯ピック占い「' . $set['theme'] . '」',
					'直感で1枚選んでください。',
					'',
					'1 「' . $cards[0] . '」 / 2 「' . $cards[1] . '」 / 3 「' . $cards[2] . '」',
					'',
					'結果は画像をめくって見てくださいね。何番を選んだか、返信で教えてもらえたらうれしいです。',
					'#ピック占い #占い',
				)
			),
		);
	}

	// 3. 来年(1月は今年)の運勢
	$posts = array_merge( $posts, ut_sns_nenun_posts( $day ) );

	foreach ( $posts as &$p ) {
		$p['id']      = $ymd . '-' . $p['kind'];
		$p['post_at'] = $ymd . 'T' . $p['time'] . ':00+09:00';
	}
	unset( $p );
	return $posts;
}

/** 年間の運勢の告知(12月7日=一覧、12月8日から1日1つ、1月1日=一覧) */
function ut_sns_nenun_posts( DateTimeImmutable $day ) {
	if ( ! function_exists( 'ut_nenun' ) ) {
		return array();
	}
	$m    = (int) $day->format( 'n' );
	$d    = (int) $day->format( 'j' );
	$year = 12 === $m ? (int) $day->format( 'Y' ) + 1 : (int) $day->format( 'Y' );
	$all  = ut_nenun_all()[ $year ] ?? array();
	if ( ! $all ) {
		return array();
	}
	$signs = array_keys( ut_zodiac_signs() );
	$stars = array_keys( ut_nenun_star_keys() );
	$keys  = array_values( array_filter( array_merge( $signs, $stars ), fn( $k ) => isset( $all[ $k ] ) ) );
	$cta   = array(
		'type'  => 'cta',
		'title' => $year . "年の運勢\n全文はサイトで",
		'body'  => "恋愛運・仕事運・金運と、運気が上がりやすい月を、星座と九星ごとにまとめました。\n本命星がわからない方は、九星気学の無料診断で調べられます。",
	);
	$tags_ig = '#' . $year . '年の運勢 #星座占い #12星座占い #九星気学 #年運 #開運 #運勢日和';
	$url     = home_url( '/unsei/' . $year . '/' );

	if ( ( 12 === $m && 7 === $d ) || ( 1 === $m && 1 === $d ) ) {
		$rows = fn( $list ) => array_map( fn( $k ) => array( 'name' => ut_nenun_name( $k ), 'keyword' => $all[ $k ]['keyword'] ?? '' ), $list );
		$sg   = array_values( array_filter( $signs, fn( $k ) => isset( $all[ $k ] ) ) );
		$st   = array_values( array_filter( $stars, fn( $k ) => isset( $all[ $k ] ) ) );
		$slides = array(
			array(
				'type'   => 'cover',
				'kicker' => 1 === $m ? 'あけましておめでとうございます' : '年間の運勢を公開しました',
				'title'  => $year . "年\n12星座と九星の運勢",
				'lead'   => 'あなたの一年のキーワードは?',
				'foot'   => 'スワイプして、あなたの星座を  →',
			),
			array( 'type' => 'nenun_list', 'kicker' => $year . '年のキーワード', 'title' => '12星座(前半)', 'rows' => $rows( array_slice( $sg, 0, 6 ) ) ),
			array( 'type' => 'nenun_list', 'kicker' => $year . '年のキーワード', 'title' => '12星座(後半)', 'rows' => $rows( array_slice( $sg, 6 ) ) ),
		);
		if ( $st ) {
			$slides[] = array( 'type' => 'nenun_list', 'kicker' => $year . '年のキーワード', 'title' => '九星', 'rows' => $rows( $st ) );
		}
		$slides[] = $cta;
		return array(
			array(
				'kind'      => 'nenun-all',
				'time'      => '12:00',
				'slides'    => $slides,
				'instagram' => implode( "\n", array( '🌙' . $year . '年の運勢を公開しました', '', '12星座と九星、それぞれの一年のキーワードをまとめました。', 'あなたの星座のキーワードは、どんな言葉でしたか?', '', '恋愛運・仕事運・金運の全文はプロフィールのリンクから。', 'あとで見返せるよう、保存しておいてくださいね。', '', $tags_ig ) ),
				'threads'   => ut_threads_compose( array( '🌙' . $year . '年の運勢を公開しました', '', '12星座と九星、それぞれの一年のキーワードと、恋愛運・仕事運・金運をまとめています。', $url, '#' . $year . '年の運勢 #星座占い' ) ),
			),
		);
	}

	if ( 12 !== $m || $d < 8 ) {
		return array();
	}
	$i = $d - 8;
	if ( ! isset( $keys[ $i ] ) ) {
		return array();
	}
	$key    = $keys[ $i ];
	$x      = $all[ $key ];
	$name   = ut_nenun_name( $key );
	$is_sig = in_array( $key, $signs, true );
	$plain  = fn( $t ) => trim( preg_replace( '/\s+/u', '', wp_strip_all_tags( (string) $t ) ) );
	$over   = $plain( $x['overall'] ?? '' );
	$parts  = preg_split( '/(?<=。)/u', $over, -1, PREG_SPLIT_NO_EMPTY );
	$lead   = '';
	foreach ( $parts as $s ) {
		if ( mb_strlen( $lead . $s ) > 150 && '' !== $lead ) {
			break;
		}
		$lead .= $s;
	}
	$months = array_map( fn( $mm ) => (int) $mm[0] . '月', (array) ( $x['months'] ?? array() ) );
	$items  = array();
	if ( $months ) {
		$items[] = array( '運気が上がりやすい月', implode( '・', $months ) );
	}
	if ( ! empty( $x['color'] ) ) {
		$items[] = array( 'ラッキーカラー', $x['color'] );
	}
	if ( ! empty( $x['item'] ) ) {
		$items[] = array( 'ラッキーアイテム', $x['item'] );
	}
	$who = $is_sig ? ut_zodiac_signs()[ $key ]['period'] . '生まれ' : '本命星が' . $name . 'の方';
	return array(
		array(
			'kind'      => 'nenun-' . $key,
			'time'      => '12:00',
			'slides'    => array(
				array(
					'type'   => 'cover',
					'kicker' => $year . '年の運勢',
					'title'  => $name,
					'size'   => 96,
					'lead'   => $who,
					'big'    => '「' . ( $x['keyword'] ?? '' ) . '」',
					'foot'   => 'スワイプして続きを  →',
				),
				array( 'type' => 'text', 'kicker' => $name . 'の' . $year . '年', 'title' => '総合運', 'items' => array( $lead ) ),
				array( 'type' => 'text', 'kicker' => $name . 'の' . $year . '年', 'title' => '開運のヒント', 'items' => $items ),
				$cta,
			),
			'instagram' => implode( "\n", array( '🌙' . $name . 'の' . $year . '年の運勢', '', 'キーワードは「' . ( $x['keyword'] ?? '' ) . '」。', $lead, '', '恋愛運・仕事運・金運の全文はプロフィールのリンクから。', $name . 'の方や、大切な人が' . $name . 'の方は、保存しておいてくださいね。', '', $tags_ig . ' #' . preg_replace( '/[^\p{L}\p{N}]/u', '', $name ) ) ),
			'threads'   => ut_threads_compose( array( '🌙' . $name . 'の' . $year . '年の運勢', '', 'キーワードは「' . ( $x['keyword'] ?? '' ) . '」', array( 'opt' => $lead ), '', '恋愛運・仕事運・金運はこちら', ut_nenun_url( $year, $key ), '#' . $year . '年の運勢 #星座占い' ) ),
		),
	);
}

/* ------------------------------------------------------------------
 * 画像ファイル(uploads/ut-sns/{日付}/)
 * ------------------------------------------------------------------ */

function ut_sns_dir( $ymd ) {
	$up = wp_upload_dir( null, false );
	return array( $up['basedir'] . '/ut-sns/' . $ymd, $up['baseurl'] . '/ut-sns/' . $ymd );
}

/** 投稿の画像を用意して URL の配列を返す(すでにあれば作らない) */
function ut_sns_images( array $post ) {
	$ymd = substr( $post['id'], 0, 10 );
	[ $dir, $url ] = ut_sns_dir( $ymd );
	wp_mkdir_p( $dir );
	$hash = substr( md5( wp_json_encode( $post['slides'] ) . UT_SNS_DESIGN ), 0, 8 );
	$urls = array();
	foreach ( $post['slides'] as $i => $s ) {
		$name = $post['kind'] . '-' . ( $i + 1 ) . '-' . $hash . '.jpg';
		if ( ! file_exists( $dir . '/' . $name ) ) {
			$im = ut_sns_render( $s, $post['id'] . $i );
			imagejpeg( $im, $dir . '/' . $name, 90 );
			imagedestroy( $im );
		}
		$urls[] = $url . '/' . $name;
	}
	return $urls;
}
const UT_SNS_DESIGN = '1';

/** 投稿ツール向けの形 */
function ut_sns_feed( DateTimeImmutable $day, $days = 1 ) {
	$out = array();
	for ( $i = 0; $i < $days; $i++ ) {
		foreach ( ut_sns_posts( $day->modify( "+{$i} day" ) ) as $p ) {
			$images = ut_sns_images( $p );
			$out[]  = array(
				'id'        => $p['id'],
				'kind'      => $p['kind'],
				'post_at'   => $p['post_at'],
				'images'    => $images,
				'instagram' => array( 'caption' => $p['instagram'], 'images' => $images ),
				'threads'   => array( 'text' => $p['threads'], 'images' => $images ),
			);
		}
	}
	return $out;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'uranai/v1',
			'/sns',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'date' => array( 'type' => 'string' ),
					'days' => array( 'type' => 'integer' ),
				),
				'callback'            => function ( WP_REST_Request $req ) {
					$today = ut_today()->setTime( 0, 0 );
					$day   = $today;
					if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $req['date'] ) ) {
						$day = new DateTimeImmutable( $req['date'], new DateTimeZone( 'Asia/Tokyo' ) );
					}
					$diff = (int) $today->diff( $day )->format( '%r%a' );
					if ( $diff < -1 || $diff > 7 ) {
						return new WP_Error( 'ut_sns_range', '日付は昨日から7日後までです。', array( 'status' => 400 ) );
					}
					$days = max( 1, min( 3, (int) ( $req['days'] ?: 1 ) ) );
					return array(
						'site'     => '運勢日和',
						'timezone' => 'Asia/Tokyo',
						'rules'    => '投稿時刻(post_at)どおりに、images を順番どおりの複数枚投稿にする。キャプションは変えずに使う。',
						'posts'    => ut_sns_feed( $day, $days ),
					);
				},
			)
		);
	}
);

/* 毎日0時すぎに今日と明日の画像を作り、14日より前の画像を消す */
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'ut_sns_daily' ) ) {
			$t = ut_today()->setTime( 0, 5 )->modify( '+1 day' );
			wp_schedule_event( $t->getTimestamp(), 'daily', 'ut_sns_daily' );
		}
	}
);
add_action(
	'ut_sns_daily',
	function () {
		ut_sns_feed( ut_today()->setTime( 0, 0 ), 2 );
		$base = dirname( ut_sns_dir( 'x' )[0] );
		foreach ( (array) glob( $base . '/*', GLOB_ONLYDIR ) as $dir ) {
			$ymd = basename( $dir );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) && $ymd < ut_today()->modify( '-14 day' )->format( 'Y-m-d' ) ) {
				array_map( 'unlink', (array) glob( $dir . '/*.jpg' ) );
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
	}
);

/* ------------------------------------------------------------------
 * 管理画面: ツール → SNSの投稿(月詠灯)
 * ------------------------------------------------------------------ */
add_action(
	'admin_menu',
	function () {
		add_management_page(
			'SNSの投稿(月詠灯)',
			'SNSの投稿(月詠灯)',
			'edit_posts',
			'ut-sns',
			function () {
				$day  = ut_today()->setTime( 0, 0 );
				$off  = isset( $_GET['d'] ) ? max( 0, min( 7, (int) $_GET['d'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
				$day  = $day->modify( "+{$off} day" );
				$feed = ut_sns_feed( $day );
				echo '<div class="wrap"><h1>SNSの投稿(月詠灯) ' . esc_html( $day->format( 'n月j日' ) . '(' . ut_weekday( $day ) . ')' ) . '</h1>';
				echo '<p>';
				for ( $i = 0; $i <= 7; $i++ ) {
					$d = ut_today()->modify( "+{$i} day" );
					echo $i === $off ? '<strong>' : '<a href="' . esc_url( add_query_arg( array( 'page' => 'ut-sns', 'd' => $i ), admin_url( 'tools.php' ) ) ) . '">';
					echo esc_html( $d->format( 'n/j' ) . '(' . ut_weekday( $d ) . ')' );
					echo $i === $off ? '</strong>' : '</a>';
					echo ' ';
				}
				echo '</p>';
				echo '<p>投稿ツール(Muse など)用のデータ: <code>' . esc_html( home_url( '/?rest_route=/uranai/v1/sns' ) ) . '</code>(<code>&amp;date=YYYY-MM-DD</code> で日付指定、<code>&amp;days=2</code> で翌日分も。/wp-json/ の形は、サーバーの国外アクセス制限で海外からは開けないことがあるため、この形を使う)</p>';
				foreach ( $feed as $p ) {
					echo '<hr><h2>' . esc_html( substr( $p['post_at'], 11, 5 ) . ' ' . $p['kind'] ) . '</h2><div style="display:flex;gap:8px;flex-wrap:wrap">';
					foreach ( $p['images'] as $u ) {
						echo '<a href="' . esc_url( $u ) . '" target="_blank"><img src="' . esc_url( $u ) . '" width="216" height="270" style="border-radius:6px"></a>';
					}
					echo '</div><h3>Instagram</h3><textarea readonly rows="10" style="width:100%;max-width:640px" onclick="this.select()">' . esc_textarea( $p['instagram']['caption'] ) . '</textarea>';
					echo '<h3>Threads</h3><textarea readonly rows="7" style="width:100%;max-width:640px" onclick="this.select()">' . esc_textarea( $p['threads']['text'] ) . '</textarea>';
				}
				echo '</div>';
			}
		);
	}
);
