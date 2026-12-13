<?php
/**
 * 作品ごとのページと、同人・ゲームの集客用ページ
 *   /item/{content_id}/                  作品ページ(サンプル動画・価格の推移・最安値・セール終了日・サンプル画像・似ている作品)
 *   /doujin/circle/  /doujin/circle/{id}/  サークルから探す/サークル別の作品
 *   /game/brand/     /game/brand/{id}/     ブランドから探す/ブランド別の作品
 *   /doujin/ranking/ /game/ranking/        人気ランキング TOP100
 *   /doujin/new/     /game/new/            新作
 *
 * 作品ページは、毎朝の価格の記録(fz_items テーブル)にある作品だけを作る(記録は60日で消える)。
 * サークル・ブランドは、記録にある作品から集計し、2作品以上あるものだけ検索エンジンに登録する。
 */

defined( 'ABSPATH' ) || exit;

/** 売り場ごとの「作り手」の呼び方とURL */
function fz_maker_kinds() {
	return array(
		'doujin' => array( 'slug' => 'circle', 'label' => 'サークル' ),
		'pcgame' => array( 'slug' => 'brand', 'label' => 'ブランド' ),
	);
}

function fz_item_url( $cid ) {
	return home_url( '/item/' . rawurlencode( strtolower( (string) $cid ) ) . '/' );
}

function fz_maker_url( $fk, $id = '' ) {
	$k = fz_maker_kinds()[ $fk ] ?? null;
	return $k ? fz_floor_url( $fk ) . $k['slug'] . '/' . ( '' !== $id ? $id . '/' : '' ) : '';
}

function fz_floor_list_url( $fk, $type ) {
	return fz_floor_url( $fk ) . $type . '/';
}

/* ------------------------------------------------------------------
 * 記録からの読み出し
 * ------------------------------------------------------------------ */

/** 記録にある作品の content_id 一覧(カードのリンク先を作品ページにするかどうかに使う) */
function fz_tracked_ids() {
	static $ids = null;
	if ( null !== $ids ) {
		return $ids;
	}
	$ids = array();
	if ( ! function_exists( 'fz_pt_tables' ) ) {
		return $ids;
	}
	global $wpdb;
	$items = fz_pt_tables()[1];
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $items ) ) !== $items ) {
		return $ids;
	}
	$ids = array_flip( (array) $wpdb->get_col( "SELECT content_id FROM {$items}" ) ); // phpcs:ignore WordPress.DB
	return $ids;
}

function fz_is_tracked( $cid ) {
	return '' !== (string) $cid && isset( fz_tracked_ids()[ (string) $cid ] );
}

/** 記録にある作品データ */
function fz_tracked_item( $cid ) {
	global $wpdb;
	$items = fz_pt_tables()[1];
	$data  = $wpdb->get_var( $wpdb->prepare( "SELECT data FROM {$items} WHERE content_id = %s", $cid ) ); // phpcs:ignore WordPress.DB
	$item  = $data ? json_decode( $data, true ) : null;
	return is_array( $item ) ? $item : null;
}

/** 価格の記録(古い順) */
function fz_price_history( $cid ) {
	global $wpdb;
	$prices = fz_pt_tables()[0];
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT recorded_on, price, list_price, campaign_end FROM {$prices} WHERE content_id = %s ORDER BY recorded_on ASC", $cid ), ARRAY_A ); // phpcs:ignore WordPress.DB
}

/** 作品のサークル・ブランド(id, name) */
function fz_item_maker( $item ) {
	$m = $item['iteminfo']['maker'][0] ?? null;
	return $m && ctype_digit( (string) ( $m['id'] ?? '' ) ) ? array( 'id' => (string) $m['id'], 'name' => (string) ( $m['name'] ?? '' ) ) : null;
}

/**
 * 記録にある作品から集計したサークル・ブランド
 * @return array<string, array{name: string, count: int}> 作品数の多い順
 */
function fz_makers( $fk ) {
	$key  = 'fz_makers_' . $fk;
	$list = get_transient( $key );
	if ( is_array( $list ) ) {
		return $list;
	}
	$list = array();
	foreach ( fz_pt_snapshot()['rows'] as $r ) {
		if ( fz_item_floor_key( $r['item'] ) !== $fk ) {
			continue;
		}
		$m = fz_item_maker( $r['item'] );
		if ( $m ) {
			$list[ $m['id'] ] = array(
				'name'  => $m['name'],
				'count' => ( $list[ $m['id'] ]['count'] ?? 0 ) + 1,
			);
		}
	}
	uasort( $list, fn( $a, $b ) => array( $b['count'], $a['name'] ) <=> array( $a['count'], $b['name'] ) );
	set_transient( $key, $list, 6 * HOUR_IN_SECONDS );
	return $list;
}

