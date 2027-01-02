<?php
/**
 * Unit tests without WordPress: php tests/run.php [capture cf7 guardngin privacy admin marks import files upload phone updates copies zips publish timezone]
 *
 * Without names: all of them. Needs the PHP extensions pdo_sqlite, mbstring and zip, and the programs git, zip, bash.
 *
 * @package FormVault
 */

require __DIR__ . '/stubs.php';
define( 'DFV_VERSION', '9.0.0' );
define( 'DFV_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'DFV_PLUGIN_URL', 'https://www.example.com/wp-content/plugins/form-vault/' );
define( 'DFV_PLUGIN_BASENAME', 'form-vault/form-vault.php' );
define( 'WPCF7_VERSION', '6.2.7' );
foreach ( array( 'class-dfv-copies', 'class-dfv-install', 'class-dfv-settings', 'class-dfv-store', 'class-dfv-files', 'class-dfv-upload', 'class-dfv-phone', 'class-dfv-marks', 'capture/interface-dfv-source', 'capture/class-dfv-capture', 'capture/class-dfv-source-divi', 'capture/class-dfv-source-cf7', 'class-dfv-attribution', 'class-dfv-spam', 'class-dfv-ga4', 'class-dfv-formtest', 'class-dfv-cleanup', 'class-dfv-privacy', 'class-dfv-import', 'class-dfv-onboarding', 'class-dfv-plugin', 'class-dfv-updates', 'functions', 'admin/class-dfv-ui', 'admin/class-dfv-fields', 'admin/class-dfv-csv', 'admin/class-dfv-admin-list', 'admin/class-dfv-admin-analytics', 'admin/class-dfv-guide', 'admin/class-dfv-settings-page' ) as $f ) {
	require DFV_PLUGIN_DIR . "includes/$f.php";
}

$passed = 0;

/** Compare. */
function same( $name, $want, $is ) {
	if ( $want === $is ) {
		$GLOBALS['passed']++;
		return;
	}
	$GLOBALS['failed']++;
	echo "FAILED $name\n  want " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n  is   " . json_encode( $is, JSON_UNESCAPED_UNICODE ) . "\n";
}

/** A group with a new website. One that stops half-way counts as failed. */
function group( $name, $run ) {
	fresh();
	settings( array() );
	DFV_Install::install();
	DFV_Spam::init();
	DFV_Attribution::init();
	DFV_GA4::init();
	try {
		$run();
	} catch ( Throwable $e ) {
		$GLOBALS['failed']++;
		echo "FAILED $name stopped: " . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
	}
}

/** Save settings as they are in the database. Null = never saved. */
function settings( $s ) {
	delete_option( 'dfv_settings' );
	if ( null !== $s ) {
		update_option( 'dfv_settings', array_merge( DFV_Settings::defaults(), $s ) );
	}
	forget_settings();
}

/** A new page load reads the settings again. */
function forget_settings() {
	$p = new ReflectionProperty( 'DFV_Settings', 'cache' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, null );
}

/** All rows, oldest first. */
function rows( $args = array() ) {
	return DFV_Store::query( $args + array( 'orderby' => 'id', 'order' => 'ASC' ) );
}

/** One lead through the capture core. */
function lead( $fields, $more = array() ) {
	return DFV_Capture::capture( $more + array( 'source' => 'divi', 'form_id' => 'f1', 'fields' => $fields ) );
}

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

/** What a page of wp-admin shows. */
function shown( $call, ...$args ) {
	ob_start();
	try {
		call_user_func_array( $call, $args );
	} catch ( WP_Stop $e ) {
		echo $e->getMessage();
	}
	return ob_get_clean();
}

/** Whole days until the first deletion. */
function wait_days() {
	return (int) round( ( DFV_Cleanup::start() - time() ) / DAY_IN_SECONDS );
}

/** Day in Kuala Lumpur, some days from now. */
function wp_date_kl( $days ) {
	return ( new DateTimeImmutable( "+$days days", wp_timezone() ) )->format( 'Y-m-d' );
}

/** The address of a file as the old plugin wrote it. */
function file_url( $name ) {
	return "https://www.example.com/wp-content/uploads/advanced-cf7-upload/$name";
}

/** Ask for a file as a browser does. Gives the text of wp_die(), or "sent: " and the name. */
function ask_file( $id, $field, $nonce = null, $caps = array( 'manage_options' ) ) {
	$GLOBALS['user']['caps'] = $caps;
	$_GET                    = array( 'id' => (string) $id, 'field' => (string) $field );
	$_REQUEST                = $_GET + array( '_wpnonce' => null === $nonce ? "nonce-dfv_file_{$id}_$field" : $nonce );
	return shown( array( 'DFV_Admin_List', 'handle_file' ) );
}

$parts = array_slice( $argv, 1 );
foreach ( $parts ? $parts : array( 'capture', 'cf7', 'guardngin', 'privacy', 'admin', 'marks', 'import', 'files', 'upload', 'phone', 'updates', 'copies', 'zips', 'publish', 'timezone' ) as $f ) {
	require __DIR__ . "/test-$f.php";
}
echo "$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
