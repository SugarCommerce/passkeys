<?php
/**
 * A software authenticator.
 *
 * @package SugarCommerce\Passkeys
 */

declare( strict_types=1 );

namespace SugarCommerce\Passkeys\Tests\Support;

use SugarCommerce\Passkeys\Cose\Algorithm;
use SugarCommerce\Passkeys\Encoding\ByteString;
use SugarCommerce\Passkeys\Models\StoredPasskey;
use SugarCommerce\Passkeys\Protocol\AuthenticatorData;
use SugarCommerce\Security\Base64Url;

/**
 * A passkey made in software, built from the specification rather than
 * from any library: a real key pair of the chosen algorithm, real CBOR,
 * real signatures. Each call returns the JSON a browser would post, as an
 * array, so a test can change any part of it before verifying.
 *
 *     $device = new Authenticator( Algorithm::EdDSA );
 *     $posted = $device->register( 'example.com', 'https://example.com', $challenge, $handle );
 *     $posted = $device->sign_in( 'example.com', 'https://example.com', $challenge );
 *
 * Options, all overridable per call through `$tamper`:
 *
 *  - `flags`       the flag byte (USER_PRESENT|USER_VERIFIED by default, plus BE/BS when syncing);
 *  - `client`      fields merged into clientDataJSON (`type`, `origin`, `crossOrigin`...);
 *  - `rp_id`       the RP ID hashed into authenticator data;
 *  - `count`       the signature counter;
 *  - `cose`        a COSE map to send in place of the real key;
 *  - `fmt`         the attestation format; `attStmt` its statement;
 *  - `user_handle` the handle returned on sign-in ('' for none);
 *  - `credential`  the credential ID the authenticator attests (and the browser reports);
 *  - `id`          the credential ID the browser reports.
 *
 * Tests only.
 */
final class Authenticator {

	/** An AAGUID of our own, so a test can tell it was carried through. */
	public const string AAGUID = '0123abcd-4567-89ef-0123-456789abcdef';

	/** The credential ID. */
	public readonly string $id;

	/** The private key: an OpenSSL key, or the Ed25519 secret key. */
	private mixed $private;

	/** The public key, as a COSE map. */
	private array $cose;

	/** The counter, raised on each sign-in when counting. */
	private int $count;

	/** The user handle it was registered with. */
	private string $handle = '';

	/**
	 * Make one.
	 *
	 * @param Algorithm $algorithm What it signs with.
	 * @param bool      $syncs     Whether it is a synced passkey (BE and BS set).
	 * @param bool      $counts    Whether it keeps a counter (security keys do; synced passkeys do not).
	 */
	public function __construct(
		public readonly Algorithm $algorithm = Algorithm::ES256,
		public readonly bool $syncs = false,
		public readonly bool $counts = false,
	) {
		$this->id    = random_bytes( 16 );
		$this->count = 0;

		match ( $algorithm ) {
			Algorithm::ES256 => $this->make_p256(),
			Algorithm::EdDSA => $this->make_ed25519(),
			Algorithm::RS256 => $this->make_rsa(),
		};
	}

	/**
	 * Register: what `navigator.credentials.create()` resolves to, as JSON.
	 *
	 * @param string               $rp_id     The site's ID.
	 * @param string               $origin    The page's origin.
	 * @param string               $challenge The challenge, raw.
	 * @param string               $handle    The user handle, raw.
	 * @param array<string, mixed> $tamper    Overrides; see the class.
	 *
	 * @return array<string, mixed>
	 */
	public function register( string $rp_id, string $origin, string $challenge, string $handle, array $tamper = array() ): array {
		$this->handle = $handle;

		$client = $this->client( 'webauthn.create', $origin, $challenge, $tamper );
		$cose   = CborWriter::encode( $tamper['cose'] ?? $this->cose );

		$attested = hex2bin( str_replace( '-', '', self::AAGUID ) )
			. pack( 'n', strlen( $tamper['credential'] ?? $this->id ) ) . ( $tamper['credential'] ?? $this->id )
			. $cose;

		$data = $this->authenticator_data( $rp_id, $tamper, AuthenticatorData::ATTESTED_DATA ) . $attested;

		$object = CborWriter::encode(
			array(
				'fmt'      => $tamper['fmt'] ?? 'none',
				'attStmt'  => $tamper['attStmt'] ?? array(),
				'authData' => new ByteString( $data ),
			)
		);

		return $this->credential(
			$tamper,
			array(
				'clientDataJSON'    => Base64Url::encode( $client ),
				'attestationObject' => Base64Url::encode( $object ),
				'transports'        => array( 'internal', 'hybrid' ),
			)
		);
	}

