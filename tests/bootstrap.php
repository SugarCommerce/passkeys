<?php
/**
 * PHPUnit bootstrap.
 *
 * A library, not a plugin. The verifier needs no WordPress; the engine's
 * calls into core are stubbed in Support/wordpress.php.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/wordpress.php';

function __( $text, $domain = 'default' ) {
	return $text;
}
