<?php
/**
 * Two copies of this plugin on one website.
 *
 * The plugin was called "Divi Form Vault" until 1.2.0, in the folder divi-form-vault. Websites with that folder keep
 * it, and get new versions for that folder, until a person moves them to the folder form-vault. While a website is
 * being moved, both folders are there. Then:
 *
 *   - the copy that WordPress loads first works, the other one stops at the top of its main file,
 *   - wp-admin says which copy can be switched off,
 *   - deleting one copy never deletes the leads as long as the other one is still there.
 *
 * This file is loaded by every copy, also by one that does not work. So it needs nothing else of the plugin.
 *
 * @package FormVault
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'DFV_Copies', false ) ) :

	/**
	 * Class DFV_Copies
	 */
	class DFV_Copies {

		/**
		 * Main file of the plugin today, and the one of the old folder.
		 */
		const MAIN = 'form-vault.php';
		const OLD  = 'divi-form-vault.php';

		/**
		 * Hooks. Safe to call once per copy.
		 */
		public static function init() {
			if ( has_action( 'pre_uninstall_plugin', array( __CLASS__, 'before_uninstall' ) ) ) {
				return;
			}
			add_action( 'pre_uninstall_plugin', array( __CLASS__, 'before_uninstall' ) );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}

		/**
		 * Every copy that is on the server, active or not.
		 *
		 * @param string $except Plugin file (folder/file.php) that does not count.
		 * @return string[] Plugin files.
		 */
		public static function installed( $except = '' ) {
			$out = array();
			foreach ( array( self::MAIN, self::OLD ) as $main ) {
				foreach ( (array) glob( WP_PLUGIN_DIR . '/*/' . $main ) as $path ) {
					$file = basename( dirname( $path ) ) . '/' . $main;
					if ( $file !== $except ) {
						$out[] = $file;
					}
				}
			}
			return $out;
		}

		/**
		 * Every copy that is switched on, for this site or for the network.
		 *
		 * @return string[] Plugin files.
		 */
		public static function active() {
			$active = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
			return array_values( array_unique( array_intersect( self::installed(), $active ) ) );
		}

		/**
		 * The copy that can be switched off: the old folder. With two new folders, the one that does not work now.
		 *
		 * @param string[] $active  Active copies.
		 * @param string   $working Plugin file of the copy that works.
		 * @return string Plugin file, empty when there is only one copy.
		 */
		public static function spare( array $active, $working ) {
			if ( count( $active ) < 2 ) {
				return '';
			}
			foreach ( $active as $file ) {
				if ( self::OLD === basename( $file ) ) {
					return $file;
				}
			}
			$idle = array_values( array_diff( $active, array( $working ) ) );
			return $idle[0];
		}

		/**
		 * Say in wp-admin that one copy is enough.
		 */
		public static function notice() {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$spare = self::spare( self::active(), defined( 'DFV_PLUGIN_BASENAME' ) ? DFV_PLUGIN_BASENAME : '' );
			if ( '' === $spare ) {
				return;
			}
			echo '<div class="notice notice-warning"><p><strong>Form Vault:</strong> ';
			printf(
				/* translators: %s: folder of the plugin. */
				esc_html__( 'this plugin is on your website twice, and one is enough. You can switch off the one in the folder %s and then delete it. The other one goes on with the work. Your leads and settings stay.', 'form-vault' ),
				'<code>' . esc_html( dirname( $spare ) ) . '</code>'
			);
			echo '</p></div>';
		}

		/**
		 * A plugin is about to be deleted.
		 *
		 * The uninstall file of 1.2.0 and older does not know about a second copy. With "Delete all data on uninstall"
		 * on, it would delete the leads that the other copy works with. For the rest of this request that setting
		 * reads as "off" when another copy stays.
		 *
		 * @param string $plugin Plugin file.
		 */
		public static function before_uninstall( $plugin ) {
			remove_filter( 'option_dfv_settings', array( __CLASS__, 'keep_leads' ), PHP_INT_MAX );
			$file = plugin_basename( $plugin );
			if ( in_array( basename( $file ), array( self::MAIN, self::OLD ), true ) && self::installed( $file ) ) {
				add_filter( 'option_dfv_settings', array( __CLASS__, 'keep_leads' ), PHP_INT_MAX );
			}
		}

		/**
		 * The settings, with "Delete all data on uninstall" off.
		 *
		 * @param mixed $settings Saved settings.
		 * @return mixed
		 */
		public static function keep_leads( $settings ) {
			if ( is_array( $settings ) ) {
				$settings['purge_on_uninstall'] = false;
			}
			return $settings;
		}
	}

endif;
