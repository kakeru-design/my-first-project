<?php
/**
 * プラグインが用意するページ(WordPressの固定ページは作らない)
 *   /souba/                    相場一覧(全モデル・値上がり/値下がり)
 *   /souba/{ブランド}/          ブランド別の相場一覧
 *   /souba/{ブランド}/{モデル}/  モデルの相場グラフ・状態別の相場・今の出品
 *
 * 記録が7日分たまるまでは、モデルのページを検索エンジンに登録しない(noindex)。
 */

defined( 'ABSPATH' ) || exit;

const BS_REWRITE_VERSION = '1';
const BS_INDEX_MIN_DAYS  = 7;

add_action(
	'init',
	function () {
		add_rewrite_rule( '^souba/?$', 'index.php?bs_view=index', 'top' );
		add_rewrite_rule( '^souba/([a-z0-9-]+)/?$', 'index.php?bs_view=brand&bs_brand=$matches[1]', 'top' );
		add_rewrite_rule( '^souba/([a-z0-9-]+)/([a-z0-9-]+)/?$', 'index.php?bs_view=model&bs_brand=$matches[1]&bs_model=$matches[2]', 'top' );
		if ( get_option( 'bs_rewrite_version' ) !== BS_REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'bs_rewrite_version', BS_REWRITE_VERSION );
		}
	}
);

add_filter( 'query_vars', fn( $vars ) => array_merge( $vars, array( 'bs_view', 'bs_brand', 'bs_model' ) ) );

/**
 * 表示中のページ。対象外なら null、表示できなければ array('view' => '404')
 */
function bs_view() {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$view  = (string) get_query_var( 'bs_view' );
	$brand = (string) get_query_var( 'bs_brand' );
	if ( '' === $view ) {
		return $cache = null;
	}
	if ( 'index' === $view ) {
		return $cache = array( 'view' => 'index', 'indexed' => true );
	}
	$b = bs_brands()[ $brand ] ?? null;
	if ( ! $b ) {
		return $cache = array( 'view' => '404' );
	}
	if ( 'brand' === $view ) {
		$sum     = bs_summary();
		$indexed = false;
		foreach ( array_keys( $b['models'] ) as $ms ) {
			$indexed = $indexed || ( $sum[ $brand . '/' . $ms ]['days'] ?? 0 ) >= BS_INDEX_MIN_DAYS;
		}
		return $cache = array( 'view' => 'brand', 'brand' => $brand, 'indexed' => $indexed );
	}
	$m = bs_model( $brand . '/' . (string) get_query_var( 'bs_model' ) );
	if ( ! $m ) {
		return $cache = array( 'view' => '404' );
	}
	return $cache = array( 'view' => 'model', 'model' => $m, 'indexed' => count( bs_history( $m['key'] ) ) >= BS_INDEX_MIN_DAYS );
}

function bs_view_ok() {
	$v = bs_view();
	return $v && '404' !== $v['view'];
}

function bs_view_url( array $v ) {
	switch ( $v['view'] ) {
		case 'model':
			return bs_model_url( $v['model'] );
		case 'brand':
			return bs_brand_url( $v['brand'] );
		default:
			return home_url( '/souba/' );
	}
}

add_action(
	'template_redirect',
	function () {
		$v = bs_view();
		if ( $v && '404' === $v['view'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
		}
	},
	5
);

add_filter( 'redirect_canonical', fn( $url ) => bs_view_ok() ? false : $url );

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! bs_view_ok() ) {
			return $template;
		}
		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_home = false;
		status_header( 200 );
		return dirname( __DIR__ ) . '/templates/view.php';
	}
);

add_filter(
	'body_class',
	function ( $classes ) {
		if ( bs_view_ok() ) {
			$classes[] = 'bs-page';
			$classes[] = 'bs-page-' . bs_view()['view'];
		}
		return $classes;
	}
);

