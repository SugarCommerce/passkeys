<?php
/**
 * The site passkeys are made for.
 *
 * @package   SugarCommerce\Passkeys
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys;

use InvalidArgumentException;

/**
 * The relying party: the site's ID (its domain), a name to show, and the
 * exact origins a passkey may be used from.
 *
 * A passkey is scoped to the ID, and a browser will only use it on a page
 * whose host is the ID or under it -- so the ID is checked against every
 * origin here, once, rather than discovered on a sign-in that can never
 * work. Origins must be HTTPS; `http://localhost` is the one exception,
 * as it is in browsers.
 *
 *     $site = RelyingParty::from_url( home_url(), get_bloginfo( 'name' ) );
 *
 * @since 1.0.0
 */
final readonly class RelyingParty {

	/**
	 * The origins, normalised.
	 *
	 * @var string[]
	 */
	public array $origins;

	/**
	 * Make one.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $id      The domain, e.g. `example.com`.
	 * @param string   $name    What a passkey prompt calls the site.
	 * @param string[] $origins e.g. `[ 'https://example.com', 'https://shop.example.com' ]`.
	 *
	 * @throws InvalidArgumentException When an origin is not one a passkey for the ID can work on.
	 */
	public function __construct( public string $id, public string $name, array $origins ) {
		if ( '' === $id || strtolower( $id ) !== $id || str_contains( $id, ':' ) || str_contains( $id, '/' ) ) {
			throw new InvalidArgumentException( esc_html( "Relying party ID must be a lowercase domain: {$id}" ) );
		}

		if ( array() === $origins ) {
			throw new InvalidArgumentException( 'A relying party needs at least one origin.' );
		}

		$this->origins = array_values( array_unique( array_map( fn( string $origin ): string => $this->origin( $origin ), $origins ) ) );
	}

	/**
	 * The relying party for a site address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url  e.g. `https://example.com/shop`.
	 * @param string $name What a prompt calls the site.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When it has no host.
	 */
	public static function from_url( string $url, string $name ): self {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			throw new InvalidArgumentException( esc_html( "Not a site address: {$url}" ) );
		}

		return new self( strtolower( $host ), $name, array( $url ) );
	}

	/**
	 * Whether an origin is one of this site's.
	 *
	 * @since 1.0.0
	 *
	 * @param string $origin As clientDataJSON gives it.
	 *
	 * @return bool
	 */
	public function allows( string $origin ): bool {
		return in_array( $origin, $this->origins, true );
	}

	/**
	 * SHA-256 of the ID, as authenticator data carries it.
	 *
	 * @since 1.0.0
	 *
	 * @return string 32 bytes.
	 */
	public function id_hash(): string {
		return hash( 'sha256', $this->id, true );
	}

	/**
	 * An address as the origin a browser reports: scheme, host, and a
	 * port only when it is not the default.
	 *
	 * @param string $url An origin or any address on it.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When a passkey for this ID cannot work there.
	 */
	private function origin( string $url ): string {
		$parts  = (array) wp_parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		$port   = $parts['port'] ?? null;

		if ( 'https' !== $scheme && ! ( 'http' === $scheme && 'localhost' === $host ) ) {
			throw new InvalidArgumentException( esc_html( "Passkeys need HTTPS: {$url}" ) );
		}

		if ( $host !== $this->id && ! str_ends_with( $host, '.' . $this->id ) ) {
			throw new InvalidArgumentException( esc_html( "{$url} is not on {$this->id}" ) );
		}

		$default = 'https' === $scheme ? 443 : 80;

		return $scheme . '://' . $host . ( null !== $port && $default !== $port ? ':' . $port : '' );
	}
}
