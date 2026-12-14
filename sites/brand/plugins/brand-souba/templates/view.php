<?php
/**
 * プラグインが用意するページ共通のテンプレート(テーマのヘッダー・フッターを使う)
 */
defined( 'ABSPATH' ) || exit;
get_header();
$bs_v    = bs_view();
$bs_meta = bs_view_meta( $bs_v );
?>
<div class="container">
	<nav class="breadcrumb" aria-label="パンくずリスト">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">ホーム</a>
		<?php foreach ( $bs_meta['crumb'] as $bs_c ) : ?>
			&rsaquo; <?php echo $bs_c[0] ? '<a href="' . esc_url( $bs_c[0] ) . '">' . esc_html( $bs_c[1] ) . '</a>' : esc_html( $bs_c[1] ); ?>
		<?php endforeach; ?>
	</nav>
	<div class="bs-main"><?php echo bs_view_html( $bs_v ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</div>
<?php
get_footer();
