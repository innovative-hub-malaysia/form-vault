<?php
/**
 * Daily clean-up: form tests after 30 days, and leads after the time that is set under Data & Privacy (5 years, unless
 * a person chose something else).
 *
 * No update and no import may delete old leads out of the blue. So the first deletion waits 30 days when leads are
 * there already, and until then a notice says how many will go, and when.
 *
 * Form Vault stores no uploaded files. A lead has only the name of a file, so there is no file to delete with it, and
 * files of the form plugin or of the media library are never touched.
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class DFV_Cleanup
 */
class DFV_Cleanup {

	const HOOK = 'dfv_cleanup';

	/** Option: Unix time of the first deletion of leads. Without it no lead is deleted. */
	const START_OPTION = 'dfv_delete_from';

	/** Option: what was deleted, one line per day. Only dates and numbers. */
	const LOG_OPTION = 'dfv_cleanup_log';

	/** Days between an update or an import and the first deletion. */
	const WAIT_DAYS = 30;

	/** Rows per day. Many old leads go in pieces, so that no website gets slow. */
	const PIECE = 500;

	/** Lines in the log. */
	const LOG_LINES = 60;

	/**
	 * Hooks. The timer repairs itself: a website that updates by itself never runs the activation.
	 */
	public static function init() {
		self::set_start();
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * The first page load with this version: an empty vault can start now, one with leads waits.
	 */
	protected static function set_start() {
		if ( self::start() || null === DFV_Store::numbers() ) {
			return; // Set already, or the table cannot be read: then nobody knows what is in it, and nothing is deleted.
		}
		if ( DFV_Store::count() ) {
			self::wait();
		} else {
			update_option( self::START_OPTION, time() );
		}
	}

	/**
	 * No deletion of leads in the next 30 days. After an update, and after an import of old leads.
	 */
	public static function wait() {
		update_option( self::START_OPTION, time() + self::WAIT_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * When the deletion of leads starts.
	 *
	 * @return int Unix time, 0 = not known, so nothing is deleted.
	 */
	public static function start() {
		$start = get_option( self::START_OPTION );
		return is_scalar( $start ) && ctype_digit( (string) $start ) ? (int) $start : 0;
	}

	/**
	 * The choices for how long leads are kept.
	 *
	 * @return array Years => label. 0 = until a person deletes them.
	 */
	public static function choices() {
		$out = array();
		for ( $years = 1; $years <= 10; $years++ ) {
			/* translators: %d: number of years. */
			$out[ $years ] = sprintf( _n( '%d year', '%d years', $years, 'form-vault' ), $years );
		}
		$out[0] = __( 'Keep until I delete them', 'form-vault' );
		return $out;
	}

	/**
	 * The saved choice, or 0 for everything that is not one of the choices: a broken setting never deletes a lead.
	 *
	 * @param mixed $years Setting.
	 * @return int
	 */
	public static function valid( $years ) {
		return ( is_int( $years ) || is_string( $years ) ) && ctype_digit( (string) $years ) && $years <= 10 ? (int) $years : 0;
	}

	/**
	 * How long this website keeps its leads.
	 *
	 * @return int Years, 0 = until a person deletes them.
	 */
	public static function years() {
		return self::valid( DFV_Settings::get( 'keep_years' ) );
	}

	/**
	 * Leads from before this moment are too old.
	 *
	 * @param int $years Years.
	 * @param int $at    Unix time to count back from.
	 * @return string GMT date and time.
	 */
	public static function limit( $years, $at ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( "-$years years", $at ) );
	}

	/**
	 * Once a day.
	 */
	public static function run() {
		$tests = DFV_Store::delete_older( gmdate( 'Y-m-d H:i:s', time() - DFV_Formtest::DAYS * DAY_IN_SECONDS ), self::PIECE, true );
		$leads = 0;
		$years = self::years();
		if ( $years && self::start() && self::start() <= time() ) {
			$leads = DFV_Store::delete_older( self::limit( $years, time() ), self::PIECE );
		}
		if ( $tests || $leads ) {
			$log   = self::log();
			$log[] = array(
				'time'  => time(),
				'leads' => $leads,
				'tests' => $tests,
			);
			update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_LINES ), false );
		}
	}

	/**
	 * What was deleted.
	 *
	 * @return array List of time, leads, tests. Oldest first.
	 */
	public static function log() {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Before the first deletion: how many leads will go, when, and what a person can do. On the dashboard, the Plugins
	 * screen and the screens of Form Vault, for those who can change the setting.
	 */
	public static function notice() {
		$start  = self::start();
		$years  = self::years();
		$screen = get_current_screen();
		if ( ! $years || $start <= time() || ! current_user_can( 'manage_options' ) || ! $screen || ! preg_match( '/^(dashboard|plugins)$|dfv-/', $screen->id ) ) {
			return;
		}
		$count = DFV_Store::count_older( self::limit( $years, $start ) );
		if ( ! $count ) {
			return;
		}
		$choices = self::choices();
		echo '<div class="notice notice-warning"><p><strong>Form Vault:</strong> ';
		echo esc_html(
			sprintf(
				/* translators: 1: time, for example 5 years, 2: date, 3: number of submissions. */
				__( 'leads older than %1$s will be deleted, starting on %2$s. On that day this is the number of submissions that are too old: %3$s. Until then nothing is deleted. You can export them, or choose another time.', 'form-vault' ),
				$choices[ $years ],
				DFV_Store::local_time( gmdate( 'Y-m-d H:i:s', $start ), 'Y-m-d' ),
				number_format_i18n( $count )
			)
		);
		echo '</p><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dfv_export_csv' ), 'dfv_list_action' ) ) . '">' . esc_html__( 'Export all submissions (CSV)', 'form-vault' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=dfv-settings&tab=data#dfv_keep_years' ) ) . '">' . esc_html__( 'Choose how long leads are kept', 'form-vault' ) . '</a></p></div>';
	}
}