/** タイトル・説明文・パンくず */
function bs_view_meta( array $v ) {
	$top = array( home_url( '/souba/' ), '相場一覧' );
	switch ( $v['view'] ) {
		case 'model':
			$m    = $v['model'];
			$h    = bs_history( $m['key'] );
			$last = $h ? end( $h ) : null;
			$lab  = bs_model_label( $m );
			return array(
				'title' => $lab . 'の中古相場・価格推移' . ( $last ? '(' . wp_date( 'n月j日', strtotime( $last['d'] ) ) . '更新)' : '' ),
				'desc'  => $last
					? wp_date( 'n月j日', strtotime( $last['d'] ) ) . '時点の' . $lab . 'の中古相場は' . bs_man( $last['med'] ) . '(出品' . $last['n'] . '件の中央値)。楽天市場の出品価格を毎日記録して、価格の推移をグラフにしています。状態(新品・美品・使用感あり)ごとの相場と、売るときの目安もまとめました。'
					: $lab . 'の中古相場を、楽天市場の出品価格から毎日記録しています。',
				'crumb' => array( $top, array( bs_brand_url( $m['brand'] ), $m['brand_name'] ), array( '', $m['name'] ) ),
			);
		case 'brand':
			$b = bs_brands()[ $v['brand'] ];
			return array(
				'title' => $b['name'] . '(' . $b['en'] . ')のバッグの中古相場一覧|人気モデルの価格推移',
				'desc'  => $b['name'] . 'の人気バッグ' . count( $b['models'] ) . 'モデルの中古相場を、楽天市場の出品価格から毎日記録しています。モデルごとの価格の推移と、30日間の値上がり・値下がりがわかります。',
				'crumb' => array( $top, array( '', $b['name'] ) ),
			);
		default:
			return array(
				'title' => 'ブランドバッグの中古相場一覧|人気' . count( bs_models() ) . 'モデルの価格推移を毎日記録',
				'desc'  => 'エルメス・シャネル・ルイ・ヴィトンなど人気ブランドバッグ' . count( bs_models() ) . 'モデルの中古相場を、楽天市場の出品価格から毎日記録しています。値上がり・値下がりしているモデルもわかります。',
				'crumb' => array( array( '', '相場一覧' ) ),
			);
	}
}

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( bs_view_ok() ) {
			$parts['title'] = bs_view_meta( bs_view() )['title'];
		}
		return $parts;
	}
);

add_filter( 'affiliate_base_meta_description', fn( $desc ) => bs_view_ok() ? bs_view_meta( bs_view() )['desc'] : $desc );

add_action(
	'wp_head',
	function () {
		if ( ! bs_view_ok() ) {
			return;
		}
		$v = bs_view();
		if ( empty( $v['indexed'] ) ) {
			echo '<meta name="robots" content="noindex,follow">' . "\n";
		}
		echo '<link rel="canonical" href="' . esc_url( bs_view_url( $v ) ) . '">' . "\n";
	}
);

/* ==================================================================
 * 本文
 * ================================================================== */

function bs_view_html( array $v ) {
	switch ( $v['view'] ) {
		case 'model':
			return bs_model_html( $v['model'] );
		case 'brand':
			return bs_brand_html( $v['brand'] );
		default:
			return bs_index_html();
	}
}

/** 変化率の表示(+3.2% / −1.5% / ー) */
function bs_chg_html( $chg ) {
	if ( null === $chg ) {
		return '<span class="bs-chg">ー</span>';
	}
	$cls = $chg > 0 ? 'is-up' : ( $chg < 0 ? 'is-down' : '' );
	return '<span class="bs-chg ' . $cls . '">' . ( $chg > 0 ? '+' : ( $chg < 0 ? '−' : '±' ) ) . esc_html( number_format( abs( $chg ), 1 ) ) . '%</span>';
}

/** モデルの表(相場一覧・ブランド別) */
function bs_table_html( array $keys ) {
	$sum = bs_summary();
	$o   = '<div class="bs-table-wrap"><table class="bs-table"><thead><tr><th>モデル</th><th>相場(中央値)</th><th>30日の変化</th><th>出品数</th></tr></thead><tbody>';
	foreach ( $keys as $key ) {
		$m    = bs_model( $key );
		$s    = $sum[ $key ] ?? array();
		$last = $s['last'] ?? null;
		$o   .= '<tr><th scope="row"><a href="' . esc_url( bs_model_url( $m ) ) . '">' . esc_html( $m['name'] ) . '</a></th>';
		$o   .= '<td>' . ( $last ? esc_html( bs_man( $last['med'] ) ) : '記録中' ) . '</td>';
		$o   .= '<td>' . bs_chg_html( $s['chg30'] ?? null ) . '</td>';
		$o   .= '<td>' . ( $last ? (int) $last['n'] . '件' : 'ー' ) . '</td></tr>';
	}
	return $o . '</tbody></table></div>';
}

