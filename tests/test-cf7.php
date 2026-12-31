<?php
/**
 * Contact Form 7.
 *
 * @package FormVault
 */

/**
 * A visitor sends the form: the steps of WPCF7_Submission::proceed(). One submission is one page load.
 *
 * @param string $end    Status at the end. "init" = PHP stopped while the email was being sent, "broken" = before that,
 *                       so nobody knows if the fields were right.
 * @param array  $posted What Contact Form 7 has after its own cleaning.
 * @param array  $more   form, files, meta, twice.
 */
function visitor( $end, $posted = array( 'your-name' => 'Ann', 'your-email' => 'ann@example.com', 'your-message' => 'Hello' ), $more = array() ) {
	foreach ( array( 'wpcf7_before_send_mail', 'wpcf7_mail_sent', 'wpcf7_mail_failed', 'shutdown' ) as $h ) {
		unset( $GLOBALS['hooks'][ $h ] );
	}
	$source = new DFV_Source_CF7();
	$source->register();
	$s         = new WPCF7_Submission();
	$s->form   = isset( $more['form'] ) ? $more['form'] : new WPCF7_ContactForm();
	$s->posted = $posted;
	$s->files  = isset( $more['files'] ) ? $more['files'] : array();
	$s->meta   = ( isset( $more['meta'] ) ? $more['meta'] : array() ) + $s->meta;
	WPCF7_Submission::$instance = $s;
	$abort = false;
	if ( ! in_array( $end, array( 'validation_failed', 'acceptance_missing', 'spam', 'broken' ), true ) ) {
		do_action_ref_array( 'wpcf7_before_send_mail', array( $s->form, &$abort, $s ) );
	}
	$s->status = 'broken' === $end ? 'init' : $end;
	if ( 'mail_sent' === $end ) {
		do_action( 'wpcf7_mail_sent', $s->form );
		empty( $more['twice'] ) || do_action( 'wpcf7_mail_sent', $s->form );
	} elseif ( 'mail_failed' === $end ) {
		do_action( 'wpcf7_mail_failed', $s->form );
	}
	if ( 'init' !== $end ) {
		do_action( 'wpcf7_submit', $s->form, array( 'status' => $end ) );
	}
	do_action( 'shutdown' );
	WPCF7_Submission::$instance = null;
}

group( 'What is saved', static function () {
	foreach ( array( 'mail_sent' => 'sent', 'mail_failed' => 'failed', 'init' => 'unknown', 'aborted' => 'stopped' ) as $end => $mark ) {
		$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
		visitor( $end );
		same( "$end: once, with its mark", array( array( 'your-name' => 'Ann', 'your-email' => 'ann@example.com', 'your-message' => 'Hello', '_mail' => $mark ) ), array_column( rows(), 'fields' ) );
	}
	$GLOBALS['wpdb']->query( 'DELETE FROM wp_dfv_submissions' );
	foreach ( array( 'validation_failed', 'acceptance_missing', 'spam', 'payment_required', 'broken' ) as $end ) {
		visitor( $end );
	}
	same( 'no mistakes, no spam, no step in between', 0, count( rows() ) );
	visitor( 'mail_sent', array( 'your-name' => 'Ann' ), array( 'meta' => array( 'do_not_store' => true ) ) );
	same( 'the form or the visitor does not allow it', 0, count( rows() ) );
	visitor( 'mail_sent', array( 'your-name' => '' ) );
	same( 'an empty form', 0, count( rows() ) );
	visitor( 'mail_sent', array( 'a' => 'b' ), array( 'twice' => true ) );
	same( 'another plugin runs the hook again', 1, count( rows() ) );
} );

group( 'Lead', static function () {
	$_COOKIE['dfv_attr'] = addslashes( json_encode( array( 'l' => array( 's' => 'google' ) ) ) );
	visitor( 'mail_failed' );
	$r = rows()[0];
	same( 'form and page', array( 'cf7', '12', 'Contact form 1', 5, 'https://www.example.com/contact/?utm_source=x', 'Contact' ), array( $r['source'], $r['form_id'], $r['form_name'], (int) $r['page_id'], $r['page_url'], $r['page_title'] ) );
	same( 'campaign and device', array( 'google', 'mobile' ), array( $r['utm_source'], $r['device'] ) );
	visitor( 'mail_sent', array( 'a' => 'b' ), array( 'meta' => array( 'url' => 'https://www.example.com/wp-json/contact-form-7/v1/contact-forms/12/feedback' ) ) );
	same( 'the browser does not tell the page', 'https://www.example.com/page-5/', rows()[1]['page_url'] );
	visitor( 'mail_sent', array( 'a' => 'b' ), array( 'meta' => array( 'container_post_id' => 6 ) ) );
	same( 'the title of a draft is not given to a visitor', '', rows()[2]['page_title'] );
	visitor( 'mail_sent', array( 'a' => 'b' ), array( 'meta' => array( 'container_post_id' => 0, 'url' => '' ) ) );
	same( 'nothing known about the page', array( 0, '' ), array( (int) rows()[3]['page_id'], rows()[3]['page_url'] ) );
} );

