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

* Add a "Sign in with a passkey" button and passkey autofill to the login form, leaving passwords working
* Give every profile a Passkeys section to add, rename and remove them, laid out like Application Passwords
* Verify each passkey to the WebAuthn specification, step by step, and refuse one used for the wrong account
* Accept Apple, Google, Windows Hello, Android, password managers and security keys (ES256, EdDSA and RS256)
* End the sessions a passkey signed in when it is removed, and ask for a recent sign-in before keys change
* Name the device or password manager that made a passkey ("Apple Passwords", "YubiKey 5 Series")
* Use a passkey as a second step after a password, and tell the Two Factor plugin a verified passkey is enough
* Turn passwords off for an account, by its choice or its role, with single-use recovery codes as the way back

It does not verify attestation: it asks for none, as a site that lets anyone add
any passkey should. If you need to accept only certified hardware, this is not
the library for that.

## Installation

```bash
composer require sugarcommerce/passkeys
```

## Quick start

The engine, the REST routes the browser talks to, and the two screens:

```php
use SugarCommerce\Passkeys\Passkeys;
use SugarCommerce\Passkeys\Rest\Routes;
use SugarCommerce\Passkeys\Screens\Login;
use SugarCommerce\Passkeys\Screens\Profile;

$passkeys = new Passkeys( 'myplugin', new MyStore() );   // your table, implementing Store
$passkeys->hooks();

( new Routes( $passkeys, 'myplugin/v1' ) )->hooks();
( new Login( $passkeys, 'myplugin', 'myplugin/v1' ) )->hooks();
( new Profile( $passkeys, 'myplugin', 'myplugin/v1' ) )->hooks();

add_action( 'myplugin_passkey_signed_in', function ( $passkey, WP_User $user ) {
	// Record it: $passkey->name, $passkey->provider()...
}, 10, 2 );
```

`Profile` also adds a Passkeys tab to the Help panel on the profile and Edit
User screens (`Screens\ProfileHelp`).

`Store` is the plugin's table: `find()` by credential ID (unique, on every
sign-in), `for_user()`, `get()`, `add()`, `touch()`, `rename()`, `remove()` and
`remove_for_user()`. `Stores\Memory` keeps passkeys in an array, for tests.

## Passkeys only

Passwords stay on unless the site says otherwise, with the `passwords` setting:

```php
$passkeys = new Passkeys( 'myplugin', new MyStore(), [
	'passwords'       => fn() => [ 'mode' => 'roles', 'roles' => [ 'administrator' ] ], // or 'personal', 'allowed'
	'allow_passwords' => fn() => defined( 'MYPLUGIN_ALLOW_PASSWORDS' ) && MYPLUGIN_ALLOW_PASSWORDS,
] );
```

`personal` lets each account turn its password off from its profile, once it
has a way back in: two passkeys, or one and recovery codes. `roles` turns it
off for the roles named. Either way a password stops working only while the
account has a passkey, so nobody is locked out by a rule.

Off means off everywhere a password gets in -- the login form, anything that
signs in through `wp_authenticate()` (WooCommerce, EDD, XML-RPC) and the reset
email -- with application passwords left for software. A recovery code goes
in the password box; each works once, and `limit` is asked about it as
`recovery`. `reset_account( $user_id )` starts an account over, for whoever
helps someone who lost everything.

Once a password no longer opens an account, a stolen session must not be
enough to change it: adding or removing a passkey or turning the password
back on asks that the session was confirmed in the last few minutes -- by signing in with a passkey or a recovery code, or with
`confirm()` (the profile offers a "Confirm with a passkey" button). Recovery
codes ask for that always, and for a passkey to stand behind them: a code
works once the password does not, so a password alone must never have been
enough to make one. When the password stops working it is replaced with a random one
(`{context}_scramble_password`), any reset link dies and every other session
ends: once, as the first passkey is added or the choice is made -- or, where
that moment went unseen (a rule turned on for a role whose accounts had
passkeys already, a role given to one), the next time the account signs in
with a passkey or a recovery code. The owner is emailed about each change (`notify`, and
`{context}_security_email`). On a multisite network a role counts wherever
the account has it, as a sign-in cookie from one site opens the others.