/* ------------------------------------------------------------------
 * ページの判定(pages.php の fz_view から呼ぶ)
 * ------------------------------------------------------------------ */

function fz_item_view( $view, $id ) {
	$floor = fz_floor_from_slug( (string) get_query_var( 'fz_floor' ) );
	switch ( $view ) {
		case 'item':
			$cid  = strtolower( $id );
			$item = preg_match( '/^[a-z0-9_]{3,64}$/', $cid ) && fz_is_tracked( $cid ) ? fz_tracked_item( $cid ) : null;
			return $item ? array( 'view' => 'item', 'id' => $cid, 'data' => $item, 'indexed' => true ) : array( 'view' => '404' );
		case 'maker':
			if ( ! isset( fz_maker_kinds()[ $floor ] ) || ! in_array( $floor, fz_floors(), true ) || (string) get_query_var( 'fz_kind' ) !== fz_maker_kinds()[ $floor ]['slug'] ) {
				return array( 'view' => '404' );
			}
			if ( '' === $id ) {
				return array( 'view' => 'maker-index', 'floor' => $floor );
			}
			$makers = fz_makers( $floor );
			if ( isset( $makers[ $id ] ) ) {
				return array( 'view' => 'maker', 'floor' => $floor, 'id' => $id, 'data' => $makers[ $id ], 'indexed' => $makers[ $id ]['count'] >= 2 );
			}
			// 記録にないサークル: APIで作品があれば表示する(検索エンジンには登録しない)
			$items = ctype_digit( $id ) ? fz_items( array( 'floor_key' => $floor, 'article' => 'maker', 'article_id' => $id, 'hits' => 1 ) ) : array();
			$m     = ( ! is_wp_error( $items ) && $items ) ? fz_item_maker( $items[0] ) : null;
			return $m && $m['id'] === $id ? array( 'view' => 'maker', 'floor' => $floor, 'id' => $id, 'data' => array( 'name' => $m['name'], 'count' => 0 ), 'indexed' => false ) : array( 'view' => '404' );
		case 'list':
			return isset( fz_maker_kinds()[ $floor ] ) && in_array( $floor, fz_floors(), true ) && in_array( $id, array( 'ranking', 'new' ), true )
				? array( 'view' => 'list', 'floor' => $floor, 'id' => $id )
				: array( 'view' => '404' );
	}
	return null;
}

function fz_item_view_url( array $v ) {
	switch ( $v['view'] ) {
		case 'item':
			return fz_item_url( $v['id'] );
		case 'maker':
			return fz_maker_url( $v['floor'], $v['id'] );
		case 'maker-index':
			return fz_maker_url( $v['floor'] );
		case 'list':
			return fz_floor_list_url( $v['floor'], $v['id'] );
	}
	return null;
}