/** 30日で値上がり・値下がりが大きいモデル */
function bs_movers_html( $limit = 5 ) {
	$rows = array();
	foreach ( bs_summary() as $key => $s ) {
		if ( null !== $s['chg30'] ) {
			$rows[ $key ] = $s['chg30'];
		}
	}
	if ( count( $rows ) < 4 ) {
		return '';
	}
	$up   = array_filter( $rows, fn( $c ) => $c > 0 );
	$down = array_filter( $rows, fn( $c ) => $c < 0 );
	arsort( $up );
	asort( $down );
	$list = function ( $arr ) use ( $limit ) {
		if ( ! $arr ) {
			return '<p class="bs-muted">該当するモデルはありません。</p>';
		}
		$o = '<ol class="bs-movers">';
		foreach ( array_slice( $arr, 0, $limit, true ) as $key => $c ) {
			$m  = bs_model( $key );
			$o .= '<li><a href="' . esc_url( bs_model_url( $m ) ) . '">' . esc_html( bs_model_label( $m ) ) . '</a> ' . bs_chg_html( $c ) . '</li>';
		}
		return $o . '</ol>';
	};
	return '<section class="bs-section"><h2>この30日で値上がり・値下がりしたモデル</h2><div class="bs-cols"><div><h3>値上がり</h3>' . $list( $up ) . '</div><div><h3>値下がり</h3>' . $list( $down ) . '</div></div><p class="bs-note">出品価格の中央値の変化です。出品の入れ替わりでも動くので、目安としてご覧ください。</p></section>';
}

function bs_index_html() {
	$o  = '<h1 class="bs-h1">ブランドバッグの中古相場一覧</h1>';
	$o .= '<p class="bs-lead">人気ブランドバッグ' . count( bs_models() ) . 'モデルについて、楽天市場に出品されている中古・未使用品の価格を毎日記録しています。モデル名を選ぶと、価格の推移のグラフと状態ごとの相場が見られます。</p>';
	$o .= bs_movers_html();
	foreach ( bs_brands() as $bslug => $b ) {
		$keys = array_map( fn( $ms ) => $bslug . '/' . $ms, array_keys( $b['models'] ) );
		$o   .= '<section class="bs-section"><h2><a href="' . esc_url( bs_brand_url( $bslug ) ) . '">' . esc_html( $b['name'] ) . '</a> <span class="bs-en">' . esc_html( $b['en'] ) . '</span></h2>' . bs_table_html( $keys ) . '</section>';
	}
	return $o . bs_method_html();
}

function bs_brand_html( $bslug ) {
	$b    = bs_brands()[ $bslug ];
	$keys = array_map( fn( $ms ) => $bslug . '/' . $ms, array_keys( $b['models'] ) );
	$o    = '<h1 class="bs-h1">' . esc_html( $b['name'] ) . 'のバッグの中古相場</h1>';
	$o   .= '<p class="bs-lead">' . esc_html( $b['name'] . '(' . $b['en'] . ')' ) . 'の人気バッグ' . count( $keys ) . 'モデルの中古相場です。楽天市場の出品価格を毎日記録しています。</p>';
	$o   .= bs_table_html( $keys );
	$o   .= '<p class="bs-more"><a href="' . esc_url( home_url( '/souba/' ) ) . '">ほかのブランドの相場を見る</a></p>';
	return $o . bs_method_html();
}