group( 'Fields', static function () {
	$form = new WPCF7_ContactForm( array( 'text*' => 'your-name', 'checkbox' => 'services', 'radio' => 'time', 'file' => 'cv', 'file#2' => 'photo', 'quiz' => 'sum', 'captchar' => 'pic', 'acceptance' => 'terms', 'text#2' => 'captcha-note' ) );
	visitor(
		'mail_sent',
		array(
			'your-name'            => '张三',
			'services'             => array( 'SEO', 'Ads' ),
			'time'                 => array( 'Morning' ),
			'cv'                   => 'a94a8fe5ccb19ba61c4c0873d391e987982fbbd3',
			'sum'                  => '7',
			'pic'                  => 'XK4P',
			'terms'                => '1',
			'captcha-note'         => 'a real field',
			'company'              => 'Plain HTML field',
			'g-recaptcha-response' => 'token',
			'h-captcha-response'   => 'token',
			'cf-turnstile-response' => 'token',
			'dfv_hp_website'       => '',
			'guardngin_word'       => 'x',
			'_wpcf7'               => '12',
			'deep'                 => array( 'x' => array( 'y' => array( 'one', 'two' ) ) ),
		),
		array( 'form' => $form, 'files' => array( 'cv' => array( '/var/www/uploads/wpcf7_uploads/0123/my cv 名.pdf' ), 'photo' => '/var/www/uploads/wpcf7_uploads/0456/me.jpg' ) )
	);
	same(
		'several choices, file names only, no captcha answers, no own fields',
		array( 'your-name' => '张三', 'services' => array( 'SEO', 'Ads' ), 'time' => 'Morning', 'cv' => 'my cv 名.pdf', 'terms' => '1', 'captcha-note' => 'a real field', 'company' => 'Plain HTML field', 'deep' => array( 'one', 'two' ), 'photo' => 'me.jpg', '_mail' => 'sent' ),
		rows()[0]['fields']
	);
	visitor( 'mail_sent', array( 'amount' => '0' ) );
	same( 'a zero is an answer', '0', rows()[1]['fields']['amount'] );
} );

group( 'GA4', static function () {
	visitor( 'mail_sent' );
	same( 'one event, own name', array( 1, 1 ), array( substr_count( $GLOBALS['inline'], 'dfvLeadEvent' ), substr_count( $GLOBALS['inline'], '"lead_source":"form_vault"' ) ) );
	$GLOBALS['inline'] = '';
	visitor( 'aborted' );
	same( 'no event when the visitor saw an error', '', $GLOBALS['inline'] );
	settings( array( 'ga4_cf7' => false ) );
	visitor( 'mail_sent' );
	same( 'the website counts these forms itself', '', $GLOBALS['inline'] );
	lead( array( 'a' => 'b' ) );
	same( 'Divi goes on', 1, substr_count( $GLOBALS['inline'], 'dfvLeadEvent' ) );
} );

group( 'GA4 after an update', static function () {
	settings( null );
	same( 'a new website: on', true, DFV_Settings::get( 'ga4_cf7' ) );
	$old = DFV_Settings::defaults();
	unset( $old['ga4_cf7'], $old['keep_years'] );
	update_option( 'dfv_settings', $old );
	forget_settings();
	same( 'a website from before 2.0.0: off until a person switches it on', false, DFV_Settings::get( 'ga4_cf7' ) );
	same( 'the event for Divi stays on', true, DFV_Settings::get( 'ga4_enabled' ) );
} );

group( 'An error of another plugin', static function () {
	add_filter( 'dfv_capture_submission', static function () { throw new Error( 'broken' ); } );
	$log = ini_set( 'error_log', '/dev/null' );
	visitor( 'mail_sent' );
	ini_set( 'error_log', (string) $log );
	same( 'the visitor gets the normal answer', 0, count( rows() ) );
} );

group( 'The database refuses the lead', static function () {
	$GLOBALS['wpdb']->query( 'DROP TABLE wp_dfv_submissions' );
	$GLOBALS['wpdb']->show_errors = true;
	$file = ABSPATH . 'error.log';
	$log  = ini_set( 'error_log', $file );
	$out  = shown( 'visitor', 'mail_sent' );
	ini_set( 'error_log', (string) $log );
	same( 'nothing gets into the answer for the visitor', '', $out );
	same( 'the site shows errors as before', false, $GLOBALS['wpdb']->suppress_errors );
	$text = (string) file_get_contents( $file );
	same( 'the error log has it, without the enquiry', array( 1, 0 ), array( substr_count( $text, 'Form Vault could not save an enquiry' ), preg_match( '/ann|hello/i', $text ) ) );
} );

group( 'Which forms are there', static function () {
	same( 'only Contact Form 7', array( 'cf7' ), DFV_Plugin::sources() );
	$GLOBALS['theme'] = 'Divi';
	same( 'both', array( 'divi', 'cf7' ), DFV_Plugin::sources() );
	unset( $GLOBALS['theme'] );
} );
