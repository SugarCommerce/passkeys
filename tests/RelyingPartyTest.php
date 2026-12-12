<?php
/**
 * The relying party, options and provider names.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Passkeys\Options\CreationOptions;
use SugarCommerce\Passkeys\Options\RequestOptions;
use SugarCommerce\Passkeys\Providers;
use SugarCommerce\Passkeys\RelyingParty;
use SugarCommerce\Security\Base64Url;

/**
 * The site is set up once, correctly, or not at all.
 */
final class RelyingPartyTest extends TestCase {

	/**
	 * From URL takes the host and origin.
	 *
	 * @return void
	 */
	public function test_from_url_takes_the_host_and_origin(): void {
		$site = RelyingParty::from_url( 'https://Shop.Example.com/store/', 'Shop' );

		$this->assertSame( 'shop.example.com', $site->id );
		$this->assertSame( array( 'https://shop.example.com' ), $site->origins );
		$this->assertSame( hash( 'sha256', 'shop.example.com', true ), $site->id_hash() );
	}

	/**
	 * A site at `www.` and its bare domain are one ID, the bare one, so a
	 * passkey outlives the site adding or dropping the `www`.
	 *
	 * @return void
	 */
	public function test_for_site_drops_the_www_from_the_id(): void {
		$site = RelyingParty::for_site( array( 'https://www.example.com/wp', 'https://www.example.com' ), 'Ex' );

		$this->assertSame( 'example.com', $site->id );
		$this->assertSame( array( 'https://www.example.com' ), $site->origins );

		// Nothing to stand on without it: the host stays whole.
		$this->assertSame( 'www.com', RelyingParty::for_site( array( 'https://www.com' ), 'Ex' )->id );
	}

	/**
	 * A login page on another host of the same domain shares its passkeys:
	 * the ID is the domain both are on, and both origins are allowed.
	 *
	 * @return void
	 */
	public function test_for_site_spans_the_login_and_the_front(): void {
		$site = RelyingParty::for_site( array( 'https://wp.example.com/', 'https://example.com/' ), 'Ex' );

		$this->assertSame( 'example.com', $site->id );
		$this->assertSame( array( 'https://wp.example.com', 'https://example.com' ), $site->origins );

		$other = RelyingParty::for_site( array( 'https://example.com', 'https://www.example.com' ), 'Ex' );

		$this->assertSame( 'example.com', $other->id );
		$this->assertTrue( $other->allows( 'https://www.example.com' ) );
	}

	/**
	 * Addresses with nothing in common cannot share passkeys: the first,
	 * where the site signs in, decides, and the other is left out.
	 *
	 * @return void
	 */
	public function test_for_site_keeps_the_first_of_unrelated_addresses(): void {
		$site = RelyingParty::for_site( array( 'https://admin.example.net', 'https://example.com' ), 'Ex' );

		$this->assertSame( 'admin.example.net', $site->id );
		$this->assertSame( array( 'https://admin.example.net' ), $site->origins );
		$this->assertFalse( $site->allows( 'https://example.com' ) );
	}

	/**
	 * A network's domain is the ID for a site on it, and not for a site on
	 * a domain of its own.
	 *
	 * @return void
	 */
	public function test_for_site_takes_a_parent_every_address_is_on(): void {
		$sub = RelyingParty::for_site( array( 'https://shop.example.com' ), 'Ex', 'www.example.com' );

		$this->assertSame( 'example.com', $sub->id );
		$this->assertSame( array( 'https://shop.example.com' ), $sub->origins );

		$mapped = RelyingParty::for_site( array( 'https://other.net' ), 'Ex', 'example.com' );

		$this->assertSame( 'other.net', $mapped->id );

		// A look-alike is not on the parent.
		$this->assertSame( 'notexample.com', RelyingParty::for_site( array( 'https://notexample.com' ), 'Ex', 'example.com' )->id );
	}

