# Passkeys

Let people sign in to a WordPress site with Face ID, Touch ID, Windows Hello,
their phone or a security key: passkeys, verified to the WebAuthn
specification, with no third-party library.

## What it does

Passkeys are a key pair kept on someone's device or in their password manager:
the site stores only the public half, so there is nothing to phish, guess or
leak. Checking one means decoding CBOR, reading COSE keys and following the
WebAuthn verification steps exactly -- easy to get subtly wrong, and usually
done by pulling in a large dependency tree.

This is that verification, small enough to read in an afternoon: every step of
the specification's registration and sign-in procedures, in order, each with a
test named for it, and checked against responses recorded from real browsers
and authenticators.

## Features

* Build the options a browser needs to create a passkey or sign in with one
* Verify a new passkey and get back everything worth storing
* Verify a sign-in, refuse a passkey used for the wrong account, and catch a copied security key from its counter
* Accept Apple, Google, Windows Hello, Android, password managers and security keys (ES256, EdDSA and RS256)
* Sign in without a username, or use a passkey as a second step after a password
* Name the device or password manager that made a passkey ("Apple Passwords", "YubiKey 5 Series")
* Say why a passkey was refused, to a log in detail and to a person in plain words

It does not verify attestation: it asks for none, as a site that lets anyone add
any passkey should. If you need to accept only certified hardware, this is not
the library for that.

## Installation

```bash
composer require sugarcommerce/passkeys
```

## Quick start

Signing a customer in with whichever passkey their device offers:

```php
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Failure;
use SugarCommerce\Passkeys\Options\RequestOptions;
use SugarCommerce\Passkeys\Protocol\Credential;
use SugarCommerce\Passkeys\RelyingParty;

$site = RelyingParty::from_url( home_url(), get_bloginfo( 'name' ) );

// 1. Send these to the browser; keep the challenge server-side, once only.
$challenge = random_bytes( 32 );
$options   = RequestOptions::build( $site, $challenge );

// 2. Check what the browser posts back.
try {
	$credential = Credential::from_json( $posted_json );
	$passkey    = $store->find( $credential->id );   // your table: StoredPasskey
	$assertion  = Authentication::verify( $credential, new Expected( $site, $challenge ), $passkey );

	$store->touch( $assertion );                      // new counter, backup state
	wp_set_auth_cookie( $store->owner( $passkey ) );
} catch ( Failure $failure ) {
	error_log( $failure->getMessage() );
	wp_send_json_error( $failure->reason->message(), 403 );
}
```

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
