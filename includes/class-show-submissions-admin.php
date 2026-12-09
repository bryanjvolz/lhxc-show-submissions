<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Show_Submissions_Admin {
	private $details_hook;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_menu', array( $this, 'decorate_menu_with_new_count' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_update_submission_approval', array( $this, 'update_submission_approval' ) );
		add_action( 'wp_ajax_delete_submission', array( $this, 'delete_submission' ) );
	}

	public function add_admin_menu() {
		add_menu_page( 'Show Submissions', 'Show Submissions', 'edit_posts', 'show-submissions', array( $this, 'render_admin_page' ), 'dashicons-calendar-alt', 30 );
		$this->details_hook = add_submenu_page( null, 'Submission Details', 'Submission Details', 'edit_posts', 'show-submission-details', array( $this, 'render_submission_details' ) );
	}

	public function decorate_menu_with_new_count() {
		global $wpdb, $menu;
		if ( ! is_array( $menu ) ) {
			return;
		}
		$table = $wpdb->prefix . 'lhxc_show_submissions';
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND approved = %d', $table, 'New', 0 ) );
		if ( $count > 0 ) {
			foreach ( $menu as $index => $item ) {
				if ( isset( $item[2] ) && 'show-submissions' === $item[2] ) {
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					$menu[ $index ][0] .= ' <span class="awaiting-mod">' . number_format_i18n( $count ) . '</span>';
					break;
				}
			}
		}
	}

	private function get_submission( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'lhxc_show_submissions', $id ) );
	}

	public function render_submission_details() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Permission denied.' );
		}
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! $id || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'view_submission_details_' . $id ) ) {
			wp_die( 'Invalid submission ID.' );
		}
		if ( isset( $_POST['save_submission'] ) ) {
			if ( absint( $_POST['submission_id'] ?? 0 ) !== $id ) {
				wp_die( 'Invalid submission ID.' );
			}
			$result = $this->save_submission_details( $id );
			if ( is_wp_error( $result ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			} else {
				echo '<div class="notice notice-success"><p>Submission updated successfully.</p></div>';
				if ( $result ) {
					echo '<div class="notice notice-warning"><p>' . esc_html( $result ) . '</p></div>';
				}
			}
		}
		$submission = $this->get_submission( $id );
		if ( ! $submission ) {
			wp_die( 'Submission not found.' );
		}
		include SHOW_SUBMISSIONS_PATH . 'templates/admin-details.php';
	}

	private function save_submission_details( $id ) {
		check_admin_referer( 'save_submission_details', 'submission_nonce' );
		global $wpdb;
		$existing = $this->get_submission( $id );
		if ( ! $existing ) {
			return new WP_Error( 'not_found', 'Submission not found.' );
		}
		$status = sanitize_text_field( wp_unslash( $_POST['status'] ?? '' ) );
		if ( ! in_array( $status, array( 'New', 'Edited', 'Approved', 'Archived' ), true ) ) {
			return new WP_Error( 'invalid_status', 'Invalid submission status.' );
		}
		$approved = isset( $_POST['approved'] );
		if ( $approved ) {
			$status = 'Approved';
		} elseif ( 'Approved' === $status ) {
			$status = 'Edited';
		}
		$data     = array(
			'status'   => $status,
			'approved' => $approved ? 1 : 0,
		);
		$uploaded = array();
		$removed  = array();
		if ( 'Approved' !== $existing->status || ! $approved ) {
			$fields = array(
				'booking_name'  => 'sanitize_text_field',
				'booking_email' => 'sanitize_email',
				'venue_name'    => 'sanitize_text_field',
				'venue_address' => 'sanitize_textarea_field',
				'show_date'     => 'sanitize_text_field',
				'door_time'     => 'sanitize_text_field',
				'time_zone'     => 'sanitize_text_field',
				'performers'    => 'sanitize_textarea_field',
				'ticket_price'  => 'floatval',
				'show_link'     => 'esc_url_raw',
			);
			foreach ( $fields as $field => $sanitize ) {
				if ( isset( $_POST[ $field ] ) ) {
					$data[ $field ] = $sanitize( wp_unslash( $_POST[ $field ] ) );
				}
			}
			$images             = Show_Submissions_Images::filenames( $existing->images );
			$requested_removals = isset( $_POST['removed_images'] ) && is_array( $_POST['removed_images'] ) ? array_map( 'sanitize_file_name', wp_unslash( $_POST['removed_images'] ) ) : array();
			$removed            = array_values( array_intersect( $images, $requested_removals ) );
			$uploaded           = ! empty( $_FILES['images'] ) ? Show_Submissions_Images::upload( $_FILES['images'] ) : array();
			if ( is_wp_error( $uploaded ) ) {
				return $uploaded;
			}
			$data['images'] = wp_json_encode( array_merge( array_values( array_diff( $images, $removed ) ), $uploaded ) );
		}
		$updated_submission = (object) array_merge( (array) $existing, $data );
		$warning            = '';
		if ( $approved && ! (int) $existing->approved ) {
			$event = $this->create_event( $updated_submission );
			if ( is_wp_error( $event ) ) {
				foreach ( $uploaded as $filename ) {
					wp_delete_file( Show_Submissions_Images::directory() . $filename );
				}
				return $event;
			}
		}
		$result = $wpdb->update( $wpdb->prefix . 'lhxc_show_submissions', $data, array( 'id' => $id ) );
		if ( false === $result ) {
			foreach ( $uploaded as $filename ) {
				wp_delete_file( Show_Submissions_Images::directory() . $filename );
			}
			return new WP_Error( 'save_failed', 'Failed to save submission: ' . $wpdb->last_error );
		}
		foreach ( $removed as $filename ) {
			wp_delete_file( Show_Submissions_Images::directory() . $filename );
		}
		if ( $approved && ! (int) $existing->approved ) {
			$warning = $this->send_approval_notification( $updated_submission );
		}
		return $warning;
	}

	public function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'toplevel_page_show-submissions', $this->details_hook ), true ) ) {
			return;
		}
		wp_enqueue_style( 'show-submissions-admin', show_submissions_get_asset_url( 'css/admin_style.min.css' ), array(), '1.0.1' );
		wp_enqueue_script( 'show-submissions-admin', show_submissions_get_asset_url( 'js/admin.min.js' ), array( 'jquery' ), '1.0.1', true );
		wp_localize_script(
			'show-submissions-admin',
			'showSubmissionsAdmin',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'show_submissions_admin' ),
			)
		);
	}

	public function render_admin_page() {
		global $wpdb;
		$submissions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC', $wpdb->prefix . 'lhxc_show_submissions' ) );
		?>
		<div class="wrap"><h1>Show Submissions</h1>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th>Flyer</th><th>Date Submitted</th><th>Show Date</th><th>Venue</th><th>Performers</th><th>Approval Status</th><th>Status</th><th>Actions</th></tr></thead>
			<tbody>
			<?php
			foreach ( $submissions as $submission ) :
				$images = Show_Submissions_Images::filenames( $submission->images );
				$image  = $images ? SHOW_SUBMISSIONS_URL . 'assets/submissions/' . $images[0] : SHOW_SUBMISSIONS_URL . 'assets/placeholder.png';
				$url    = wp_nonce_url( admin_url( 'admin.php?page=show-submission-details&id=' . $submission->id ), 'view_submission_details_' . $submission->id );
				?>
				<tr data-id="<?php echo esc_attr( $submission->id ); ?>">
					<td><a href="<?php echo esc_url( $image ); ?>" target="_blank"><img src="<?php echo esc_url( $image ); ?>" alt="Show Flyer" style="width:50px;height:50px;object-fit:cover"></a></td>
					<td><?php echo esc_html( gmdate( 'Y-m-d', strtotime( $submission->created_at ) ) ); ?></td>
					<td><?php echo esc_html( $submission->show_date ); ?></td>
					<td><?php echo esc_html( $this->venue_title( $submission->venue_name ) ); ?></td>
					<td><?php echo esc_html( $submission->performers ); ?></td>
					<td><label class="switch"><input type="checkbox" class="approval-toggle" <?php checked( $submission->approved, 1 ); ?>><span class="slider round"></span></label></td>
					<td class="submission-status"><?php echo esc_html( $submission->status ); ?></td>
					<td><a href="<?php echo esc_url( $url ); ?>" class="button">View Details</a> <button class="button button-delete delete-submission">Delete</button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php
	}

	public function update_submission_approval() {
		check_ajax_referer( 'show_submissions_admin', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Permission denied.', 403 );
		}
		$id    = absint( $_POST['id'] ?? 0 );
		$value = wp_unslash( $_POST['approved'] ?? '' );
		if ( ! in_array( $value, array( 'true', 'false', '1', '0' ), true ) ) {
			wp_send_json_error( 'Invalid approval value.' );
		}
		$approved   = in_array( $value, array( 'true', '1' ), true );
		$submission = $this->get_submission( $id );
		if ( ! $submission ) {
			wp_send_json_error( 'Submission not found.' );
		}
		if ( $approved && ! (int) $submission->approved ) {
			$event = $this->create_event( $submission );
			if ( is_wp_error( $event ) ) {
				wp_send_json_error( $event->get_error_message() );
			}
		}
		global $wpdb;
		$status = $approved ? 'Approved' : 'Edited';
		$result = $wpdb->update(
			$wpdb->prefix . 'lhxc_show_submissions',
			array(
				'approved' => $approved ? 1 : 0,
				'status'   => $status,
			),
			array( 'id' => $id )
		);
		if ( false === $result ) {
			wp_send_json_error( 'Failed to update approval status.' );
		}
		$warning = $approved && ! (int) $submission->approved ? $this->send_approval_notification( $submission ) : '';
		wp_send_json_success(
			array(
				'status'  => $status,
				'warning' => $warning,
			)
		);
	}

	private function create_event( $submission ) {
		if ( ! class_exists( 'Tribe__Events__API' ) || ! post_type_exists( 'tribe_events' ) || ! post_type_exists( 'tribe_venue' ) ) {
			return new WP_Error( 'calendar_missing', 'The Events Calendar must be active before approving a submission.' );
		}
		$attachments = array();
		foreach ( Show_Submissions_Images::filenames( $submission->images ) as $filename ) {
			$attachment = Show_Submissions_Images::add_to_library( $filename );
			if ( is_wp_error( $attachment ) ) {
				return $attachment;
			}
			$attachments[] = $attachment;
		}
		$existing = get_posts(
			array(
				'post_type'      => 'tribe_events',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_show_submission_id',
				'meta_value'     => $submission->id,
			)
		);
		if ( $existing ) {
			$event_id = (int) $existing[0];
		} else {
			$venue_id = $this->get_or_create_venue( $submission );
			if ( is_wp_error( $venue_id ) ) {
				return $venue_id;
			}
			try {
				$timezone = new DateTimeZone( ! empty( $submission->time_zone ) ? $submission->time_zone : wp_timezone_string() );
				$time     = $submission->music_start_time && '00:00:00' !== $submission->music_start_time ? $submission->music_start_time : $submission->door_time;
				$start    = new DateTimeImmutable( $submission->show_date . ' ' . $time, $timezone );
			} catch ( Exception $error ) {
				return new WP_Error( 'invalid_date', 'Invalid event date or time zone.' );
			}
			$end         = $start->modify( '+3 hours' );
			$date_format = Tribe__Date_Utils::datepicker_formats( tribe_get_option( 'datepickerFormat', 0 ) );
			$event_id    = Tribe__Events__API::createEvent(
				array(
					'post_title'     => sprintf( 'Show at %s', $this->venue_title( $submission->venue_name ) ),
					'post_content'   => $submission->performers,
					'post_status'    => 'publish',
					'post_type'      => 'tribe_events',
					'EventStartDate' => $start->format( $date_format ),
					'EventStartTime' => $start->format( 'H:i:s' ),
					'EventEndDate'   => $end->format( $date_format ),
					'EventEndTime'   => $end->format( 'H:i:s' ),
					'EventTimezone'  => $timezone->getName(),
					'EventURL'       => $submission->show_link,
					'EventCost'      => $submission->ticket_price,
					'venue'          => array( 'VenueID' => $venue_id ),
					'meta_input'     => array(
						'_show_submission_id' => $submission->id,
						'_EventDoorTime'      => $submission->door_time,
						'_EventShowLink'      => $submission->show_link,
						'_EventTicketLink'    => $submission->ticket_link,
					),
				)
			);
			if ( is_wp_error( $event_id ) ) {
				return $event_id;
			}
		}
		foreach ( $attachments as $attachment ) {
			if ( ! has_post_thumbnail( $event_id ) && ! set_post_thumbnail( $event_id, $attachment ) ) {
				return new WP_Error( 'thumbnail_failed', 'Could not set the event flyer.' );
			}
		}
		return $event_id;
	}

	private function get_or_create_venue( $submission ) {
		if ( is_numeric( $submission->venue_name ) ) {
			$id = (int) $submission->venue_name;
			return 'tribe_venue' === get_post_type( $id ) ? $id : new WP_Error( 'invalid_venue', 'The selected venue no longer exists.' );
		}
		$venues = get_posts(
			array(
				'post_type'      => 'tribe_venue',
				'title'          => $submission->venue_name,
				'posts_per_page' => 1,
			)
		);
		if ( $venues ) {
			return $venues[0]->ID;
		}
		return wp_insert_post(
			array(
				'post_title'  => $submission->venue_name,
				'post_type'   => 'tribe_venue',
				'post_status' => 'publish',
				'meta_input'  => array( '_VenueAddress' => $submission->venue_address ),
			),
			true
		);
	}

	private function venue_title( $name ) {
		return is_numeric( $name ) ? get_the_title( (int) $name ) : $name;
	}

	private function send_approval_notification( $submission ) {
		$settings = get_option( 'show_submissions_approval_notification', array() );
		if ( empty( $settings['enabled'] ) ) {
			return '';
		}
		$headers = array();
		if ( ! empty( $settings['cc'] ) ) {
			$headers[] = 'Cc: ' . $settings['cc'];
		}
		if ( ! empty( $settings['bcc'] ) ) {
			$headers[] = 'Bcc: ' . $settings['bcc'];
		}
		$sent = ! empty( $settings['to'] ) && wp_mail( $settings['to'], 'Show Submission Approved', sprintf( 'The show at %s on %s was approved.', $this->venue_title( $submission->venue_name ), $submission->show_date ), $headers );
		return $sent ? '' : 'Submission approved, but the approval notification could not be sent.';
	}

	public function delete_submission() {
		check_ajax_referer( 'show_submissions_admin', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Permission denied.', 403 );
		}
		$id         = absint( $_POST['id'] ?? 0 );
		$submission = $this->get_submission( $id );
		if ( ! $submission ) {
			wp_send_json_error( 'Submission not found.' );
		}
		global $wpdb;
		if ( false === $wpdb->delete( $wpdb->prefix . 'lhxc_show_submissions', array( 'id' => $id ), array( '%d' ) ) ) {
			wp_send_json_error( 'Failed to delete submission.' );
		}
		foreach ( Show_Submissions_Images::filenames( $submission->images ) as $filename ) {
			wp_delete_file( Show_Submissions_Images::directory() . sanitize_file_name( $filename ) );
		}
		wp_send_json_success( 'Submission deleted.' );
	}
}
