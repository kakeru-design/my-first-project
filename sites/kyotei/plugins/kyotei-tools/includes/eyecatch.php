<?php
/**
 * 記事のアイキャッチ画像を自動で設定する
 * eyecatch/{記事のスラッグ}.jpg を同梱しておくと、そのスラッグの記事が公開されていて
 * アイキャッチが未設定のとき、管理画面を開いたタイミングでメディアに登録して設定する。
 * (すでにアイキャッチがある記事は変更しない)
 * 設定し終えたスラッグは kt_eyecatch_done に覚えておき、まだのものだけを毎回確かめる
 * (以前は10分に1回だけ確かめていたため、プラグインの入れ替え直後や記事の取り込み直後に反映されなかった)。
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_init',
	function () {
		if ( ! current_user_can( 'upload_files' ) || wp_doing_ajax() ) {
			return;
		}
		kt_eyecatch_apply();
	}
);

/** @return int 設定した記事の数 */
function kt_eyecatch_apply() {
	$files = glob( dirname( __DIR__ ) . '/eyecatch/*.jpg' ) ?: array();
	$seen  = (array) get_option( 'kt_eyecatch_done', array() );
	$done  = 0;
	foreach ( $files as $file ) {
		$slug = basename( $file, '.jpg' );
		if ( isset( $seen[ $slug ] ) ) {
			continue;
		}
		$post = get_page_by_path( $slug, OBJECT, 'post' );
		if ( ! $post ) {
			continue; // まだ記事がない(取り込んだあとに設定する)
		}
		if ( has_post_thumbnail( $post ) ) {
			$seen[ $slug ] = 1;
			update_option( 'kt_eyecatch_done', $seen, false );
			continue;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( $slug . '.jpg' );
		if ( ! $tmp || ! copy( $file, $tmp ) ) {
			continue;
		}
		$id = media_handle_sideload( array( 'name' => $slug . '.jpg', 'tmp_name' => $tmp ), $post->ID, get_the_title( $post ) );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			continue;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', get_the_title( $post ) );
		set_post_thumbnail( $post, $id );
		$seen[ $slug ] = 1;
		update_option( 'kt_eyecatch_done', $seen, false );
		++$done;
	}
	return $done;
}
