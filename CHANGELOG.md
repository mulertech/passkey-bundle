# Release notes for passkey-bundle

## v2.3.1 - 2026-12-30

### Fixed

- On a dark site, the name of a key and the text of the fields were almost invisible on the management page. Texts and borders now take the colour of the site, and coloured elements carry their own background, so the page is readable on a light site as on a dark one.

### Upgrading

`composer update mulertech/passkey-bundle` is enough, with no migration and no configuration change. Then:

- Rebuild Tailwind, since the page uses different utility classes.
- Remove the rules your stylesheet may carry to correct this page in dark mode.

## v2.3.0 - 2026-12-30

### Added

- A "Sign out the other devices" button on the management page, for the applications that opt in. It ends the sessions and the "remember me" cookies of every other device, and the device in use stays signed in. Until then, deleting a key left the device that used it signed in.
- `SessionGenerationInterface` and `SessionGenerationTrait`, to add to the user class. The trait brings the `session_generation` column and an `isEqualTo()` that also compares the identifier, the password and the roles, since Symfony skips its own comparisons on a user that has this method.
- New route `mulertech_passkey_sign_out_other_devices` (`POST /sign-out-other-devices`), served by the routes file already imported. It answers `404` when the user class does not implement the interface.
- The container refuses to compile when the user class implements the interface and the "remember me" cookies do not carry the session generation. The message gives the line to write. A `remember_me` with a custom `service` cannot be checked.

### Fixed

- On a slow network, a key could be deleted with no confirmation: the listener was in `passkey.js`, a module that runs after the buttons appear. It is now an inline script placed before the first form of the page.
- An identifier too long for a PostgreSQL integer answered `500` on the delete and rename routes. It now answers `404`.

### Changed

- `passkey.js` no longer handles `data-passkey-confirm`. The script is in `@MulerTechPasskey/passkey/confirm.html.twig`, which the management page includes.
- `twig/twig` is required at `^3.15`. `symfony/security-bundle` and `symfony/security-core` are declared as dependencies; `web-auth/webauthn-symfony-bundle` already required them.
- The `sodium` extension is required. `web-auth` always loads the Ed25519 algorithms but only suggests the extension: without it, every sign-in answered `500`. Composer now refuses the installation instead.

### Upgrading

`composer update mulertech/passkey-bundle --with-dependencies` is enough, with no migration and no configuration change unless you opt in to the new button. Then:

- Run `php bin/console assets:install` if your deployment does not already do it. With the previous `passkey.js`, the confirmation is asked twice.
- Rebuild Tailwind if you opt in to the button, since it uses additional utility classes.
- The inline script takes the nonce `csp_nonce('main')` from `mulertech/csp-bundle`, whose default policy allows it. With another source of nonces, or another handle, override `passkey/confirm.html.twig` as the README shows. Otherwise the browser blocks the script and deletions are no longer confirmed.
- An application with its own key page, or using `data-passkey-confirm` elsewhere, includes `@MulerTechPasskey/passkey/confirm.html.twig` before its first form.
- Check that PHP has the `sodium` extension wherever `composer install` runs, build image included. The official PHP images ship it.

To offer the button, follow "Signing out the other devices" in the README: the interface and its trait, `signature_properties: [password, sessionGeneration]`, and a migration. Changing `signature_properties` invalidates the "remember me" cookies already issued, so everyone signs in once more after that deployment.

## v2.2.0 - 2026-12-30

### Added

- A passkey carries a name. It is typed when the key is added and can be changed from the management page. Every key was previously called "Passkey", so two devices could only be told apart by their date. A name left blank still gives "Passkey", and a name is cut to 100 characters.
- New route `mulertech_passkey_rename` (`POST /{id}/rename`), served by the routes file already imported.
- Deleting a key asks for confirmation first. Any form carrying `data-passkey-confirm="…"` gets the same behaviour from the asset.
- An optional `data-passkey-label` input inside the `data-passkey` container names the key at registration, for applications with their own page.

### Fixed

- Deleting a key from an expired page did nothing and said nothing. It now adds an `error` flash message.

### Changed

- Trying to delete a key that belongs to another user answers `404` instead of redirecting silently. Such a deletion was already refused.

### Upgrading

`composer update mulertech/passkey-bundle` is enough, with no migration and no configuration change. Then:

- Run `php bin/console assets:install` if your deployment does not already do it: the page needs the new `passkey.js`.
- Rebuild Tailwind, since the page uses additional utility classes.
- Render the `error` flash messages next to the `success` ones, in your base template or in your override of `passkey/layout.html.twig`. Otherwise a refusal shows up later, on the next page that renders them.
- An application overriding `passkey/index.html.twig` keeps its own page: naming, renaming and the confirmation have to be added there.

Deleting a key does not sign out the device that used it: its session or "remember me" cookie lives on without the key. The README explains how an application can end those.

## v2.1.1 - 2026-12-07

### Security

- `web-auth/webauthn-symfony-bundle` is now required at `^5.3.18`. Earlier versions are affected by two advisories published on 2026-12-04: a registration username check that ignores user providers and allows an account takeover (GHSA-27jj-799j-9253), and an `x5c` sent as a CBOR map that bypasses attestation chain validation (GHSA-3m9m-888v-4275). Composer can no longer resolve the bundle together with a vulnerable web-auth version.