**Passkey invites.** `invite_url()` / `send_invite()` make a one-time link
(kept as a hash, `invite_days` long) to `Screens\Invite`, where one button
makes the account's first passkey and signs them in -- no password, ever.
Core's new-user email becomes an invite for passkey-only roles
(`invite_new_users`), and the Users list's Bulk actions has "Send passkey
invite", for anyone picked who has no passkey yet. An account that signs in
with a second step is never invited (`{context}_passkey_invitable`; the Two
Factor plugin's are known): the link would be a way round the step. An
invite ends when its passkey is made, and when the account's email address
or password changes, as core ends a reset link.

**Who may sign in.** A passkey sign-in asks what a password sign-in would
about the account itself: a network's spam mark, core's `user_status`, and
`wp_authenticate_user`, where plugins that approve, lock or suspend accounts
answer. A recovery code and an invite ask the same. Not the whole
`authenticate` filter, where captchas and other plugins' second steps answer
for a form nobody filled in: only the handlers there that read the account
and nothing else, by name (`AccountBlocks`: Ultimate Member, WP-Members and
All-In-One Security's, while each plugin has its own hooked; add to them
with `{context}_passkey_account_checks`). `{context}_passkey_barred` has the
last word.

**The site's address.** By default the relying party is the domain the
site's login and front end share, without a leading `www.` -- so passkeys
outlive adding or dropping the `www` -- and, on a multisite network, the
network's domain for the sites on it, as WordPress shares a sign-in across
them. Set `site` to scope it differently (`RelyingParty::for_site()` says
what the wider ID costs). An account holds 20 passkeys at most
(`per_account`).

`Integrations\Shops\Shops` puts the button on WooCommerce's and Easy Digital
Downloads' login forms, and the Passkeys section under their account
details (`{context}_shop_integrations` picks which). `Login::button()` takes
any other form's fields.

`Screens\UsersColumn` adds a "Sign-in" column to the Users list: Password,
Password or passkey, or Passkey only, with how many -- counted in one
query for the page (`Store::counts()`).

The profile also keeps the owner's password manager in step, with the
WebAuthn signals: the name it shows (after an email or display name
change), and a passkey just removed there. A browser is never told to drop
a passkey the site merely does not know: it may be another site's at the
same address, a staging copy's say.

## A login form on the front end

`Screens\Login` adds the passkey button to every `wp_login_form()` --
core's Login/out block, a theme's login page -- through `login_form_bottom`.
`Screens\LoginForm` is core's form with that button, or the button alone,
and for someone signed in who they are and a way out; whatever extends
core's form (a CAPTCHA, `login_form_defaults`) works in it too. A plugin wires it to a
block, a shortcode and template functions:

```php
$form = new LoginForm( $passkeys, $login, 'myplugin' );

echo $form->html( [ 'password' => false, 'redirect' => home_url( '/account/' ) ] );
```

The button script picks up every button on the page, including ones added
later (a login form loaded over AJAX, as EDD's checkout does).

The button can carry your plugin's icon before its words: pass the path of an
SVG file as `Login`'s fourth argument. It is read only when a button is drawn,
and filled in the words' colour (`currentColor`); with none, the button is
its words alone. Pass a function that gives the path instead and it is asked
as each button is drawn, so a filter on the path is heard from a theme too,
which loads after your plugin made the `Login`.

```php
( new Login( $passkeys, 'myplugin', 'myplugin/v1', __DIR__ . '/assets/icons/key.svg' ) )->hooks();

$icon = static fn(): string => (string) apply_filters( 'myplugin_icon', __DIR__ . '/assets/icons/key.svg' );
( new Login( $passkeys, 'myplugin', 'myplugin/v1', $icon ) )->hooks();
```

## Templates

The markup is in `templates/` (sugarcommerce/templates): `login/button.php`,
`login/form.php`, `login/signed-in.php` and `nudge/notice.php`. A theme
overrides one by copying it to `{theme}/{context-with-dashes}/`, such as
`yourtheme/myplugin/login/form.php`; `MYPLUGIN_TEMPLATE_DEBUG_MODE` ignores
every copy.

## Suggesting a passkey

`Screens\Nudge` asks people with no passkey to add one: on the Dashboard,
or on every admin screen when their role signs in with passkeys only.
"Not now" puts it off for 30 days (a day when it is required;
`{context}_nudge_snooze_days`). The `nudge` setting, false or a callable
given the account, turns it off.

## Personal data

`hooks()` answers WordPress's own tools, through sugarcommerce/privacy:

* **Tools → Export Personal Data** lists the account's passkeys: the name
  each was given, what made it, when it was added and last used. Never the
  key.
* **Tools → Erase Personal Data** keeps them and tells the screen why. A
  passkey is how the account signs in, as its password is, and WordPress's
  erasure leaves the account and its password in place; an account whose
  password has been stopped would be shut out by a tool run for its
  comments. A site that wants an erasure to take them says so:

  ```php
  add_filter( 'myplugin_passkey_erase', '__return_true' );
  ```

* **Deleting the account** removes its passkeys, recovery codes, handle and
  choices (`deleted_user`), on a network too. One only taken off a site of a
  network is still an account, and keeps them.
* The privacy policy guide is given words for all of it, and an add-on's own
  rows join the export and erasure on `myplugin_personal_data_groups`.

What the database holds of a passkey is its public key: nothing in a copy
of the table signs anybody in. Recovery codes and invite keys are kept as
password hashes.

## Passkeys for something other than an account

A shop's customers, a members list: people who are not WordPress accounts
and sign in some other way can have passkeys too. `Owners\Engine` runs the
same ceremonies for an owner type of your own -- `Owners\Owner` says who
exists, what a password manager calls them and where their user handle is
kept; `Owners\Store` is its table -- and `Owners\Routes` gives the browser
client (`passkeys.js`) its routes, leaving who is signed in, and the session
a sign-in starts, to you:

```php
use SugarCommerce\Passkeys\Owners\Engine;
use SugarCommerce\Passkeys\Owners\Routes;

$engine = new Engine( 'myshop', new MyCustomers(), new MyCustomerPasskeys() );

( new Routes( $engine, 'myshop/v1', 'account', [
	'owner'     => fn( $request ) => my_shop_customer_id(),
	'guard'     => fn( $request, string $action ) => null, // a switch, a nonce, a bot check, a limit
	'signed_in' => fn( $sign_in, $request ) => my_shop_start_session( $sign_in->owner_id ),
] ) )->hooks();
```

Every sign-in is discoverable and needs the user verified, so nothing says
whether an address has passkeys. A passkey signs in only its own owner type
and owner -- never a WordPress account, and the Passkeys engine never signs
a customer in -- with the handle it was made with, which it keeps, so
`move()` (two records of one person made one) leaves it working.
`forget()` takes an owner's passkeys and handle when the owner goes.

In the browser, `SugarCommercePasskeys.client( { root, words } ).offer( { button,
onSignedIn, onFailed } )` signs somebody in from your button and from the
browser's suggestions; it gives back a function that stops it. A page that
offers it only sometimes loads the script then, with
`import( Scripts::client_url( 'myshop' ) )`.

`Owners\Screen` draws the owner's Passkeys section on a page of yours:
add, rename and remove, through those routes, in your words (`words`,
`labels`, `columns`) and your theme's buttons (`button_class`). Each notice
it says is `.sc-passkeys-notice` with its kind, `is-success`, `is-error`
or `is-info`; `notice_icons` puts your own icon at its start, markup per
kind -- none by default.

## Without the screens

The verifier works on its own, for a flow of your own:

```php
use SugarCommerce\Passkeys\Ceremony\Authentication;
use SugarCommerce\Passkeys\Ceremony\Expected;
use SugarCommerce\Passkeys\Protocol\Credential;

$assertion = Authentication::verify( Credential::from_json( $posted ), new Expected( $site, $challenge ), $stored );
```

Every check throws a `Failure` naming its `Reason`; `$failure->reason->message()`
is the sentence to show.

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
