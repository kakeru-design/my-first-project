<?php
/**
 * プラグインが用意するページ共通のテンプレート(テーマのヘッダー・フッターを使う)
 */
defined( 'ABSPATH' ) || exit;
get_header();
$bh_v    = bh_view();
$bh_meta = bh_view_meta( $bh_v );
?>
<div class="container">
	<nav class="breadcrumb" aria-label="パンくずリスト">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">ホーム</a>
		<?php foreach ( $bh_meta['crumb'] as $bh_c ) : ?>
			&rsaquo; <?php echo $bh_c[0] ? '<a href="' . esc_url( $bh_c[0] ) . '">' . esc_html( $bh_c[1] ) . '</a>' : esc_html( $bh_c[1] ); ?>
		<?php endforeach; ?>
	</nav>
	<div class="bh-main"><?php echo bh_view_html( $bh_v ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</div>
<?php
get_footer();
