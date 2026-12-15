<?php
/**
 * How an owner engine says no.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Traits\Owners;

use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Reason;
use WP_Error;

/**
 * The refusals of Owners\Engine: each a WP_Error coded
 * `{context}_passkey_{reason}` with an HTTP status, and told to
 * `{context}_{type}_passkey_failed`.
 *
 * @since 1.1.0
 */
trait Refusing {

	/**
	 * A refusal.
	 *
	 * @param string $reason  The code's last part.
	 * @param string $message For the person.
	 * @param int    $status  HTTP status.
	 *
	 * @return WP_Error
	 */
	private function error( string $reason, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $this->context . '_passkey_' . $reason, $message, array( 'status' => $status ) );
	}

	/**
	 * A failed verification as a refusal, told to `_passkey_failed`.
	 *
	 * @param Failure $failure The failure.
	 *
	 * @return WP_Error
	 */
	private function refuse( Failure $failure ): WP_Error {
		$status = in_array( $failure->reason, array( Reason::Malformed, Reason::UnsupportedAlgorithm ), true ) ? 400 : 403;
		$error  = $this->error( $failure->reason->value, $failure->reason->message(), $status );

		do_action( $this->hook( 'failed' ), $error, $failure );

		return $error;
	}

	/**
	 * A refusal of our own, told to `_passkey_failed` too.
	 *
	 * @param WP_Error $error The refusal.
	 *
	 * @return WP_Error
	 */
	private function refused( WP_Error $error ): WP_Error {
		do_action( $this->hook( 'failed' ), $error, null );

		return $error;
	}

	/**
	 * The refusal for a challenge never issued, spent, or run out.
	 *
	 * @return WP_Error
	 */
	private function expired(): WP_Error {
		return $this->error( Reason::WrongChallenge->value, __( 'That took too long. Please try again.', 'sugarcommerce' ), 403 );
	}

	/**
	 * The refusal when passkeys cannot work here, or null.
	 *
	 * @return WP_Error|null
	 */
	private function unavailable(): ?WP_Error {
		return $this->available() ? null : $this->error( 'insecure', __( 'Passkeys need this site to use HTTPS.', 'sugarcommerce' ), 503 );
	}

	/**
	 * Ask the plugin's limit whether to go on, once passkeys can work here.
	 *
	 * @param string $action `options` or `sign_in`.
	 *
	 * @return WP_Error|null
	 */
	private function limited( string $action ): ?WP_Error {
		$unavailable = $this->unavailable();

		if ( null !== $unavailable ) {
			return $unavailable;
		}

		$limit   = $this->settings['limit'] ?? null;
		$refusal = is_callable( $limit ) ? $limit( $action ) : null;

		return $refusal instanceof WP_Error ? $refusal : null;
	}
}
