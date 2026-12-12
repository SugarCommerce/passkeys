<?php
/**
 * Passkeys named to the browser.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Options;

use SugarCommerce\Security\Base64Url;

/**
 * PublicKeyCredentialDescriptorJSON (WebAuthn section 5.8.3): a passkey's
 * ID and, when known, how to reach it.
 *
 * @since 1.0.0
 */
final class Descriptors {

	/**
	 * Descriptors for some passkeys.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array{id: string, transports?: string[]}> $passkeys IDs raw.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function from( array $passkeys ): array {
		return array_map(
			static function ( array $passkey ): array {
				$descriptor = array(
					'type' => 'public-key',
					'id'   => Base64Url::encode( $passkey['id'] ),
				);

				if ( ! empty( $passkey['transports'] ) ) {
					$descriptor['transports'] = array_values( $passkey['transports'] );
				}

				return $descriptor;
			},
			array_values( $passkeys )
		);
	}
}
