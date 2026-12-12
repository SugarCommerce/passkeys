<?php
/**
 * The Two Factor plugin's provider base, as far as the passkey provider
 * leans on it: built once per class, with no arguments.
 *
 * Loaded only by the Two Factor tests, so the rest run as if the plugin
 * were not installed.
 *
 * @package SugarCommerce\Passkeys\Tests
 */

declare( strict_types=1 );

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Squiz.Classes.ClassFileName, Generic.Classes.OpeningBraceSameLine

if ( ! class_exists( 'Two_Factor_Provider' ) ) {
	/**
	 * Two Factor's abstract provider, trimmed.
	 */
	abstract class Two_Factor_Provider {

		/**
		 * One instance per provider class.
		 *
		 * @return static
		 */
		public static function get_instance() {
			static $instances = array();

			return $instances[ static::class ] ??= new static();
		}

		/**
		 * Built by get_instance() only.
		 */
		protected function __construct() {}
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * WordPress's unslash.
	 *
	 * @param mixed $value Slashed.
	 *
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