function fz_item_view_meta( array $v ) {
	$cat = fz_floor_catalog();
	switch ( $v['view'] ) {
		case 'item':
			$it    = $v['data'];
			$title = (string) ( $it['title'] ?? '' );
			$short = mb_strlen( $title ) > 40 ? mb_substr( $title, 0, 40 ) . '…' : $title;
			$fk    = fz_item_floor_key( $it );
			$pr    = fz_item_prices( $it );
			$crumb = array();
			if ( $fk && 'videoa' !== $fk && in_array( $fk, fz_floors(), true ) ) {
				$crumb[] = array( fz_floor_url( $fk ), $cat[ $fk ]['label'] );
				$m       = fz_item_maker( $it );
				if ( $m && isset( fz_maker_kinds()[ $fk ] ) ) {
					$crumb[] = array( fz_maker_url( $fk, $m['id'] ), $m['name'] );
				}
			}
			$crumb[] = array( '', $short );
			return array(
				'title' => $short . '|価格の推移・セール情報',
				'desc'  => '「' . $short . '」の' . ( $pr['off'] ? '今のセール価格(' . $pr['off'] . '%OFF)、' : '' ) . '毎朝記録している価格の推移と最安値、セールの終了日、サンプル画像、似た作品をまとめています。',
				'crumb' => $crumb,
			);
		case 'maker':
			$kind = fz_maker_kinds()[ $v['floor'] ]['label'];
			$nm   = $v['data']['name'];
			return array(
				'title' => $nm . '(' . $kind . ')の作品一覧|人気作・新作・セール情報',
				'desc'  => $cat[ $v['floor'] ]['name'] . 'の' . $kind . '「' . $nm . '」の作品を、人気順・新着順で紹介。いまセール中の作品もまとめてチェックできます。',
				'crumb' => array( array( fz_floor_url( $v['floor'] ), $cat[ $v['floor'] ]['label'] ), array( fz_maker_url( $v['floor'] ), $kind . 'から探す' ), array( '', $nm ) ),
			);
		case 'maker-index':
			$kind = fz_maker_kinds()[ $v['floor'] ]['label'];
			return array(
				'title' => $cat[ $v['floor'] ]['name'] . 'の人気' . $kind . '一覧|' . $kind . 'から作品を探す',
				'desc'  => 'いま人気の' . $cat[ $v['floor'] ]['name'] . 'の作品が多い' . $kind . 'の一覧。' . $kind . 'ごとに人気作品・新作・セール中の作品をまとめています。',
				'crumb' => array( array( fz_floor_url( $v['floor'] ), $cat[ $v['floor'] ]['label'] ), array( '', $kind . 'から探す' ) ),
			);
		case 'list':
			$nm = $cat[ $v['floor'] ]['name'];
			$is = 'ranking' === $v['id'];
			return array(
				'title' => $is ? $nm . '人気ランキングTOP100(' . wp_date( 'n月j日' ) . '更新)' : $nm . 'の新作一覧(' . wp_date( 'n月j日' ) . '更新)',
				'desc'  => $is ? 'いま' . $nm . 'で売れている作品TOP100。セール中の作品は割引率もひと目でわかります。毎日自動で更新しています。' : $nm . 'の最近配信された作品をまとめました。毎日自動で更新しています。',
				'crumb' => array( array( fz_floor_url( $v['floor'] ), $cat[ $v['floor'] ]['label'] ), array( '', $is ? '人気ランキング' : '新作' ) ),
			);
	}
	return null;
}

function fz_item_view_html( array $v ) {
	switch ( $v['view'] ) {
		case 'item':
			return fz_item_page_html( $v['id'], $v['data'] );
		case 'maker':
			return fz_maker_page_html( $v['floor'], $v['id'], $v['data'] );
		case 'maker-index':
			return fz_maker_index_html( $v['floor'] );
		case 'list':
			return fz_floor_list_html( $v['floor'], $v['id'] );
	}
	return null;
}

/** サイトマップに載せるURL */
function fz_item_sitemap_urls() {
	$urls = array();
	foreach ( array_keys( fz_maker_kinds() ) as $fk ) {
		if ( ! in_array( $fk, fz_floors(), true ) ) {
			continue;
		}
		$urls[] = fz_floor_list_url( $fk, 'ranking' );
		$urls[] = fz_floor_list_url( $fk, 'new' );
		$urls[] = fz_maker_url( $fk );
		foreach ( fz_makers( $fk ) as $id => $m ) {
			if ( $m['count'] >= 2 ) {
				$urls[] = fz_maker_url( $fk, $id );
			}
		}
	}
	foreach ( array_slice( array_keys( fz_tracked_ids() ), 0, 3000 ) as $cid ) {
		$urls[] = fz_item_url( $cid );
	}
	return $urls;
}

/* ------------------------------------------------------------------
 * 本文
 * ------------------------------------------------------------------ */