	/**
	 * An IP address cannot be an ID: browsers refuse one.
	 *
	 * @return void
	 */
	public function test_an_ip_address_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		RelyingParty::for_site( array( 'https://192.168.1.20' ), 'Ex' );
	}

	/**
	 * An international name is its ASCII form, as a browser's origin has it.
	 *
	 * @return void
	 */
	public function test_an_international_host_is_ascii(): void {
		if ( ! function_exists( 'idn_to_ascii' ) ) {
			$this->markTestSkipped( 'Needs the intl extension.' );
		}

		$site = RelyingParty::for_site( array( 'https://bücher.example' ), 'Ex' );

		$this->assertSame( 'xn--bcher-kva.example', $site->id );
		$this->assertTrue( $site->allows( 'https://xn--bcher-kva.example' ) );
	}

	/**
	 * A non default port is part of the origin.
	 *
	 * @return void
	 */
	public function test_a_non_default_port_is_part_of_the_origin(): void {
		$site = new RelyingParty( 'example.com', 'Ex', array( 'https://example.com:8443/', 'https://example.com:443' ) );

		$this->assertSame( array( 'https://example.com:8443', 'https://example.com' ), $site->origins );
		$this->assertTrue( $site->allows( 'https://example.com:8443' ) );
		$this->assertFalse( $site->allows( 'https://example.com:8444' ) );
	}

	/**
	 * Subdomains may share the parent ID.
	 *
	 * @return void
	 */
	public function test_subdomains_may_share_the_parent_id(): void {
		$site = new RelyingParty( 'example.com', 'Ex', array( 'https://example.com', 'https://shop.example.com' ) );

		$this->assertTrue( $site->allows( 'https://shop.example.com' ) );
	}

	/**
	 * Localhost may be HTTP.
	 *
	 * @return void
	 */
	public function test_localhost_may_be_http(): void {
		$this->assertSame( array( 'http://localhost:8080' ), ( new RelyingParty( 'localhost', 'Dev', array( 'http://localhost:8080' ) ) )->origins );
	}

	/**
	 * Plain HTTP is refused.
	 *
	 * @return void
	 */
	public function test_plain_http_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		new RelyingParty( 'example.com', 'Ex', array( 'http://example.com' ) );
	}

	/**
	 * An origin off the ID is refused.
	 *
	 * @return void
	 */
	public function test_an_origin_off_the_id_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );

		new RelyingParty( 'example.com', 'Ex', array( 'https://notexample.com' ) );
	}

	/**
	 * Creation options ask for a verified discoverable passkey.
	 *
	 * @return void
	 */
	public function test_creation_options_ask_for_a_verified_discoverable_passkey(): void {
		$site    = new RelyingParty( 'example.com', 'Ex', array( 'https://example.com' ) );
		$options = CreationOptions::build( $site, str_repeat( 'c', 32 ), str_repeat( 'h', 64 ), 'jo', 'Jo', array(
			array(
				'id' => 'abc',
				'transports' => array( 'usb' ),
			),
		) );

		$this->assertSame( 'example.com', $options['rp']['id'] );
		$this->assertSame( Base64Url::encode( str_repeat( 'h', 64 ) ), $options['user']['id'] );
		$this->assertSame( array( -8, -7, -257 ), array_column( $options['pubKeyCredParams'], 'alg' ) );
		$this->assertSame( 'required', $options['authenticatorSelection']['residentKey'] );
		$this->assertSame( 'required', $options['authenticatorSelection']['userVerification'] );
		$this->assertSame( 'none', $options['attestation'] );
		$this->assertSame(
			array(
				array(
					'type'       => 'public-key',
					'id'         => Base64Url::encode( 'abc' ),
					'transports' => array( 'usb' ),
				),
			),
			$options['excludeCredentials']
		);
	}

	/**
	 * Request options default to any passkey verified.
	 *
	 * @return void
	 */
	public function test_request_options_default_to_any_passkey_verified(): void {
		$site    = new RelyingParty( 'example.com', 'Ex', array( 'https://example.com' ) );
		$options = RequestOptions::build( $site, str_repeat( 'c', 32 ) );

		$this->assertSame( array(), $options['allowCredentials'] );
		$this->assertSame( 'required', $options['userVerification'] );
		$this->assertSame( 'example.com', $options['rpId'] );
	}

	/**
	 * Providers are named from the list.
	 *
	 * @return void
	 */
	public function test_providers_are_named_from_the_list(): void {
		$this->assertSame( 'Apple Passwords', Providers::name( 'FBFC3007-154E-4ECC-8C0B-6E020557D7BD' ) );
		$this->assertSame( '', Providers::name( '00000000-0000-0000-0000-000000000000' ) );

		// A security key's AAGUID is blanked without attestation: how it connects still says what it is.
		$this->assertSame( 'Security key', Providers::describe( '', array( 'usb', 'nfc' ), false ) );
		$this->assertSame( 'Apple Passwords', Providers::describe( 'fbfc3007-154e-4ecc-8c0b-6e020557d7bd', array( 'internal', 'hybrid' ), true ) );
		$this->assertSame( '', Providers::describe( '', array( 'usb' ), true ), 'One that syncs is not a key on a keyring.' );
		$this->assertSame( '', Providers::describe( '', array( 'internal' ), false ), 'A device\'s own is not a key either.' );
	}
}
