<?php
/**
 * Unit tests without WordPress: php tests/run.php [capture cf7 guardngin privacy admin marks import copies zips publish timezone]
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
foreach ( array( 'class-dfv-copies', 'class-dfv-install', 'class-dfv-settings', 'class-dfv-store', 'class-dfv-marks', 'capture/interface-dfv-source', 'capture/class-dfv-capture', 'capture/class-dfv-source-divi', 'capture/class-dfv-source-cf7', 'class-dfv-attribution', 'class-dfv-spam', 'class-dfv-ga4', 'class-dfv-formtest', 'class-dfv-cleanup', 'class-dfv-privacy', 'class-dfv-import', 'class-dfv-onboarding', 'class-dfv-plugin', 'functions', 'admin/class-dfv-ui', 'admin/class-dfv-fields', 'admin/class-dfv-csv', 'admin/class-dfv-admin-list', 'admin/class-dfv-admin-analytics', 'admin/class-dfv-settings-page' ) as $f ) {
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

$parts = array_slice( $argv, 1 );
foreach ( $parts ? $parts : array( 'capture', 'cf7', 'guardngin', 'privacy', 'admin', 'marks', 'import', 'copies', 'zips', 'publish', 'timezone' ) as $f ) {
	require __DIR__ . "/test-$f.php";
}
echo "$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