/** 価格の推移の小さなグラフ(SVG) */
function fz_price_chart_svg( array $hist ) {
	if ( count( $hist ) < 2 ) {
		return '';
	}
	$w   = 640;
	$h   = 160;
	$pad = 24;
	$ps  = array_map( fn( $r ) => (int) $r['price'], $hist );
	$max = max( max( $ps ), max( array_map( fn( $r ) => (int) $r['list_price'], $hist ) ) );
	$min = min( $ps );
	$rng = max( 1, $max - $min );
	$n   = count( $hist ) - 1;
	$pts = array();
	foreach ( $ps as $i => $p ) {
		$pts[] = round( $pad + ( $w - 2 * $pad ) * $i / $n, 1 ) . ',' . round( $pad + ( $h - 2 * $pad ) * ( $max - $p ) / $rng, 1 );
	}
	$first = wp_date( 'n/j', strtotime( $hist[0]['recorded_on'] ) );
	$last  = wp_date( 'n/j', strtotime( end( $hist )['recorded_on'] ) );
	return '<svg class="fz-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="価格の推移のグラフ">'
		. '<polyline fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" points="' . esc_attr( implode( ' ', $pts ) ) . '"/>'
		. '<text x="' . $pad . '" y="' . ( $h - 4 ) . '" font-size="13" fill="currentColor">' . esc_html( $first ) . '</text>'
		. '<text x="' . ( $w - $pad ) . '" y="' . ( $h - 4 ) . '" font-size="13" text-anchor="end" fill="currentColor">' . esc_html( $last ) . '</text>'
		. '<text x="' . $pad . '" y="16" font-size="13" fill="currentColor">' . esc_html( number_format( $max ) ) . '円</text>'
		. '<text x="' . ( $w - $pad ) . '" y="16" font-size="13" text-anchor="end" fill="currentColor">最安 ' . esc_html( number_format( $min ) ) . '円</text>'
		. '</svg>';
}

