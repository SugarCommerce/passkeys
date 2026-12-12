<?php
/**
 * PHPUnit bootstrap.
 *
 * A library, not a plugin. The verifier needs no WordPress; the few core
 * functions it calls for messages are stubbed here.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

function __( $text, $domain = 'default' ) {
	return $text;
}
