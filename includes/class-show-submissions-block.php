<?php
// Load stubs for non-WP tooling if core hooks are unavailable
if ( ! function_exists( 'add_action' ) ) {
	require_once __DIR__ . '/wp-stubs.php';
}
class Show_Submissions_Block {
	public function __construct() {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_ajax_submit_show', array( $this, 'handle_submission' ) );
		add_action( 'wp_ajax_nopriv_submit_show', array( $this, 'handle_submission' ) );
		add_action( 'wp_ajax_add_to_media_library', array( $this, 'add_to_media_library' ) );
		add_shortcode( 'show_submission_form', array( $this, 'render_form' ) ); // Add this line
	}

	public function register_block() {
		register_block_type(
			'show-submissions/submission-form',
			array(
				'editor_script'   => 'show-submissions-block',
				'render_callback' => array( $this, 'render_form' ),
			)
		);

		wp_register_script(
			'show-submissions-block',
			SHOW_SUBMISSIONS_URL . 'js/block.js',  // Note: not using Vite for this file
			array( 'wp-blocks', 'wp-element' ),
			'1.0.1',
			true
		);
	}

	public function render_form() {
		$api_key = get_option( 'show_submissions_google_api_key' );

		if ( $api_key ) {
            // Enqueue the Google Maps script without a callback
            wp_enqueue_script(
                'google-places',
                'https://maps.googleapis.com/maps/api/js?key=' . esc_attr( $api_key ) . '&libraries=places&v=weekly',
                array(),
                '1.0.0',
                true
            );
        }

		wp_enqueue_script(
			'show-submissions-form',
			show_submissions_get_asset_url( 'js/form.min.js' ),
			$api_key ? array( 'jquery', 'google-places' ) : array( 'jquery' ),
			SHOW_SUBMISSIONS_DEV_MODE ? null : md5_file( SHOW_SUBMISSIONS_PATH . 'dist/js/form.min.js' ),
			true
		);
		wp_enqueue_style(
			'show-submissions-style',
			show_submissions_get_asset_url( 'css/style.min.css' ),
			array(),
			SHOW_SUBMISSIONS_DEV_MODE ? null : md5_file( SHOW_SUBMISSIONS_PATH . 'dist/css/style.min.css' )
		);

		// Add this code to localize the script
		wp_localize_script(
			'show-submissions-form',
			'showSubmissions',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'submit_show_nonce' ),
			)
		);

		ob_start();
		include SHOW_SUBMISSIONS_PATH . 'templates/form.php';
		return ob_get_clean();
	}

	public function handle_submission() {
		// Check nonce
		if ( ! check_ajax_referer( 'submit_show_nonce', '_ajax_nonce', false ) ) {
			wp_send_json_error( 'Invalid nonce' );
			return;
		}

		$post = wp_unslash( $_POST );
		$booking_name = sanitize_text_field( ! empty( $post['new_organizer_name'] ) ? $post['new_organizer_name'] : ( $post['booking_name'] ?? '' ) );
		$venue_name = sanitize_text_field( ! empty( $post['new_venue_name'] ) ? $post['new_venue_name'] : ( $post['venue_name'] ?? '' ) );
		$date = sanitize_text_field( $post['show_date'] ?? '' );
		$time = sanitize_text_field( $post['door_time'] ?? '' );
		$timezone = sanitize_text_field( $post['time_zone'] ?? '' );
		$valid_date = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$zones = array_column( Show_Submissions_Constants::get_time_zones(), 'zone' );
		if ( ! $booking_name || 'new' === $booking_name || ! $venue_name || 'new' === $venue_name || ! $valid_date || $valid_date->format( 'Y-m-d' ) !== $date || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) || ! in_array( $timezone, $zones, true ) || empty( $post['performers'] ) || ! isset( $post['ticket_price'] ) || ! is_numeric( $post['ticket_price'] ) || (float) $post['ticket_price'] < 0 ) {
			wp_send_json_error( 'Please complete all required fields with valid values.' );
		}

		// Collect form data
		$submission_data = array(
			'submitter_name'   => sanitize_text_field( $post['submitter_name'] ?? '' ),
			'submitter_email'  => sanitize_email( $post['submitter_email'] ?? '' ),
			'booking_name'     => $booking_name,
			'booking_email'    => sanitize_email( $post['booking_email'] ?? '' ),
			'venue_name'       => $venue_name,
			'venue_address'    => sanitize_textarea_field( $post['venue_address'] ?? '' ),
			'show_date'        => $date,
			'door_time'        => $time,
			'time_zone'        => $timezone,
			'music_start_time' => sanitize_text_field( $post['music_start_time'] ?? $time ),
			'performers'       => sanitize_textarea_field( $post['performers'] ),
			'door_price'       => floatval( $post['door_price'] ?? 0 ),
			'ticket_price'     => floatval( $post['ticket_price'] ),
			'show_link'        => esc_url_raw( $post['show_link'] ?? '' ),
			'ticket_link'      => esc_url_raw( $post['ticket_link'] ?? '' ),
		);

		// Handle venue address components
		if ( isset( $post['venue_street'] ) ) {
			$venue_components = array(
				'street' => sanitize_text_field( $post['venue_street'] ?? '' ),
				'city'   => sanitize_text_field( $post['venue_city'] ?? '' ),
				'state'  => sanitize_text_field( $post['venue_state'] ?? '' ),
				'zip'    => sanitize_text_field( $post['venue_zip'] ?? '' ),
			);

			// Create full address if individual components are provided
			if ( ! empty( array_filter( $venue_components ) ) ) {
				$submission_data['venue_address'] = implode( ', ', array_filter( $venue_components ) );
			}
		}

		// Handle file uploads
		$uploaded_files = ! empty( $_FILES['images'] ) ? Show_Submissions_Images::upload( $_FILES['images'] ) : array();
		if ( is_wp_error( $uploaded_files ) ) {
			wp_send_json_error( $uploaded_files->get_error_message() );
		}

		// Add images to submission data
		$submission_data['images'] = wp_json_encode( $uploaded_files );
		// Set initial status
		$submission_data['status'] = 'New';

		// Store in database
		global $wpdb;
		$table_name = $wpdb->prefix . 'lhxc_show_submissions';

		$result = $wpdb->insert( $table_name, $submission_data );

		if ( false === $result ) {
			foreach ( $uploaded_files as $filename ) {
				wp_delete_file( Show_Submissions_Images::directory() . $filename );
			}
			wp_send_json_error( 'Failed to save submission' );
			return;
		}

		$submission_id = $wpdb->insert_id;

		$notification_settings = get_option( 'show_submissions_new_event_notification' );

		if ( $notification_settings && $notification_settings['enabled'] ) {
			$to  = $notification_settings['to'];
			$cc  = isset( $notification_settings['cc'] ) ? $notification_settings['cc'] : '';
			$bcc = isset( $notification_settings['bcc'] ) ? $notification_settings['bcc'] : '';

			$subject = 'New Show Submission Received';
			$body    = '<p>A new show has been submitted.</p>';
			$body   .= '<ul>';
			foreach ( $submission_data as $key => $value ) {
				$body .= '<li><strong>' . esc_html( ucwords( str_replace( '_', ' ', $key ) ) ) . ':</strong> ' . esc_html( $value ) . '</li>';
			}
			$body .= '</ul>';

			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			if ( ! empty( $cc ) ) {
				$headers[] = 'Cc: ' . $cc;
			}
			if ( ! empty( $bcc ) ) {
				$headers[] = 'Bcc: ' . $bcc;
			}

			wp_mail( $to, $subject, $body, $headers );
		}

		wp_send_json_success(
			array(
				'message'       => 'Show submission received successfully!',
				'submission_id' => $submission_id,
			)
		);
	}

	public function add_to_media_library() {
		check_ajax_referer( 'show_submissions_admin', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( 'Permission denied' );
		}

		$filename      = sanitize_file_name( wp_unslash( $_POST['filename'] ?? '' ) );
		$submission_id = absint( $_POST['submission_id'] ?? 0 );
		global $wpdb;
		$table_name = $wpdb->prefix . 'lhxc_show_submissions';
		$images = $wpdb->get_var( $wpdb->prepare( 'SELECT images FROM %i WHERE id = %d', $table_name, $submission_id ) );
		if ( null === $images || ! in_array( $filename, Show_Submissions_Images::filenames( $images ), true ) ) {
			wp_send_json_error( 'Image does not belong to this submission.' );
		}
		$attachment_id = Show_Submissions_Images::add_to_library( $filename );
		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error( $attachment_id->get_error_message() );
		}
		wp_send_json_success(
			array(
				'attachment_id' => $attachment_id,
				'message'       => 'Image added to Media Library',
			)
		);
		die();
	}
}