function fz_item_page_html( $cid, array $it ) {
	$cat   = fz_floor_catalog();
	$fk    = fz_item_floor_key( $it );
	$url   = $it['affiliateURL'] ?? '';
	$pr    = fz_item_prices( $it );
	$hist  = fz_price_history( $it['content_id'] ?? $cid );
	$img   = $it['imageURL']['large'] ?? ( $it['imageURL']['list'] ?? '' );
	$maker = fz_item_maker( $it );

	$out  = '<article class="fz-profile fz-item-page" data-fz-view="' . esc_attr( $it['content_id'] ?? $cid ) . '">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name fz-item-page-title">' . esc_html( $it['title'] ?? '' ) . '</h1>';
	$out .= '<p class="fz-profile-ruby">' . esc_html( $cat[ $fk ]['name'] ?? 'FANZA' ) . '</p></div></header>';

	$out .= '<div class="fz-item-main">';
	if ( $img ) {
		$out .= '<a class="fz-item-main-img" href="' . esc_url( $url ) . '" ' . fz_link_attrs() . '><img src="' . esc_url( $img ) . '" alt="' . esc_attr( $it['title'] ?? '' ) . '"></a>';
	}

	// 価格
	$low = $hist ? min( array_map( fn( $r ) => (int) $r['price'], $hist ) ) : $pr['price'];
	$low_day = '';
	foreach ( $hist as $r ) {
		if ( (int) $r['price'] === $low ) {
			$low_day = $r['recorded_on'];
		}
	}
	$out .= '<div class="fz-price-box">';
	if ( $pr['price'] ) {
		$out .= '<p class="fz-price-now">' . ( $pr['off'] ? '<span class="fz-off">' . (int) $pr['off'] . '%OFF</span> <del>' . esc_html( number_format( $pr['list'] ) ) . '円</del> ' : '' ) . '<strong>' . esc_html( number_format( $pr['price'] ) ) . '円</strong></p>';
	}
	$end = function_exists( 'fz_pt_campaign_end' ) ? fz_pt_campaign_end( $it ) : null;
	if ( $end && strtotime( $end ) > time() ) {
		$out .= '<p class="fz-price-end">セール終了: ' . esc_html( wp_date( 'n月j日 G:i', strtotime( $end ) ) ) . '(' . esc_html( fz_pt_remaining_label( fz_pt_to_ts( $end ), time() ) ) . ')</p>';
	}
	if ( count( $hist ) >= 2 ) {
		$out .= '<p class="fz-price-low">記録した中での最安値: <b>' . esc_html( number_format( $low ) ) . '円</b>(' . esc_html( wp_date( 'n月j日', strtotime( $low_day ) ) ) . ')' . ( $pr['price'] && $pr['price'] <= $low ? ' <span class="fz-badge fz-badge-drop">いまが最安値</span>' : '' ) . '</p>';
	}
	$out .= '<a class="fz-item-cta fz-item-cta-big" href="' . esc_url( $url ) . '" ' . fz_link_attrs() . ' data-cid="' . esc_attr( $it['content_id'] ?? $cid ) . '">FANZAで詳細を見る<small>PR</small></a>';
	$out .= fz_fav_button_html( $it, fz_item_url( $it['content_id'] ?? $cid ), true );
	$out .= '<p class="fz-note">価格は' . esc_html( $hist ? wp_date( 'n月j日', strtotime( end( $hist )['recorded_on'] ) ) : '' ) . 'の朝に記録したものです。購入前にFANZAの販売ページで最新の価格をご確認ください。</p>';
	$out .= '</div></div>';

	// サンプル動画(FANZA公式のプレイヤー。重いので押したときに読み込む)
	$movie = fz_item_movie_url( $it );
	if ( $movie ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">サンプル動画</h2>'
			. '<div class="fz-movie" data-src="' . esc_url( $movie ) . '">'
			. ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">' : '' )
			. '<button type="button" class="fz-movie-play" aria-label="サンプル動画を再生"><span aria-hidden="true">▶</span>サンプル動画を再生</button></div>'
			. '<p class="fz-note">FANZA公式のサンプル動画です(音声が出ることがあります)。</p></section>';
	}

	// 作品の情報
	$rows = array();
	if ( ! empty( $it['date'] ) ) {
		$rows[] = array( '配信日', esc_html( wp_date( 'Y年n月j日', strtotime( $it['date'] ) ) ) );
	}
	if ( ! empty( $it['volume'] ) ) {
		$mins   = fz_item_minutes( $it );
		$rows[] = $mins ? array( '収録時間', esc_html( $mins . '分' ) ) : array( in_array( $fk, array( 'doujin', 'comic' ), true ) ? 'ページ数など' : '収録時間など', esc_html( $it['volume'] ) );
	}
	$acts = array();
	foreach ( fz_item_actresses( $it ) as $aid => $a ) {
		$acts[] = function_exists( 'fz_actress_link_html' ) ? fz_actress_link_html( $aid, $a['name'] ) : esc_html( $a['name'] );
	}
	if ( $acts ) {
		$rows[] = array( '出演', implode( '・', $acts ) );
	}
	if ( $maker ) {
		$kind   = fz_maker_kinds()[ $fk ]['label'] ?? 'メーカー';
		$rows[] = array( $kind, isset( fz_maker_kinds()[ $fk ] ) && in_array( $fk, fz_floors(), true ) ? '<a href="' . esc_url( fz_maker_url( $fk, $maker['id'] ) ) . '">' . esc_html( $maker['name'] ) . '</a>' : esc_html( $maker['name'] ) );
	}
	foreach ( array( 'author' => '作者', 'series' => 'シリーズ', 'label' => 'レーベル' ) as $k => $label ) {
		$names = array_column( (array) ( $it['iteminfo'][ $k ] ?? array() ), 'name' );
		if ( $names ) {
			$rows[] = array( $label, esc_html( implode( '・', array_slice( $names, 0, 3 ) ) ) );
		}
	}
	$gl  = array();
	$reg = fz_registry()['genre'];
	foreach ( (array) ( $it['iteminfo']['genre'] ?? array() ) as $g ) {
		$gk   = fz_genre_key( $fk, (string) ( $g['id'] ?? '' ) );
		$gl[] = isset( $reg[ $gk ] ) ? '<a href="' . esc_url( fz_genre_url( $gk ) ) . '">' . esc_html( $g['name'] ) . '</a>' : esc_html( $g['name'] ?? '' );
	}
	if ( $gl ) {
		$rows[] = array( 'ジャンル', implode( '・', $gl ) );
	}
	if ( ! empty( $it['review']['count'] ) ) {
		$rows[] = array( 'レビュー', fz_stars_html( $it['review']['average'] ?? 0, $it['review']['count'] ) );
	}
	$rows[] = array( '品番', esc_html( strtoupper( $it['maker_product'] ?? $it['content_id'] ?? $cid ) ) );
	$out   .= '<section class="fz-section"><h2 class="fz-section-title">作品の情報</h2><dl class="fz-info">';
	foreach ( $rows as $r ) {
		$out .= '<div><dt>' . esc_html( $r[0] ) . '</dt><dd>' . $r[1] . '</dd></div>';
	}
	$out .= '</dl></section>';

	// サンプル画像
	$samples = (array) ( $it['sampleImageURL']['sample_s']['image'] ?? array() );
	$large   = (array) ( $it['sampleImageURL']['sample_l']['image'] ?? array() );
	if ( $samples ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">サンプル画像</h2><div class="fz-samples">';
		foreach ( array_slice( $samples, 0, 12 ) as $i => $s ) {
			$out .= '<a href="' . esc_url( $large[ $i ] ?? $s ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $s ) . '" alt="' . esc_attr( wp_trim_words( $it['title'] ?? '', 30, '…' ) . ' サンプル画像' . ( $i + 1 ) ) . '" loading="lazy"></a>';
		}
		$out .= '</div></section>';
	}

	// 価格の推移
	if ( count( $hist ) >= 2 ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">価格の推移</h2>' . fz_price_chart_svg( $hist );
		$out .= '<table class="fz-history"><thead><tr><th>記録日</th><th>価格</th><th>定価</th></tr></thead><tbody>';
		$prev = null;
		$shown = array();
		foreach ( $hist as $r ) {
			if ( null === $prev || (int) $r['price'] !== $prev ) {
				$shown[] = $r;
			}
			$prev = (int) $r['price'];
		}
		foreach ( array_reverse( array_slice( $shown, -12 ) ) as $r ) {
			$out .= '<tr><td>' . esc_html( wp_date( 'n月j日', strtotime( $r['recorded_on'] ) ) ) . '</td><td>' . esc_html( number_format( (int) $r['price'] ) ) . '円</td><td>' . esc_html( number_format( (int) $r['list_price'] ) ) . '円</td></tr>';
		}
		$out .= '</tbody></table><p class="fz-note">価格が変わった日だけを表示しています(最大60日分)。</p></section>';
	}

	// 似ている作品(出演者・メーカー・シリーズ・ジャンルの重なりが大きい順)
	$related = fz_similar_items( $it, 8 );
	$out    .= fz_list_section_html( 'この作品に似ている作品', '出演者・メーカー・シリーズ・ジャンルが近い順', $related );
	if ( count( $related ) < 4 ) {
		$pop = fz_items( array( 'floor_key' => $fk ?: fz_floors()[0], 'sort' => 'rank', 'hits' => 8 ) );
		$out .= fz_list_section_html( ( $cat[ $fk ]['label'] ?? '' ) . 'の人気作品', 'FANZAの売れている順', $pop, 'fz_rank_badge' );
	}
	$out .= fz_browse_html();
	return $out . '</article>';
}

