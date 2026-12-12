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
 * as it is in browsers. An IP address is never an ID: browsers refuse one.
 *
 *     $site = RelyingParty::for_site( array( site_url(), home_url() ), get_bloginfo( 'name' ) );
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
		$host = self::host( $url );

		if ( '' === $host ) {
			throw new InvalidArgumentException( esc_html( "Not a site address: {$url}" ) );
		}

		return new self( $host, $name, array( $url ) );
	}

	/**
	 * The relying party for a site reached at several addresses: where it
	 * signs in and where it is read, say (`site_url()` and `home_url()`).
	 *
	 * The ID is the domain every address is on, without a leading `www.`:
	 * `www.example.com` and `example.com` share `example.com`, so a passkey
	 * outlives the site adding or dropping the `www`, and a login page on
	 * `wp.example.com` can use the passkeys of `example.com`. `$parent`
	 * offers a wider domain still -- a network's, for its sub-domain sites
	 * -- and is taken when every address is on it.
	 *
	 * Addresses with nothing in common cannot share passkeys: the first
	 * address decides, and the others are left out.
	 *
	 * What the wider ID costs: a browser will offer the site's passkeys at
	 * any address on that domain -- a sister site on another sub-domain,
	 * say. Nothing made there signs in here: the origin is checked exactly
	 * (allows()). A network's domain is taken for its sub-domain sites
	 * because WordPress already shares a sign-in across them: a passkey is
	 * good where the session it makes is. A site sharing its domain with
	 * addresses it does not trust names its own relying party instead, as
	 * does the rare one whose domain behind the `www.` is a public suffix
	 * (`www.gov.uk`), which browsers refuse as an ID.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $urls   The site's addresses, the one it signs in at first.
	 * @param string   $name   What a prompt calls the site.
	 * @param string   $parent A domain to prefer when every address is on it, e.g. a network's.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When no address has a host.
	 */
	public static function for_site( array $urls, string $name, string $parent = '' ): self {
		$hosts = array();

		foreach ( $urls as $url ) {
			$host = self::host( (string) $url );

			if ( '' !== $host ) {
				$hosts[ (string) $url ] = $host;
			}
		}

		if ( array() === $hosts ) {
			throw new InvalidArgumentException( 'A relying party needs a site address.' );
		}

		$id = self::bare( (string) reset( $hosts ) );

		foreach ( array_merge( array( self::bare( strtolower( $parent ) ) ), array_map( array( self::class, 'bare' ), array_values( $hosts ) ) ) as $domain ) {
			if ( '' !== $domain && array() === array_filter( $hosts, static fn( string $host ): bool => ! self::on( $host, $domain ) ) ) {
				$id = $domain;

				break;
			}
		}

		return new self( $id, $name, array_keys( array_filter( $hosts, static fn( string $host ): bool => self::on( $host, $id ) ) ) );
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
		$host   = self::host( $url );
		$port   = $parts['port'] ?? null;

		if ( 'https' !== $scheme && ! ( 'http' === $scheme && 'localhost' === $host ) ) {
			throw new InvalidArgumentException( esc_html( "Passkeys need HTTPS: {$url}" ) );
		}

		if ( false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			throw new InvalidArgumentException( esc_html( "Passkeys need a domain name, not an IP address: {$url}" ) );
		}

		if ( ! self::on( $host, $this->id ) ) {
			throw new InvalidArgumentException( esc_html( "{$url} is not on {$this->id}" ) );
		}

		$default = 'https' === $scheme ? 443 : 80;

		return $scheme . '://' . $host . ( null !== $port && $default !== $port ? ':' . $port : '' );
	}

	/**
	 * An address's host as a browser reports it: lowercase, and an
	 * international name in its ASCII form (`xn--`), which is what a
	 * browser puts in an origin and checks an ID against.
	 *
	 * @param string $url An address.
	 *
	 * @return string '' when it has none.
	 */
	private static function host( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';

		if ( '' === $host || 1 !== preg_match( '/[^\x20-\x7e]/', $host ) ) {
			return $host;
		}

		$ascii = function_exists( 'idn_to_ascii' ) ? idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ) : false;

		return is_string( $ascii ) && '' !== $ascii ? strtolower( $ascii ) : $host;
	}

	/**
	 * Whether a host is a domain, or under it.
	 *
	 * @param string $host   e.g. `shop.example.com`.
	 * @param string $domain e.g. `example.com`.
	 *
	 * @return bool
	 */
	private static function on( string $host, string $domain ): bool {
		return $host === $domain || str_ends_with( $host, '.' . $domain );
	}

	/**
	 * A host without its leading `www.`, where a domain is left to stand
	 * on: `www.example.com` is `example.com`, `www.com` stays.
	 *
	 * @param string $host A host.
	 *
	 * @return string
	 */
	private static function bare( string $host ): string {
		$rest = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;

		return str_contains( $rest, '.' ) ? $rest : $host;
	}
}