function bs_model_html( array $m ) {
	$lab  = bs_model_label( $m );
	$h    = bs_history( $m['key'] );
	$last = $h ? end( $h ) : null;
	$o    = '<h1 class="bs-h1">' . esc_html( $lab ) . 'の中古相場・価格推移</h1>';
	if ( ! $last ) {
		$o .= '<p class="bs-lead">' . esc_html( $lab ) . 'の相場は、記録を始めたばかりです。毎朝、楽天市場の出品価格を取得して、このページに価格の推移を載せていきます。</p>';
		return $o . bs_sell_html( $m ) . bs_method_html();
	}
	$date = wp_date( 'Y年n月j日', strtotime( $last['d'] ) );
	$o   .= '<p class="bs-lead">' . esc_html( $date ) . '時点で楽天市場に出品されている' . esc_html( $lab ) . '(' . (int) $last['n'] . '件)の価格の中央値は<strong>' . esc_html( bs_yen( $last['med'] ) ) . '</strong>です。</p>';

	$o .= '<dl class="bs-stats">';
	$o .= '<div><dt>相場(中央値)</dt><dd>' . esc_html( bs_man( $last['med'] ) ) . '</dd></div>';
	$o .= '<div><dt>中心の価格帯</dt><dd>' . esc_html( bs_man( $last['p25'] ) . '〜' . bs_man( $last['p75'] ) ) . '</dd></div>';
	$o .= '<div><dt>最安の出品</dt><dd>' . esc_html( bs_man( $last['lo'] ) ) . '</dd></div>';
	$o .= '<div><dt>30日前と比べて</dt><dd>' . bs_chg_html( bs_change( $h, 30 ) ) . '</dd></div>';
	$o .= '</dl>';

	if ( count( $h ) >= 2 ) {
		$o .= '<section class="bs-section"><h2>' . esc_html( $m['name'] ) . 'の価格の推移</h2>' . bs_chart_svg( $h, $lab ) . bs_monthly_html( $h ) . '</section>';
	} else {
		$o .= '<p class="bs-note">価格の推移のグラフは、記録が2日分以上たまると表示されます。</p>';
	}

	if ( $last['ranks'] ) {
		$o .= '<section class="bs-section"><h2>状態ごとの相場</h2><div class="bs-table-wrap"><table class="bs-table"><thead><tr><th>状態</th><th>相場(中央値)</th><th>出品数</th></tr></thead><tbody>';
		foreach ( bs_rank_labels() as $rk => $rl ) {
			if ( isset( $last['ranks'][ $rk ] ) ) {
				$o .= '<tr><th scope="row">' . esc_html( $rl ) . '</th><td>' . esc_html( bs_man( $last['ranks'][ $rk ]['med'] ) ) . '</td><td>' . (int) $last['ranks'][ $rk ]['n'] . '件</td></tr>';
			}
		}
		$o .= '</tbody></table></div><p class="bs-note">状態は、商品名にあるお店の表記(「Aランク」「未使用」など)から分けています。表記のない出品は含めていません。</p></section>';
	}

	$o .= bs_listings_html( $m );
	$o .= bs_sell_html( $m );
	$o .= bs_related_html( $m );
	return $o . bs_method_html();
}

/** 月ごとの中央値(記録した日の中央値の中央値) */
function bs_monthly_html( array $h ) {
	$by = array();
	foreach ( $h as $r ) {
		$by[ substr( $r['d'], 0, 7 ) ][] = $r['med'];
	}
	if ( count( $by ) < 2 ) {
		return '';
	}
	$by = array_slice( array_reverse( $by, true ), 0, 12, true );
	$o  = '<div class="bs-table-wrap"><table class="bs-table bs-monthly"><thead><tr><th>月</th><th>相場(中央値)</th><th>記録日数</th></tr></thead><tbody>';
	foreach ( $by as $ym => $v ) {
		sort( $v );
		$o .= '<tr><th scope="row">' . esc_html( wp_date( 'Y年n月', strtotime( $ym . '-01' ) ) ) . '</th><td>' . esc_html( bs_man( $v[ intdiv( count( $v ), 2 ) ] ) ) . '</td><td>' . count( $v ) . '日</td></tr>';
	}
	return $o . '</tbody></table></div>';
}

/** 今の出品(安い順) */
function bs_listings_html( array $m ) {
	$l = bs_listings( $m['key'] );
	if ( empty( $l['items'] ) ) {
		return '';
	}
	$o = '<section class="bs-section"><h2>いま出品されている' . esc_html( $m['name'] ) . '(安い順)</h2><p class="bs-pr">PR 楽天市場の出品です(' . esc_html( wp_date( 'n月j日', strtotime( $l['date'] ) ) ) . '時点。売り切れや価格の変更があります)</p><ul class="bs-items">';
	foreach ( array_slice( $l['items'], 0, 8 ) as $it ) {
		$rank = bs_rank_labels()[ $it['rank'] ?? '' ] ?? '';
		$o   .= '<li class="bs-item"><a href="' . esc_url( $it['url'] ) . '" target="_blank" rel="sponsored nofollow noopener">';
		$o   .= $it['img'] ? '<img src="' . esc_url( $it['img'] ) . '" alt="" width="150" height="150" loading="lazy" decoding="async">' : '';
		$o   .= '<span class="bs-item-name">' . esc_html( wp_html_excerpt( $it['name'], 60, '…' ) ) . '</span>';
		$o   .= '<span class="bs-item-price">' . esc_html( bs_yen( $it['price'] ) ) . '</span>';
		$o   .= '<span class="bs-item-meta">' . esc_html( trim( $rank . ' ' . $it['shop'] ) ) . '</span></a></li>';
	}
	return $o . '</ul></section>';
}

