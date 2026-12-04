<?php
/**
 * プラグインが用意するページ共通のテンプレート(テーマのヘッダー・フッターを使う)
 */
defined( 'ABSPATH' ) || exit;
get_header();
$kt_v    = kt_view();
$kt_meta = kt_view_meta( $kt_v );
?>
<div class="container">
	<nav class="breadcrumb" aria-label="パンくずリスト">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">ホーム</a>
		<?php foreach ( $kt_meta['crumb'] as $kt_c ) : ?>
			&rsaquo; <?php echo $kt_c[0] ? '<a href="' . esc_url( $kt_c[0] ) . '">' . esc_html( $kt_c[1] ) . '</a>' : esc_html( $kt_c[1] ); ?>
		<?php endforeach; ?>
	</nav>
	<?php echo kt_view_html( $kt_v ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</div>
<?php
get_footer();