### Fixed

- Every application using the bundle got a deprecation on `doctrine.orm.entity_managers.default.mappings.MulerTechPasskeyBundle.alias` when its container compiled. DoctrineBundle 3.4 deprecates entity namespace aliases and removes the option in 4.0, where the bundle would have broken the container. The mapping the bundle prepends no longer declares an alias.

### Upgrading

`composer update mulertech/passkey-bundle --with-dependencies` is enough, with no configuration change.

The `MulerTechPasskey:WebauthnCredential` short notation no longer resolves. Use the class name, `MulerTech\PasskeyBundle\Entity\WebauthnCredential::class`, in DQL and `getRepository()` calls. No known application uses the short notation.

## v2.1.0 - 2026-11-29

Fixes:

- `WebauthnCredentialRepository::findAllForUserEntity()` passes `\SortDirection::Ascending` to `orderBy()`, which removes the doctrine/orm deprecation on string sort directions.

Requirements:

- doctrine/orm ^3.7 (first version accepting `\SortDirection`), with symfony/polyfill-php86 ^1.37 providing the enum before PHP 8.6.

## v2.0.2 - 2026-11-22

### Fixed

- Every application using the bundle got a deprecation on `webauthn.creation_profiles.default.rp.name` when its container compiled, even though it never set that option. `web-auth/webauthn-symfony-bundle` fills any configuration block lacking `creation_profiles` with a default profile that sets `rp.name`, and the block this bundle prepends had no such key.

The prepended block now carries an empty `creation_profiles` when the application declares its own profiles. An application declaring none keeps the default profile from web-auth.

### Upgrading

`composer update mulertech/passkey-bundle` is enough, with no required configuration change.

To clear the deprecation entirely, every other `webauthn` block of the application needs the key too, typically the one under `when@dev`:

    when@dev:
        webauthn:
            creation_profiles: {}
            allowed_origins:
                - '%env(WEBAUTHN_ALLOWED_ORIGIN)%'
    
## v2.0.1 - 2026-09-10

### Fixed

- Passkey buttons stayed inert on a page reached through a DOM-replacing navigation (Turbo, and any morphing equivalent). The asset bound its listeners to the buttons present when the module was evaluated; on the next visit the body is replaced, and the module, already in the browser's module map, is never evaluated again. The new buttons were bound to nothing, so a click did nothing at all and no error was reported anywhere.

A single delegated listener on the document now resolves the clicked button and its container, so the ceremonies survive whatever replaces the markup.

No configuration change: upgrading from v2.0.0 is a `composer update`.

## v2.0.0 - 2026-09-10

### Breaking

- `register_options_url` and `register_url` are now required. The management page reads the ceremony endpoints from the configuration instead of guessing them, so a path that does not match `webauthn.controllers.creation` is refused when the container compiles rather than answering `404` after the browser has already accepted the fingerprint.

### Upgrading

Declare both paths once and feed them to the two bundles:

```yaml
# config/packages/mulertech_passkey.yaml
parameters:
    app.passkey_register_options_path: /passkey/register/options
    app.passkey_register_path: /passkey/register

mulertech_passkey:
    user_class: App\Entity\User
    register_options_url: '%app.passkey_register_options_path%'
    register_url: '%app.passkey_register_path%'








```
```yaml
# config/packages/webauthn.yaml
webauthn:
    controllers:
        creation:
            default:
                options_path: '%app.passkey_register_options_path%'
                result_path: '%app.passkey_register_path%'








```
The passkey_register_options_url and passkey_register_url Twig globals are no longer read: remove them.

## v1.0.0 - 2026-09-10

- Added: passkey (WebAuthn) sign-in for a Symfony application — the credential entity and its two repositories, the user handle, the key management page, and the ceremony asset.
- Note: the four ceremony endpoints are not reimplemented here. `web-auth/webauthn-symfony-bundle` already serves them and their paths are declared in the application's own configuration; what this bundle carries is everything a project otherwise copies, measured at around three hundred lines of PHP per project plus the credential table.
- Added: `PasskeyUserInterface` and `WebauthnUserHandleTrait`. The trait brings the `webauthnUserHandle` column, unique and nullable, generated the first time a user registers a key. The handle cannot be the email address: a key outlives an address change, and a handle revealing one would hand it to any site that queries the authenticator.
- Added: a key management page — list, register, delete — behind a routes file the application imports under the prefix of its choice. Deletion requires both a valid CSRF token and a handle matching the current user: the token proves intent, the handle proves ownership.
- Added: the ceremony asset, framework-free, configured entirely through `data-*` attributes so it knows nothing of the application's paths. It hides the passkey affordances on browsers without WebAuthn, stays silent when the user cancels, and names the technical error otherwise — an HTTP status sends you to the server log, a `NotAllowedError` to the browser.
- Added: a "stay signed in" checkbox for the sign-in ceremony. Symfony only issues a remember-me cookie when the request carries `_remember_me`, and the authenticator builds its `RememberMeBadge` without parameters and never inspects the JSON body, so the flag travels in the query string.
- Added: the bundle declares its own Doctrine mapping and names its repositories to `webauthn`, both before the application's configuration so a project wanting its own wins.
