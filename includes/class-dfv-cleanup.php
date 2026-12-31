<?php
/**
 * Daily clean-up: form tests after 7 days, and old leads ONLY when a person has switched that on.
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class DFV_Cleanup
 */
class DFV_Cleanup {

	const HOOK = 'dfv_cleanup';

	/**
	 * Hooks. The timer repairs itself: a website that updates by itself never runs the activation.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * The choices for "Delete leads older than". 0 = never. Any other number does not count, so a broken setting never
	 * deletes a lead.
	 *
	 * @return array Days => label.
	 */
	public static function choices() {
		return array(
			0    => __( 'Never (keep all leads)', 'form-vault' ),
			183  => __( '6 months', 'form-vault' ),
			365  => __( '1 year', 'form-vault' ),
			730  => __( '2 years', 'form-vault' ),
			1095 => __( '3 years', 'form-vault' ),
			1826 => __( '5 years', 'form-vault' ),
			2557 => __( '7 years', 'form-vault' ),
		);
	}

	/**
	 * The saved choice, or 0 for everything that is not one of the choices.
	 *
	 * @param mixed $days Setting.
	 * @return int
	 */
	public static function valid( $days ) {
		return is_scalar( $days ) && ctype_digit( (string) $days ) && array_key_exists( (int) $days, self::choices() ) ? (int) $days : 0;
	}

	/**
	 * Once a day.
	 */
	public static function run() {
		DFV_Store::delete_older( DFV_Formtest::DAYS, true );
		$days = self::valid( DFV_Settings::get( 'delete_after_days' ) );
		if ( $days > 0 ) {
			DFV_Store::delete_older( $days );
		}
	}
}