function fz_maker_page_html( $fk, $id, array $m ) {
	$cat     = fz_floor_catalog();
	$kind    = fz_maker_kinds()[ $fk ]['label'];
	$name    = $m['name'];
	$popular = fz_items( array( 'floor_key' => $fk, 'article' => 'maker', 'article_id' => $id, 'sort' => 'rank', 'hits' => 12 ) );
	$newest  = fz_items( array( 'floor_key' => $fk, 'article' => 'maker', 'article_id' => $id, 'sort' => 'date', 'hits' => 8 ) );
	$sale    = array();
	foreach ( fz_pt_discount_ranking( fz_pt_snapshot()['rows'] ) as $r ) {
		$om = fz_item_maker( $r['item'] );
		if ( $om && $om['id'] === $id && fz_item_floor_key( $r['item'] ) === $fk ) {
			$sale[] = $r['item'];
		}
	}

	$out  = '<article class="fz-profile">';
	$out .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( $name ) . 'の作品</h1><p class="fz-profile-ruby">' . esc_html( $cat[ $fk ]['name'] . 'の' . $kind ) . '</p></div></header>';
	$out .= '<p class="fz-profile-lead">' . esc_html( $kind . '「' . $name . '」' ) . 'の作品を、人気順と新着順で紹介します。セール中の作品があれば、いちばん上にまとめています。</p>';
	$out .= fz_list_section_html( 'セール中の作品', '定価から安くなっている作品(割引率の高い順)', array_slice( $sale, 0, 8 ) );
	$out .= fz_list_section_html( '人気の作品', 'FANZAの売れている順', $popular, 'fz_rank_badge' );
	$out .= fz_list_section_html( '新着の作品', '最近配信された順', $newest );

	$others = array();
	foreach ( array_slice( fz_makers( $fk ), 0, 30, true ) as $mid => $x ) {
		if ( (string) $mid !== (string) $id ) {
			$others[] = array( fz_maker_url( $fk, $mid ), $x['name'] );
		}
	}
	if ( $others ) {
		$out .= '<section class="fz-section"><h2 class="fz-section-title">ほかの人気' . esc_html( $kind ) . '</h2>' . fz_chips_html( array_slice( $others, 0, 24 ) )
			. '<p class="fz-more-line"><a href="' . esc_url( fz_maker_url( $fk ) ) . '">' . esc_html( $kind ) . 'の一覧を見る ›</a></p></section>';
	}
	return $out . '</article>';
}