/** 売るときの案内(買取店の比較は子テーマのフィルタで差し込む) */
function bs_sell_html( array $m ) {
	$o  = '<section class="bs-section bs-sell"><h2>' . esc_html( $m['name'] ) . 'を売るときの目安</h2>';
	$o .= '<p>このページの相場は「お店の販売価格」です。買取価格は、お店の利益や手数料、メンテナンスの費用のぶん、販売価格より低くなるのが一般的です。買取店によって査定額は変わるので、売るときは複数の店で査定を受けて比べるのがおすすめです。</p>';
	$extra = (string) apply_filters( 'bs_sell_html', '', $m );
	return $o . $extra . '</section>';
}

function bs_related_html( array $m ) {
	$b = bs_brands()[ $m['brand'] ];
	$o = '';
	foreach ( $b['models'] as $ms => $mm ) {
		if ( $ms !== $m['slug'] ) {
			$o .= '<li><a href="' . esc_url( home_url( '/souba/' . $m['brand'] . '/' . $ms . '/' ) ) . '">' . esc_html( $mm['name'] ) . '</a></li>';
		}
	}
	return $o ? '<section class="bs-section"><h2>' . esc_html( $m['brand_name'] ) . 'のほかのモデルの相場</h2><ul class="bs-links">' . $o . '</ul></section>' : '';
}

function bs_method_html() {
	return '<aside class="bs-method"><h2>相場の出し方</h2><ul>'
		. '<li>毎朝、楽天市場の商品検索APIでモデル名を検索し、販売中の商品の価格を取得しています。</li>'
		. '<li>商品名と価格の範囲で、別のモデルや付属品だけの出品を除いています。極端に高い・安い出品も除いてから、中央値(真ん中の価格)を出しています。</li>'
		. '<li>出品価格(お店の売値)の記録で、実際に売れた価格や買取価格ではありません。将来の値上がりを約束するものでもありません。</li>'
		. '<li>当サイトは各ブランドとは関係のない、個人が運営する相場の記録サイトです。</li>'
		. '</ul></aside>';
}

/* ==================================================================
 * トップページ用のショートコード
 * ================================================================== */
add_shortcode(
	'brand_souba_top',
	function () {
		$o  = bs_movers_html();
		$o .= '<section class="bs-section"><h2>ブランドから探す</h2><ul class="bs-brands">';
		foreach ( bs_brands() as $bslug => $b ) {
			$o .= '<li><a href="' . esc_url( bs_brand_url( $bslug ) ) . '"><span class="bs-brand-name">' . esc_html( $b['name'] ) . '</span><span class="bs-en">' . esc_html( $b['en'] ) . '</span><span class="bs-brand-n">' . count( $b['models'] ) . 'モデル</span></a></li>';
		}
		$o .= '</ul><p class="bs-more"><a href="' . esc_url( home_url( '/souba/' ) ) . '">全モデルの相場一覧を見る</a></p></section>';
		return $o;
	}
);

/* ==================================================================
 * サイトマップ(WordPress標準の wp-sitemap.xml に追加)
 * ================================================================== */
add_action(
	'init',
	function () {
		if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		wp_register_sitemap_provider(
			'souba',
			new class() extends WP_Sitemaps_Provider {
				public function __construct() {
					$this->name        = 'souba';
					$this->object_type = 'souba';
				}
				public function get_url_list( $page_num, $object_subtype = '' ) {
					$urls = array( array( 'loc' => home_url( '/souba/' ) ) );
					$sum  = bs_summary();
					foreach ( bs_brands() as $bslug => $b ) {
						$any = false;
						foreach ( array_keys( $b['models'] ) as $ms ) {
							$s = $sum[ $bslug . '/' . $ms ] ?? null;
							if ( $s && $s['days'] >= BS_INDEX_MIN_DAYS ) {
								$any    = true;
								$urls[] = array( 'loc' => home_url( '/souba/' . $bslug . '/' . $ms . '/' ), 'lastmod' => $s['last']['d'] );
							}
						}
						if ( $any ) {
							$urls[] = array( 'loc' => bs_brand_url( $bslug ) );
						}
					}
					return $urls;
				}
				public function get_max_num_pages( $object_subtype = '' ) {
					return 1;
				}
			}
		);
	}
);
