<?php
/**
 * The WordPress the engine calls, stubbed over globals a test can set and
 * read:
 *
 *  - $GLOBALS['ts_hooks']       callbacks by hook, run by apply_filters and do_action;
 *  - $GLOBALS['ts_actions']     every action fired, with its arguments;
 *  - $GLOBALS['ts_transients']  transients;
 *  - $GLOBALS['ts_meta']        user meta, by user and key;
 *  - $GLOBALS['ts_users']       WP_User by ID;
 *  - $GLOBALS['ts_current']     the signed-in user's ID;
 *  - $GLOBALS['ts_session']     the current session token's information (`login` time);
 *  - $GLOBALS['ts_cookie']      what wp_set_auth_cookie was last handed.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

/**
 * Forget everything a test may have left behind.
 *
 * @return void
 */
function ts_reset(): void {
	$GLOBALS['ts_hooks']      = array();
	$GLOBALS['ts_actions']    = array();
	$GLOBALS['ts_transients'] = array();
	$GLOBALS['ts_meta']       = array();
	$GLOBALS['ts_users']      = array();
	$GLOBALS['ts_current']    = 0;
	$GLOBALS['ts_session']    = array();
	$GLOBALS['ts_cookie']     = null;
	$GLOBALS['ts_policy']     = array();
	$GLOBALS['ts_multisite']  = false;
}

/**
 * Add an account and, optionally, sign it in now.
 *
 * @param int  $id        The ID.
 * @param bool $signed_in Sign it in, with a session started this second.
 *
 * @return WP_User
 */
function ts_user( int $id, bool $signed_in = false ): WP_User {
	$user                       = new WP_User( $id, 'user' . $id, 'User ' . $id );
	$GLOBALS['ts_users'][ $id ] = $user;

	if ( $signed_in ) {
		$GLOBALS['ts_current'] = $id;
		$GLOBALS['ts_session'] = array( 'login' => time() );
	}

	return $user;
}

/**
 * The actions fired with a name.
 *
 * @param string $hook The hook.
 *
 * @return array<int, array<int, mixed>> Each firing's arguments.
 */
function ts_fired( string $hook ): array {
	return array_values(
		array_map(
			static fn( array $fired ): array => $fired[1],
			array_filter( $GLOBALS['ts_actions'], static fn( array $fired ): bool => $fired[0] === $hook )
		)
	);
}

ts_reset();

class WP_Error {
	public array $errors     = array();
	public array $error_data = array();

	/**
	 * An error, as core's WP_Error holds one.
	 *
	 * @param string $code    The code.
	 * @param string $message The sentence.
	 * @param mixed  $data    Anything with it.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		if ( '' !== $code ) {
			$this->errors[ $code ][] = $message;

			if ( '' !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}
	}

	/**
	 * The code.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return array_key_first( $this->errors ) ?? '';
	}

	/**
	 * The sentence.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->errors[ $this->get_error_code() ][0] ?? '';
	}

	/**
	 * What came with it.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->error_data[ $this->get_error_code() ] ?? null;
	}
}

class WP_User {
	/**
	 * Core's standing for the account: 0 unless something has marked it.
	 *
	 * @var int
	 */
	public int $user_status = 0;

	public function __construct( public int $ID = 0, public string $user_login = '', public string $display_name = '' ) {}
}

class WP_Session_Tokens {
	public static function get_instance( $user_id ) {
		return new self();
	}