function fz_maker_index_html( $fk ) {
	$cat    = fz_floor_catalog();
	$kind   = fz_maker_kinds()[ $fk ]['label'];
	$makers = fz_makers( $fk );
	$out    = '<article class="fz-profile"><header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( $kind ) . 'から探す</h1><p class="fz-profile-ruby">' . esc_html( $cat[ $fk ]['name'] ) . '</p></div></header>';
	$out   .= '<p class="fz-profile-lead">いま人気の' . esc_html( $cat[ $fk ]['name'] ) . 'の作品が多い' . esc_html( $kind ) . 'の一覧です(人気作品に入っている数の多い順)。名前を押すと、その' . esc_html( $kind ) . 'の人気作品・新作・セール中の作品が見られます。</p>';
	$out   .= fz_floor_nav_html( $fk );
	$links  = array();
	foreach ( array_slice( $makers, 0, 300, true ) as $id => $m ) {
		$links[] = array( fz_maker_url( $fk, $id ), $m['name'], $m['count'] . '作品' );
	}
	$out .= $links ? '<section class="fz-section">' . fz_chips_html( $links ) . '</section>' : '<p class="fz-note">まだ集計中です。毎朝の価格の記録がたまると表示されます。</p>';
	return $out . '</article>';
}

function fz_floor_list_html( $fk, $type ) {
	$cat = fz_floor_catalog();
	$nm  = $cat[ $fk ]['name'];
	$out = '<article class="fz-profile">';
	if ( 'ranking' === $type ) {
		$out  .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( $nm ) . ' 人気ランキングTOP100</h1><p class="fz-profile-ruby">' . esc_html( wp_date( 'n月j日' ) ) . '更新</p></div></header>';
		$out  .= '<p class="fz-profile-lead">いま' . esc_html( $nm ) . 'で売れている作品を、FANZAの人気順に100作品まとめました。毎日自動で更新しています。</p>';
		$out  .= fz_floor_nav_html( $fk );
		$items = fz_items( array( 'floor_key' => $fk, 'sort' => 'rank', 'hits' => 100 ) );
		$out  .= fz_list_section_html( '1位〜100位', 'FANZAの売れている順', $items, 'fz_rank_badge' );
	} else {
		$out  .= '<header class="fz-profile-head"><div><h1 class="fz-profile-name">' . esc_html( $nm ) . 'の新作</h1><p class="fz-profile-ruby">' . esc_html( wp_date( 'n月j日' ) ) . '更新</p></div></header>';
		$out  .= '<p class="fz-profile-lead">' . esc_html( $nm ) . 'で最近配信された作品を、新しい順に60作品まとめました。毎日自動で更新しています。</p>';
		$out  .= fz_floor_nav_html( $fk );
		$items = fz_items( array( 'floor_key' => $fk, 'sort' => 'date', 'hits' => 60 ) );
		$out  .= fz_list_section_html( '新着の作品', '最近配信された順', $items );
	}
	$out .= fz_floor_links_html( $fk );
	return $out . '</article>';
}

/** 同人・ゲームの売り場ページに出す、集客用ページへのリンク */
function fz_floor_links_html( $fk ) {
	if ( ! isset( fz_maker_kinds()[ $fk ] ) ) {
		return '';
	}
	$kind = fz_maker_kinds()[ $fk ]['label'];
	$top  = array();
	foreach ( array_slice( fz_makers( $fk ), 0, 16, true ) as $id => $m ) {
		$top[] = array( fz_maker_url( $fk, $id ), $m['name'] );
	}
	return '<section class="fz-section"><h2 class="fz-section-title">' . esc_html( fz_floor_catalog()[ $fk ]['label'] ) . 'を探す</h2>'
		. fz_chips_html(
			array(
				array( fz_floor_list_url( $fk, 'ranking' ), '人気ランキングTOP100' ),
				array( fz_floor_list_url( $fk, 'new' ), '新作' ),
				array( home_url( '/sale/' . $fk . '/' ), '今日の値下げ・セール' ),
				array( fz_maker_url( $fk ), $kind . 'から探す' ),
			)
		)
		. ( $top ? '<h3 class="fz-sub-title">人気の' . esc_html( $kind ) . '</h3>' . fz_chips_html( $top ) : '' )
		. '</section>';
}
