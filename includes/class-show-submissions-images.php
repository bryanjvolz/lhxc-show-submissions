<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Show_Submissions_Images {
	public static function directory() {
		return SHOW_SUBMISSIONS_PATH . 'assets/submissions/';
	}

	public static function filenames( $images ) {
		$filenames = json_decode( $images, true );
		return is_array( $filenames ) ? array_values( array_filter( $filenames, 'is_string' ) ) : array();
	}

	public static function upload( $files ) {
		$uploaded = array();
		if ( empty( $files['name'][0] ) ) {
			return $uploaded;
		}
		$directory = self::directory();
		if ( ! wp_mkdir_p( $directory ) ) {
			return new WP_Error( 'upload_directory', 'Could not create the submission image directory.' );
		}
		$mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
		);
		foreach ( $files['name'] as $index => $original_name ) {
			$tmp  = $files['tmp_name'][ $index ];
			$name = sanitize_file_name( $original_name );
			$type = UPLOAD_ERR_OK === $files['error'][ $index ] ? wp_check_filetype_and_ext( $tmp, $name, $mimes ) : array();
			if ( UPLOAD_ERR_OK !== $files['error'][ $index ] || $files['size'][ $index ] > 5 * MB_IN_BYTES || empty( $type['ext'] ) || empty( $type['type'] ) || wp_get_image_mime( $tmp ) !== $type['type'] ) {
				foreach ( $uploaded as $filename ) {
					wp_delete_file( $directory . $filename );
				}
				return new WP_Error( 'invalid_image', 'Images must be valid JPEG or PNG files no larger than 5 MB.' );
			}
			$filename = wp_unique_filename( $directory, wp_generate_uuid4() . '.' . $type['ext'] );
			if ( ! move_uploaded_file( $tmp, $directory . $filename ) ) {
				foreach ( $uploaded as $uploaded_filename ) {
					wp_delete_file( $directory . $uploaded_filename );
				}
				return new WP_Error( 'upload_failed', 'Could not save an uploaded image.' );
			}
			$uploaded[] = $filename;
		}
		return $uploaded;
	}

	public static function add_to_library( $filename ) {
		$filename = sanitize_file_name( $filename );
		$path     = self::directory() . $filename;
		if ( ! is_file( $path ) ) {
			return new WP_Error( 'missing_image', 'Submission image not found.' );
		}
		$hash = md5_file( $path );
		if ( false === $hash ) {
			return new WP_Error( 'image_read_failed', 'Could not read the submission image.' );
		}
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'meta_key'       => '_file_hash',
				'meta_value'     => $hash,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$temp = wp_tempnam( $filename );
		if ( ! $temp ) {
			return new WP_Error( 'temp_failed', 'Could not create a temporary image file.' );
		}
		if ( ! copy( $path, $temp ) ) {
			wp_delete_file( $temp );
			return new WP_Error( 'copy_failed', 'Could not copy the submission image.' );
		}
		$attachment_id = media_handle_sideload(
			array(
				'name'     => $filename,
				'tmp_name' => $temp,
				'error'    => 0,
				'size'     => filesize( $temp ),
			),
			0
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $temp );
			return $attachment_id;
		}
		update_post_meta( $attachment_id, '_file_hash', $hash );
		return $attachment_id;
	}
}