	/**
	 * Sign in: what `navigator.credentials.get()` resolves to, as JSON.
	 *
	 * @param string               $rp_id     The site's ID.
	 * @param string               $origin    The page's origin.
	 * @param string               $challenge The challenge, raw.
	 * @param array<string, mixed> $tamper    Overrides; see the class.
	 *
	 * @return array<string, mixed>
	 */
	public function sign_in( string $rp_id, string $origin, string $challenge, array $tamper = array() ): array {
		if ( $this->counts ) {
			++$this->count;
		}

		$client = $this->client( 'webauthn.get', $origin, $challenge, $tamper );
		$data   = $this->authenticator_data( $rp_id, $tamper );
		$signed = $this->sign( $data . hash( 'sha256', $client, true ) );
		$handle = $tamper['user_handle'] ?? $this->handle;

		return $this->credential(
			$tamper,
			array(
				'clientDataJSON'    => Base64Url::encode( $client ),
				'authenticatorData' => Base64Url::encode( $data ),
				'signature'         => Base64Url::encode( $signed ),
				'userHandle'        => '' === $handle ? null : Base64Url::encode( $handle ),
			)
		);
	}

	/**
	 * The passkey as a site would have stored it after registration.
	 *
	 * @param int $count The counter last seen.
	 *
	 * @return StoredPasskey
	 */
	public function stored( int $count = 0 ): StoredPasskey {
		return new StoredPasskey( $this->id, CborWriter::encode( $this->cose ), $count, $this->syncs, $this->handle );
	}

	/**
	 * The COSE map of its public key, for a test to alter.
	 *
	 * @return array<int, mixed>
	 */
	public function cose(): array {
		return $this->cose;
	}

	/**
	 * Sign some bytes the way this authenticator does.
	 *
	 * @param string $data What to sign.
	 *
	 * @return string DER for ES256, raw for the others.
	 */
	public function sign( string $data ): string {
		if ( Algorithm::EdDSA === $this->algorithm ) {
			return sodium_crypto_sign_detached( $data, $this->private );
		}

		openssl_sign( $data, $signature, $this->private, OPENSSL_ALGO_SHA256 );

		return $signature;
	}

	/**
	 * clientDataJSON, as a browser writes it.
	 *
	 * @param string               $type      The ceremony.
	 * @param string               $origin    The page's origin.
	 * @param string               $challenge The challenge, raw.
	 * @param array<string, mixed> $tamper    Overrides.
	 *
	 * @return string
	 */
	private function client( string $type, string $origin, string $challenge, array $tamper ): string {
		$fields = array(
			'type'        => $type,
			'challenge'   => Base64Url::encode( $challenge ),
			'origin'      => $origin,
			'crossOrigin' => false,
		);

		return (string) json_encode( array_merge( $fields, $tamper['client'] ?? array() ), JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Authenticator data up to the counter.
	 *
	 * @param string               $rp_id  The site's ID.
	 * @param array<string, mixed> $tamper Overrides.
	 * @param int                  $extra  Flags to add, e.g. AT.
	 *
	 * @return string
	 */
	private function authenticator_data( string $rp_id, array $tamper, int $extra = 0 ): string {
		$flags = AuthenticatorData::USER_PRESENT | AuthenticatorData::USER_VERIFIED;

		if ( $this->syncs ) {
			$flags |= AuthenticatorData::BACKUP_ELIGIBLE | AuthenticatorData::BACKED_UP;
		}

		$flags = ( $tamper['flags'] ?? $flags ) | $extra;

		return hash( 'sha256', $tamper['rp_id'] ?? $rp_id, true ) . chr( $flags ) . pack( 'N', $tamper['count'] ?? $this->count );
	}

	/**
	 * The posted credential.
	 *
	 * @param array<string, mixed> $tamper   Overrides.
	 * @param array<string, mixed> $response The `response` member.
	 *
	 * @return array<string, mixed>
	 */
	private function credential( array $tamper, array $response ): array {
		$id = Base64Url::encode( $tamper['id'] ?? $tamper['credential'] ?? $this->id );

		return array(
			'id'                      => $id,
			'rawId'                   => $id,
			'type'                    => 'public-key',
			'response'                => $response,
			'authenticatorAttachment' => $this->syncs ? 'platform' : 'cross-platform',
			'clientExtensionResults'  => array(),
		);
	}

	/**
	 * A P-256 key pair.
	 *
	 * @return void
	 */
	private function make_p256(): void {
		$this->private = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);

		$ec = openssl_pkey_get_details( $this->private )['ec'];

		$this->cose = array(
			1  => 2,
			3  => -7,
			-1 => 1,
			-2 => new ByteString( str_pad( $ec['x'], 32, "\x00", STR_PAD_LEFT ) ),
			-3 => new ByteString( str_pad( $ec['y'], 32, "\x00", STR_PAD_LEFT ) ),
		);
	}

	/**
	 * An Ed25519 key pair.
	 *
	 * @return void
	 */
	private function make_ed25519(): void {
		$pair          = sodium_crypto_sign_keypair();
		$this->private = sodium_crypto_sign_secretkey( $pair );

		$this->cose = array(
			1  => 1,
			3  => -8,
			-1 => 6,
			-2 => new ByteString( sodium_crypto_sign_publickey( $pair ) ),
		);
	}

	/**
	 * A 2048-bit RSA key pair.
	 *
	 * @return void
	 */
	private function make_rsa(): void {
		$this->private = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
				'private_key_bits' => 2048,
			)
		);

		$rsa = openssl_pkey_get_details( $this->private )['rsa'];

		$this->cose = array(
			1  => 3,
			3  => -257,
			-1 => new ByteString( $rsa['n'] ),
			-2 => new ByteString( $rsa['e'] ),
		);
	}
}
