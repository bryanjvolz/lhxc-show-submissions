<?php
// phpcs:ignoreFile -- Standalone test doubles intentionally reproduce WordPress and Events Calendar APIs.
// Focused tests for the approval state machine without a WordPress database.
define( 'ABSPATH', __DIR__ . '/' );
define( 'SHOW_SUBMISSIONS_PATH', dirname( __DIR__ ) . '/' );
define( 'SHOW_SUBMISSIONS_URL', 'https://example.test/plugin/' );
define( 'MB_IN_BYTES', 1048576 );
class WP_Error {
	private $message;
	public function __construct( $code, $message ) {
		$this->message = $message; }
	public function get_error_message() {
		return $this->message; }
}
class Json_Response extends Exception {
	public $success;
	public $data;
	public function __construct( $success, $data ) {
		$this->success = $success;
		$this->data    = $data; }
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function add_action( ...$args ) {}
function check_ajax_referer( ...$args ) {}
function check_admin_referer( ...$args ) {}
function current_user_can( ...$args ) {
	return $GLOBALS['allowed']; }
function absint( $value ) {
	return abs( (int) $value ); }
function wp_unslash( $value ) {
	return $value; }
function sanitize_text_field( $value ) {
	return trim( $value ); }
function sanitize_textarea_field( $value ) {
	return trim( $value ); }
function sanitize_email( $value ) {
	return $value; }
function esc_url_raw( $value ) {
	return $value; }
function esc_url( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function admin_url( $path ) {
	return '/wp-admin/' . $path; }
function wp_nonce_url( $url, $action ) {
	return $url; }
function selected( $value, $expected ) {
	if ( $value === $expected ) {
		echo 'selected';
	}
}
function checked( $value, $expected ) {
	if ( $value == $expected ) {
		echo 'checked';
	}
}
function wp_json_encode( $value ) {
	return json_encode( $value ); }
function wp_send_json_error( $data, ...$args ) {
	throw new Json_Response( false, $data ); }
function wp_send_json_success( $data = null ) {
	throw new Json_Response( true, $data ); }
function get_option( ...$args ) {
	return array(); }
function post_type_exists( $type ) {
	return $GLOBALS['calendar_active']; }
function get_post_type( $id ) {
	return 'tribe_venue'; }
function get_the_title( $id ) {
	return 'Test Venue'; }
function wp_timezone_string() {
	return 'UTC'; }
function tribe_get_option( $key, $default = null ) {
	return 2;
}
class Tribe__Date_Utils {
	public static function datepicker_formats( $format ) {
		return 'm/d/Y';
	}
}
function get_posts( $args ) {
	if ( 'tribe_events' === $args['post_type'] ) {
		return array_keys( $GLOBALS['events'] );
	}
	return array();
}
function wp_insert_post( $data, $return_error = false ) {
	if ( $GLOBALS['insert_fails'] ) {
		return new WP_Error( 'insert_failed', 'Event creation failed.' );
	}
	$id                       = count( $GLOBALS['events'] ) + 1;
	$GLOBALS['events'][ $id ] = $data;
	return $id;
}
class Tribe__Events__API {
	public static function createEvent( $data ) {
		return wp_insert_post( $data, true );
	}
}
function wp_delete_file( $path ) {}
function wp_mkdir_p( $path ) {
	return true;
}
function sanitize_file_name( $name ) {
	return basename( $name );
}
function wp_check_filetype_and_ext( $path, $name, $mimes ) {
	return array( 'ext' => 'jpg', 'type' => 'image/jpeg' );
}
function wp_get_image_mime( $path ) {
	return 'text/plain';
}
class Fake_DB {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $row;
	public function prepare( ...$args ) {
		return 'query'; }
	public function get_row( $query ) {
		return clone $this->row; }
	public function get_var( $query ) {
		return $this->row->images;
	}
	public function update( $table, $data, $where ) {
		foreach ( $data as $key => $value ) {
			$this->row->$key = $value;
		}
		return 1;
	}
}
class Fake_Multi_DB extends Fake_DB {
	public $rows = array();
	public $last_query;
	public $fail_id = 0;
	public function prepare( ...$args ) {
		return $args;
	}
	public function get_row( $query ) {
		$id = $query[2];
		return isset( $this->rows[ $id ] ) ? clone $this->rows[ $id ] : null;
	}
	public function get_results( $query ) {
		$this->last_query = $query;
		return array_values( $this->rows );
	}
	public function update( $table, $data, $where ) {
		if ( $where['id'] === $this->fail_id ) {
			return false;
		}
		foreach ( $data as $key => $value ) {
			$this->rows[ $where['id'] ]->$key = $value;
		}
		return 1;
	}
}
require SHOW_SUBMISSIONS_PATH . 'includes/class-show-submissions-images.php';
require SHOW_SUBMISSIONS_PATH . 'includes/class-show-submissions-admin.php';
require SHOW_SUBMISSIONS_PATH . 'includes/class-show-submissions-block.php';

function assert_test( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
function approval( $admin, $value ) {
	$_POST = array(
		'id'       => '42',
		'approved' => $value,
	);
	try {
		$admin->update_submission_approval();
	} catch ( Json_Response $response ) {
		return $response;
	}
	throw new RuntimeException( 'No AJAX response.' );
}

$GLOBALS['allowed']         = true;
$GLOBALS['calendar_active'] = true;
$GLOBALS['insert_fails']    = false;
$GLOBALS['events']          = array();
$wpdb                       = new Fake_DB();
$wpdb->row                  = (object) array(
	'id'               => 42,
	'approved'         => 0,
	'status'           => 'New',
	'images'           => '[]',
	'venue_name'       => '123',
	'venue_address'    => '',
	'show_date'        => '2026-12-10',
	'door_time'        => '23:30:00',
	'music_start_time' => '23:30:00',
	'time_zone'        => 'America/New_York',
	'performers'       => 'Band',
	'show_link'        => '',
	'ticket_price'     => 10,
	'ticket_link'      => 'https://example.test/tickets',
	'submitter_name'   => 'Original',
	'submitter_email'  => 'original@example.test',
	'door_price'       => 7,
);
$admin                      = new Show_Submissions_Admin();
$response                   = approval( $admin, 'true' );
assert_test( $response->success && 1 === $wpdb->row->approved, 'Approval must persist.' );
assert_test( 1 === count( $GLOBALS['events'] ), 'Approval must create one event.' );
$event = $GLOBALS['events'][1];
assert_test( '12/11/2026' === $event['EventEndDate'] && '02:30:00' === $event['EventEndTime'], 'Event end must cross midnight using the calendar date format.' );
assert_test( 'America/New_York' === $event['EventTimezone'], 'Event must use the submission time zone.' );
assert_test( 123 === $event['venue']['VenueID'], 'Existing venue ID must be reused.' );
approval( $admin, 'true' );
assert_test( 1 === count( $GLOBALS['events'] ), 'Repeated approval must not duplicate events.' );
approval( $admin, 'false' );
assert_test( 0 === $wpdb->row->approved && 'Edited' === $wpdb->row->status, 'False must unapprove.' );
approval( $admin, 'true' );
assert_test( 1 === count( $GLOBALS['events'] ), 'Reapproval must reuse the event.' );

$GLOBALS['allowed'] = false;
assert_test( ! approval( $admin, 'false' )->success && 1 === $wpdb->row->approved, 'Unauthorized updates must fail.' );
$GLOBALS['allowed'] = true;
approval( $admin, 'false' );
$GLOBALS['events']       = array();
$GLOBALS['insert_fails'] = true;
assert_test( ! approval( $admin, 'true' )->success && 0 === $wpdb->row->approved, 'Event failure must leave the submission unapproved.' );

$_POST  = array(
	'status'       => 'Edited',
	'booking_name' => 'Updated',
);
$_FILES = array();
$save   = new ReflectionMethod( $admin, 'save_submission_details' );
$result = $save->invoke( $admin, 42 );
assert_test( ! is_wp_error( $result ), 'Details save must succeed.' );
assert_test( 'Updated' === $wpdb->row->booking_name && 'Original' === $wpdb->row->submitter_name && 7 === $wpdb->row->door_price && 'https://example.test/tickets' === $wpdb->row->ticket_link, 'Details save must preserve hidden fields.' );
$GLOBALS['insert_fails'] = false;
$_POST = array( 'status' => 'New', 'approved' => '1' );
$result = $save->invoke( $admin, 42 );
assert_test( ! is_wp_error( $result ) && 1 === $wpdb->row->approved && 'Approved' === $wpdb->row->status, 'A checked details checkbox must approve.' );
$invalid_image = Show_Submissions_Images::upload(
	array(
		'name' => array( 'flyer.jpg' ),
		'tmp_name' => array( '/tmp/not-an-image' ),
		'error' => array( UPLOAD_ERR_OK ),
		'size' => array( 10 ),
	)
);
assert_test( is_wp_error( $invalid_image ), 'A disguised non-image must be rejected.' );
$large_image = Show_Submissions_Images::upload(
	array(
		'name' => array( 'flyer.jpg' ),
		'tmp_name' => array( '/tmp/not-an-image' ),
		'error' => array( UPLOAD_ERR_OK ),
		'size' => array( 5 * MB_IN_BYTES + 1 ),
	)
);
assert_test( is_wp_error( $large_image ), 'An oversized image must be rejected.' );
$block = ( new ReflectionClass( 'Show_Submissions_Block' ) )->newInstanceWithoutConstructor();
$_POST = array( 'filename' => 'other.jpg', 'submission_id' => '42' );
try {
	$block->add_to_media_library();
	throw new RuntimeException( 'Media request should have failed.' );
} catch ( Json_Response $response ) {
	assert_test( ! $response->success && 'Image does not belong to this submission.' === $response->data, 'Media requests must verify image ownership.' );
}

$multi_db = new Fake_Multi_DB();
$multi_db->rows[42] = clone $wpdb->row;
$multi_db->rows[42]->approved = 0;
$multi_db->rows[42]->status = 'New';
$multi_db->rows[42]->created_at = '2026-12-10 23:59:59';
$multi_db->rows[43] = clone $multi_db->rows[42];
$multi_db->rows[43]->id = 43;
$wpdb = $multi_db;
function bulk_status( $admin, $ids, $status ) {
	$_POST = array( 'ids' => $ids, 'status' => $status );
	try {
		$admin->bulk_update_submission_status();
	} catch ( Json_Response $response ) {
		return $response;
	}
	throw new RuntimeException( 'No bulk AJAX response.' );
}

$GLOBALS['allowed'] = false;
assert_test( ! bulk_status( $admin, array( '42' ), 'Archived' )->success && 'New' === $wpdb->rows[42]->status, 'Unauthorized bulk updates must fail.' );
$GLOBALS['allowed'] = true;
assert_test( ! bulk_status( $admin, array( '42' ), 'Invalid' )->success, 'Invalid bulk statuses must fail.' );
assert_test( ! bulk_status( $admin, array( '42', '-43' ), 'Archived' )->success && 'New' === $wpdb->rows[42]->status, 'Invalid IDs must be rejected before updates.' );
$wpdb->fail_id = 43;
$response = bulk_status( $admin, array( '42', '042', '43', '99' ), 'Archived' );
assert_test( $response->success && 1 === count( $response->data['updated'] ) && 2 === count( $response->data['failed'] ), 'Bulk results must report each distinct success and failure.' );
assert_test( 'Archived' === $wpdb->rows[42]->status && 0 === $wpdb->rows[42]->approved && 'New' === $wpdb->rows[43]->status, 'Bulk updates must persist only successful records.' );
$wpdb->fail_id = 0;
$GLOBALS['events'] = array();
$GLOBALS['calendar_active'] = true;
$response = bulk_status( $admin, array( '42' ), 'Approved' );
assert_test( $response->success && 1 === $wpdb->rows[42]->approved && 'Approved' === $wpdb->rows[42]->status && 1 === count( $GLOBALS['events'] ), 'Bulk approval must create an event and persist approval.' );
$GLOBALS['calendar_active'] = false;
$response = bulk_status( $admin, array( '42', '43' ), 'Approved' );
assert_test( 1 === count( $response->data['updated'] ) && 1 === count( $response->data['failed'] ) && 0 === $wpdb->rows[43]->approved, 'Failed event creation must not approve the record; already approved records must remain approved.' );
$response = bulk_status( $admin, array( '42' ), 'Edited' );
assert_test( 0 === $wpdb->rows[42]->approved && 'Edited' === $wpdb->rows[42]->status && 1 === count( $GLOBALS['events'] ), 'Changing an approved status must leave the existing event intact.' );

$_GET = array( 'submission_status' => 'New', 'submitted_from' => '2026-12-01', 'submitted_to' => '2026-12-10' );
ob_start();
$admin->render_admin_page();
$html = ob_get_clean();
assert_test( strpos( $wpdb->last_query[0], 'status = %s' ) !== false && strpos( $wpdb->last_query[0], 'created_at >= %s' ) !== false && strpos( $wpdb->last_query[0], 'created_at < %s' ) !== false, 'Filters must constrain status and submission timestamps.' );
assert_test( $wpdb->last_query[1] === array( 'wp_lhxc_show_submissions', 'New', '2026-12-01 00:00:00', '2026-12-11 00:00:00' ), 'Date filters must include both boundary days.' );
assert_test( strpos( $html, 'submission-select' ) !== false && strpos( $html, 'select-all-submissions' ) !== false, 'The list must expose bulk selection.' );
$_GET = array( 'submitted_to' => '2026-12-10' );
ob_start();
$admin->render_admin_page();
ob_end_clean();
assert_test( $wpdb->last_query[1] === array( 'wp_lhxc_show_submissions', '2026-12-11 00:00:00' ), 'An end date alone must include the complete day.' );
$_GET = array( 'submitted_from' => '2026-02-30' );
$wpdb->last_query = null;
ob_start();
$admin->render_admin_page();
$html = ob_get_clean();
assert_test( null === $wpdb->last_query && strpos( $html, 'Enter a valid submitted date range.' ) !== false, 'Invalid calendar dates must be rejected.' );
$_GET = array( 'submitted_from' => '2026-12-11', 'submitted_to' => '2026-12-10' );
$wpdb->last_query = null;
ob_start();
$admin->render_admin_page();
$html = ob_get_clean();
assert_test( null === $wpdb->last_query && strpos( $html, 'Enter a valid submitted date range.' ) !== false, 'Reversed dates must report an error instead of querying.' );
$_GET = array( 'submission_status' => 'bogus' );
ob_start();
$admin->render_admin_page();
$html = ob_get_clean();
assert_test( null === $wpdb->last_query && strpos( $html, 'Invalid filter value.' ) !== false, 'Invalid statuses must report an error instead of querying.' );
echo "Admin workflow tests passed.\n";