	/**
	 * A session by its token.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get( $token ) {
		return '' === $token || array() === $GLOBALS['ts_session'] ? null : $GLOBALS['ts_session'];
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['ts_hooks'][ $hook ][] = $callback;

	return true;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}

function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['ts_hooks'][ $hook ] ?? array() as $i => $added ) {
		if ( $added === $callback ) {
			unset( $GLOBALS['ts_hooks'][ $hook ][ $i ] );

			return true;
		}
	}

	return false;
}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['ts_hooks'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}

	return $value;
}

function do_action( $hook, ...$args ) {
	$GLOBALS['ts_actions'][] = array( $hook, $args );

	foreach ( $GLOBALS['ts_hooks'][ $hook ] ?? array() as $callback ) {
		$callback( ...$args );
	}
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
}

function wp_specialchars_decode( $text, $quotes = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $text, $quotes );
}

function home_url( $path = '' ) {
	return 'https://example.com' . $path;
}

function site_url( $path = '' ) {
	return 'https://example.com' . $path;
}

function is_multisite() {
	return $GLOBALS['ts_multisite'];
}

function wp_authenticate_spam_check( $user ) {
	return $user;
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function get_bloginfo( $show = '' ) {
	return 'Example';
}

function is_ssl() {
	return true;
}

function set_transient( $name, $value, $expiration = 0 ) {
	$GLOBALS['ts_transients'][ $name ] = $value;

	return true;
}

function get_transient( $name ) {
	return $GLOBALS['ts_transients'][ $name ] ?? false;
}

function delete_transient( $name ) {
	$had = array_key_exists( $name, $GLOBALS['ts_transients'] );

	unset( $GLOBALS['ts_transients'][ $name ] );

	return $had;
}

function get_user_meta( $id, $key, $single = false ) {
	// As core lets a filter answer first: how a test stands in for a cache gone stale.
	$short = apply_filters( 'get_user_metadata', null, $id, $key, $single );

	if ( null !== $short ) {
		return $short;
	}

	$values = $GLOBALS['ts_meta'][ $id ][ $key ] ?? array();

	return $single ? ( $values[0] ?? '' ) : $values;
}
function add_user_meta( $id, $key, $value, $unique = false ) {
	if ( $unique && array() !== ( $GLOBALS['ts_meta'][ $id ][ $key ] ?? array() ) ) {
		return false;
	}

	$GLOBALS['ts_meta'][ $id ][ $key ][] = $value;

	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	return true;
}
function update_user_meta( $id, $key, $value ) {
	$GLOBALS['ts_meta'][ $id ][ $key ] = array( $value );

	return true;
}
function delete_user_meta( $id, $key, $value = '' ) {
	$values = $GLOBALS['ts_meta'][ $id ][ $key ] ?? array();
	$kept   = '' === $value ? array() : array_values( array_filter( $values, fn( $v ) => $v !== $value ) );

	$GLOBALS['ts_meta'][ $id ][ $key ] = $kept;

	return count( $kept ) < count( $values );
}
function wp_hash_password( $password ) {
	return password_hash( $password, PASSWORD_BCRYPT, array( 'cost' => 4 ) );
}
function wp_check_password( $password, $hash, $user_id = '' ) {
	return password_verify( $password, $hash );
}

function get_userdata( $id ) {
	return $GLOBALS['ts_users'][ $id ] ?? false;
}

// An account's email address is its login at example.com.
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['ts_users'] as $user ) {
		if ( 'email' === $field && $user->user_login . '@example.com' === $value ) {
			return $user;
		}
	}

	return false;
}

function did_action( $hook ) {
	return count( ts_fired( $hook ) );
}

function get_option( $name, $default_value = false ) {
	return array(
		'date_format' => 'Y-m-d',
		'time_format' => 'H:i',
	)[ $name ] ?? $default_value;
}

// UTC, as a site with no time zone set.
function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, $timestamp ?? time() );
}

function esc_html__( $text, $domain = 'default' ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function wp_kses_post( $text ) {
	return (string) $text;
}

function wp_add_privacy_policy_content( $plugin, $text ) {
	$GLOBALS['ts_policy'][ $plugin ] = $text;
}

function get_current_user_id() {
	return $GLOBALS['ts_current'];
}

function wp_get_session_token() {
	return 0 === $GLOBALS['ts_current'] ? '' : 'token-' . $GLOBALS['ts_current'];
}

function wp_set_current_user( $id ) {
	$GLOBALS['ts_current'] = $id;
}

function wp_set_auth_cookie( $user_id, $remember = false, $secure = '' ) {
	$GLOBALS['ts_cookie'] = array(
		'user'     => $user_id,
		'remember' => $remember,
		'session'  => apply_filters( 'attach_session_information', array(), $user_id ),
	);
}

/**
 * Core's parse_url() wrapper.
 *
 * @param string $url       The address.
 * @param int    $component A PHP_URL_* constant, or -1 for every part.
 *
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- the stub for it.
}
