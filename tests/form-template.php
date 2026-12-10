<?php
define( 'ABSPATH', __DIR__ . '/' );
define( 'SHOW_SUBMISSIONS_PATH', dirname( __DIR__ ) . '/' );

function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

foreach ( array( 'UTC', 'America/Chicago' ) as $server_timezone ) {
	date_default_timezone_set( $server_timezone );
	ob_start();
	include SHOW_SUBMISSIONS_PATH . 'templates/form.php';
	$html = ob_get_clean();

	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$document->loadHTML( $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	$xpath    = new DOMXPath( $document );
	$selected = $xpath->query( '//*[@id="time_zone"]/option[@selected]' );
	if ( 1 !== $selected->length || 'America/Kentucky/Louisville' !== $selected->item( 0 )->getAttribute( 'value' ) ) {
		throw new RuntimeException( 'Louisville must be the default regardless of server time zone.' );
	}
	$abbreviation = ( new DateTime( 'now', new DateTimeZone( 'America/Kentucky/Louisville' ) ) )->format( 'T' );
	if ( 'Louisville Time (' . $abbreviation . ')' !== $selected->item( 0 )->textContent ) {
		throw new RuntimeException( 'Louisville must display its current seasonal abbreviation.' );
	}
	if ( 1 !== $xpath->query( '//*[@id="time_zone"]/option[@value="America/Chicago"]' )->length ) {
		throw new RuntimeException( 'Other time zones must remain available.' );
	}
}
echo "Form template tests passed.\n";
