# PasskeyBundle

___
[![Latest Version on Packagist](https://img.shields.io/packagist/v/mulertech/passkey-bundle.svg?style=flat-square)](https://packagist.org/packages/mulertech/passkey-bundle)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/mulertech/passkey-bundle/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/mulertech/passkey-bundle/actions/workflows/tests.yml)
[![GitHub PHPStan Action Status](https://img.shields.io/github/actions/workflow/status/mulertech/passkey-bundle/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/mulertech/passkey-bundle/actions/workflows/phpstan.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/mulertech/passkey-bundle.svg?style=flat-square)](https://packagist.org/packages/mulertech/passkey-bundle)
[![Test Coverage](https://raw.githubusercontent.com/mulertech/passkey-bundle/badge/badge-coverage.svg)](https://packagist.org/packages/mulertech/passkey-bundle)
___

Passkey (WebAuthn) sign-in for a Symfony application: credential storage, a key management page,
and the ceremony asset.

## What this bundle is, and is not

`web-auth/webauthn-symfony-bundle` already serves the four ceremony endpoints, and their paths are
declared in your own configuration. This bundle does not reimplement them. It carries what every
project otherwise copies: the credential entity and its two repositories, the user handle, the
management page, and the JavaScript that drives the ceremonies.

## Requirements

- PHP 8.4+ with the `sodium` extension: `web-auth` always loads the Ed25519 algorithms, and without it
  every sign-in answers `500`
- Symfony 6.4+, 7.x or 8.x
- Doctrine ORM 3.7+, DoctrineBundle 2.12+ or 3.x
- `web-auth/webauthn-symfony-bundle` 5.3+

## Installation

```bash
composer require mulertech/passkey-bundle
```

### 1. Register the bundle

```php
// config/bundles.php
return [
    // …
    Webauthn\Bundle\WebauthnBundle::class => ['all' => true],
    MulerTech\PasskeyBundle\MulerTechPasskeyBundle::class => ['all' => true],
];
```

### 2. Prepare the user entity

```php
use MulerTech\PasskeyBundle\Security\PasskeyUserInterface;
use MulerTech\PasskeyBundle\Security\WebauthnUserHandleTrait;

class User implements PasskeyUserInterface
{
    use WebauthnUserHandleTrait;

    public function getPasskeyDisplayName(): string
    {
        return $this->fullName ?? $this->email;
    }
}
```

The trait brings the `webauthnUserHandle` column, unique and nullable: it is generated the first
time the user registers a key.

### 3. Configure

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

The two ceremony paths are required, and the same two parameters feed `webauthn.controllers`
below. They are declared once so the page and the endpoints cannot drift apart: the browser only
learns the registration failed after it has already accepted the fingerprint, and a `404` at that
point looks exactly like a refused key.

`user_provider` defaults to `security.user.provider.concrete.app_user_provider`, and `template` to
the page shipped here. Declare either only if yours differs.

### 4. Import the routes, under the prefix you want

```yaml
# config/routes/mulertech_passkey.yaml
mulertech_passkey:
    resource: "@MulerTechPasskeyBundle/config/routes.yaml"
    prefix: /passkeys
```

The management page then answers on `/passkeys/`, and Symfony redirects the bare prefix to it.

### 5. Declare the ceremonies

These belong to `web-auth`, and the paths are yours to choose. The bundle points its repositories
at `web-auth` on its own; what remains is the profile and the endpoints.

```yaml
# config/packages/webauthn.yaml
webauthn:
    creation_profiles:
        default:
            rp:
                id: '%env(WEBAUTHN_RP_ID)%'
            authenticator_selection_criteria:
                authenticator_attachment: platform
                user_verification: required
                resident_key: required
                require_resident_key: true
    request_profiles:
        default:
            user_verification: required
    controllers:
        enabled: true
        creation:
            default:
                profile: default
                user_entity_guesser: Webauthn\Bundle\Security\Guesser\CurrentUserEntityGuesser
                options_path: '%app.passkey_register_options_path%'
                result_path: '%app.passkey_register_path%'
```

The ceremony endpoints are served by a dedicated route loader, not by a routes file. Without this
import they simply do not exist, and the ceremony answers `404`:

```yaml
# config/routes/webauthn.yaml
webauthn_controllers:
    resource: .
    type: webauthn
```

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            webauthn:
                authentication:
                    enabled: true
                    routes:
                        options_path: /passkey/login/options
                        result_path: /passkey/login
                registration:
                    enabled: false
            remember_me:
                secret: '%kernel.secret%'
                lifetime: 2592000
```

The sign-in ceremony must be reachable without a session — it addresses someone who is not signed
in yet. Registering a key, on the other hand, belongs to an open session:

```yaml
security:
    access_control:
        - { path: ^/login$, roles: PUBLIC_ACCESS }
        - { path: ^/passkey/login, roles: PUBLIC_ACCESS }
        - { path: ^/, roles: ROLE_USER }
```

Behind `ROLE_USER`, the ceremony redirects to the login page instead of starting, and the browser
reports whatever that redirect leads to rather than the real cause.

`remember_me` is what the "stay signed in" checkbox below relies on.

### Local development over plain HTTP

WebAuthn requires an HTTPS origin, and the library refuses the ceremony without one — `localhost`
included. A development server answering in plain HTTP therefore fails the ceremony with
`Invalid scheme. HTTPS required.`, after the fingerprint prompt has already succeeded. Declare the
local origin, and only in development:

```yaml
# config/packages/webauthn.yaml
when@dev:
    webauthn:
        allowed_origins:
            - '%env(WEBAUTHN_ALLOWED_ORIGIN)%'   # http://localhost:8000
```

In production the origin is HTTPS and the list stays empty, which restores the default
requirement.

### 6. Create the table

The bundle maps its entity; the migration belongs to your project:

```bash
php bin/console make:migration
php bin/console doctrine:migrations:migrate
```

### 7. Serve the asset

```bash
php bin/console importmap:require @simplewebauthn/browser
```

The pages shipped here carry Tailwind utility classes, which are inert markup without Tailwind.
A project using Tailwind has to declare them, since `vendor/` is not scanned:

```css
/* assets/styles/app.css */
@source "../../vendor/mulertech/passkey-bundle/templates";
```

```twig
{# in your layout, or on the two pages that need it #}
{{ importmap([], { nonce: csp_nonce('main') }) }}
<script type="module" nonce="{{ csp_nonce('main') }}">import '{{ asset('bundles/mulertechpasskey/passkey.js') }}';</script>
```

The asset imports `@simplewebauthn/browser` by name, and a bare specifier is only resolvable
against an import map: a page carrying the module import without `importmap()` fails on
`Failed to resolve module specifier "@simplewebauthn/browser"`. The empty entrypoint list renders
the map and its preloads without pulling an application entrypoint into the page.

## Usage

### Sign-in page

```twig
<div data-passkey
     data-passkey-login-options-url="/passkey/login/options"
     data-passkey-login-url="/passkey/login"
     data-passkey-redirect-url="{{ path('app_home') }}"
     data-passkey-remember-me-selector="#remember_me_passkey"
     data-passkey-error-message="{{ 'passkey.error'|trans }}">
    {# No name attribute: this box is never submitted, the asset reads it to append ?_remember_me=1 #}
    <input type="checkbox" id="remember_me_passkey">
    <label for="remember_me_passkey">Stay signed in without asking for my passkey again</label>

    <button type="button" data-passkey-action="login">Sign in with a passkey</button>
    <p data-passkey-status hidden></p>
</div>
```

Symfony only issues a remember-me cookie when the request carries `_remember_me`. The authenticator
of `web-auth` builds its `RememberMeBadge` without parameters and never inspects the JSON body, so
the flag travels in the query string, which is what the asset does when the box is ticked.

### Management page

`mulertech_passkey_index` renders the list and the "add a passkey" button. Each key carries the
name typed when it was added, and can be renamed: two devices are otherwise told apart by their date
alone. To place it inside your
site, override the layout alone:

```twig
{# templates/bundles/MulerTechPasskeyBundle/passkey/layout.html.twig #}
{% extends 'base.html.twig' %}
{% block body %}
    {% for messages in app.flashes(['success', 'error']) %}
        {% for message in messages %}<div>{{ message }}</div>{% endfor %}
    {% endfor %}
    {% block passkey_content %}{% endblock %}
{% endblock %}
```

Renaming or deleting a key adds a `success` message, and a refusal (expired page, empty name) an
`error` one. Render both where this layout puts them, unless your base template already does:
otherwise the message waits for the next page that renders one, and the action looks like it did
nothing.

A page of your own replacing this one includes the confirmation script before its first form, and
carries `data-passkey-confirm` on the forms that need it:

```twig
{{ include('@MulerTechPasskey/passkey/confirm.html.twig') }}
<form method="post" action="…" data-passkey-confirm="Delete this passkey?">
```

### Signing out the other devices

Deleting a key takes an access away, but does not sign out the device that used it: its session and
its "remember me" cookie live on without the key. The bundle offers a "Sign out the other devices"
button on the management page to the applications that opt in. The device in use stays signed in.

It is a button, not an effect of the deletion: a session does not know which key opened it, so
deleting an old key would sign out every other device.

1. Add the interface and its trait to the user:

    ```php
    use MulerTech\PasskeyBundle\Security\SessionGenerationInterface;
    use MulerTech\PasskeyBundle\Security\SessionGenerationTrait;

    class User implements PasskeyUserInterface, SessionGenerationInterface
    {
        use WebauthnUserHandleTrait;
        use SessionGenerationTrait;
    ```

    The trait brings the `session_generation` column and `isEqualTo()`, which Symfony calls
    **instead of** its own comparisons: the trait therefore compares the identifier, the password
    and the roles as well. A user class with its own `isEqualTo()` has to compare
    `getSessionGeneration()` in it.

2. Sign the "remember me" cookies with the generation:

    ```yaml
    # config/packages/security.yaml
    security:
        firewalls:
            main:
                remember_me:
                    signature_properties: [password, sessionGeneration]
    ```

    A user without a password writes `[sessionGeneration]`. While the line is missing, the container
    refuses to compile and gives it: the cookies would otherwise survive the button. With
    `token_provider`, it takes effect from Symfony 8.2 on. A `remember_me` with a custom `service`
    is out of reach of this check: that service has to refuse the cookies of a past generation.

3. Generate the migration, and give the column a value for the existing users:

    ```php
    $this->addSql('ALTER TABLE "user" ADD session_generation INT DEFAULT 0 NOT NULL');
    $this->addSql('ALTER TABLE "user" ALTER COLUMN session_generation DROP DEFAULT');
    ```

Changing `signature_properties` invalidates the "remember me" cookies already issued: at the
deployment, everyone signs in once more.

The route `mulertech_passkey_sign_out_other_devices` comes with the routes imported in step 4 of the
installation. An application with its own key page adds the button itself:

```twig
<form method="post" action="{{ path('mulertech_passkey_sign_out_other_devices') }}">
    <input type="hidden" name="_token" value="{{ csrf_token('sign-out-other-devices') }}">
    <button type="submit">Sign out the other devices</button>
</form>
```

`endEverySession()` also serves elsewhere, for instance when a password is changed from the command
line: call it on the user, then flush. Every "remember me" cookie ends with the sessions. When the
signed-in user makes the call, only their current session goes on.

### Under a nonce-based CSP

The asset is a module served from `'self'`, so `script-src 'self'` covers it. It writes no inline
style and installs no inline handler.

The management page carries one inline script, which asks before a key is deleted: a module arrives
after the buttons, and on a slow network the form would leave with no question asked. With
`mulertech/csp-bundle` it takes the nonce `csp_nonce('main')`, so the policy has to allow
`nonce(main)`. With another source of nonces, or another handle, override the script, otherwise the
browser blocks it and the deletion is no longer confirmed:

```twig
{# templates/bundles/MulerTechPasskeyBundle/passkey/confirm.html.twig #}
<script nonce="{{ your_nonce() }}">
    if (!window.mulertechPasskeyConfirm) {
        window.mulertechPasskeyConfirm = true;
        document.addEventListener('submit', function (event) {
            const message = event.target.dataset.passkeyConfirm;
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    }
</script>
```

## Testing

```bash
./vendor/bin/mtdocker test-ai
```
