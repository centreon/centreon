# Authentication providers

How the five authentication providers log a user in and out, and the traps of SAML and OpenID Connect logout. For how auth events are logged, see [`logging.md`](./logging.md#authentication-events).

- **Scope:** login, logout and provider settings, in `src/Core/Security/` (`Authentication`, `ProviderConfiguration`).
- **Token refresh** lives in [`src/App/Security/Infrastructure/Idp/`](../../../src/App/Security/Infrastructure/Idp/). Only `OpenIdIdp` refreshes a token; the other providers throw `TokenRefreshUnavailableException`.
- **Out of scope:** API tokens, autologin and CLAPI authentication.

## Rules

- **Build SAML `Auth` through `SamlAuthFactoryInterface`**, never `new Auth(...)`, to keep the flow testable.
- **Forward the full SAML identity to `Auth::logout()`:** `NameID`, its format and qualifiers, and `SessionIndex`, captured at ACS time. Without them, SLO silently fails (see [the logout `NameID` trap](#the-logout-nameid-trap)).
- **Keep each provider's logout order.** SAML logs out of the IdP before the local session is invalidated, because `logout()` reads `$_SESSION['saml']`. OpenID captures the `id_token`, invalidates the local session, then redirects. The two orders are not interchangeable.
- **Web SSO trusts the network.** Its trusted and blocked client address lists are the security boundary: a proxy that lets a client set the login header is an authentication bypass.

## Providers

| Provider       | `Provider::*` | Settings                                                                                                              | Logout                        |
| -------------- | ------------- | --------------------------------------------------------------------------------------------------------------------- | ----------------------------- |
| Local          | `local`       | [`CustomConfiguration`](../../../src/Core/Security/ProviderConfiguration/Domain/Local/Model/CustomConfiguration.php)  | local session only            |
| LDAP           | —             | legacy `auth_ressource*` tables, set in the UI                                                                        | local session only            |
| OpenID Connect | `openid`      | [`CustomConfiguration`](../../../src/Core/Security/ProviderConfiguration/Domain/OpenId/Model/CustomConfiguration.php) | optional end-session redirect |
| SAML 2.0       | `saml`        | [`CustomConfiguration`](../../../src/Core/Security/ProviderConfiguration/Domain/SAML/Model/CustomConfiguration.php)   | optional SLO round-trip       |
| Web SSO        | `web-sso`     | [`CustomConfiguration`](../../../src/Core/Security/ProviderConfiguration/Domain/WebSSO/Model/CustomConfiguration.php) | local session only            |

- The four providers with a `CustomConfiguration` implement `ProviderAuthenticationInterface` and converge on the `Login` use case. Their settings are stored as JSON. OpenID Connect and SAML also share `auto_import` (create the contact on first login) and `authentication_conditions`, `roles_mapping` and `groups_mapping`, checked against the IdP claims or attributes.
- LDAP runs through the legacy `centreonAuth` / `centreonAuth.LDAP` path and has no provider REST API. The password is checked by binding against the directory.
- The SAML endpoints (`/login/saml`, `/saml/acs`, `/saml/sls`) are in [`config/routes/Centreon/authentication.yaml`](../../../config/routes/Centreon/authentication.yaml).

## SAML

Centreon is the Service Provider, wrapping [`onelogin/php-saml`](https://github.com/SAML-Toolkits/php-saml) 4.x (see `composer.json`). `OneLoginSettingsFormatter::format()` maps the stored keys onto the toolkit settings.

- **`sp.entityId` is the host Centreon is reached on**, resolved from the live request by `HttpUrlTrait::getHost()`. It must match the Audience declared on the IdP, or the ACS rejects the response.
- On the ACS step, `SAML::authenticateOrFail()` validates the response, reads the login from `user_id_attribute`, and stores the logout identifiers in the native session (`$_SESSION['saml']`).
- `LogoutSession` calls the provider's `logout()`. `SAML::logout()` reads `$_SESSION['saml']`, forwards the identifiers to `Auth::logout()` and redirects to `logout_from_url`. The IdP then calls `/saml/sls`, which invalidates the local session.

### The logout `NameID` trap

When `OneLogin\Saml2\LogoutRequest` is built with an empty `nameId`, its constructor silently substitutes the IdP entityId (`entity_id_url`), with the `NAMEID_ENTITY` format. The `LogoutRequest` then identifies the IdP instead of the user, and SLO does nothing.

It hides easily: tolerant IdPs (Keycloak) accept a wrong `NameID`, strict ones (OneLogin) check it against the one issued at login. Test SLO against a strict IdP. Some IdPs also reject a `NameID` whose format or qualifiers differ from the assertion.

## OpenID Connect

Authorization-code flow. `token_endpoint` and `userinfo_endpoint` are appended to `base_url` when relative and kept as is when absolute. `authorization_endpoint` keeps only its path. `endsession_endpoint` and `introspection_token_endpoint` are always appended. `OpenId::logout($idToken, $stay)` redirects to `base_url + endsession_endpoint` with `post_logout_redirect_uri` and `id_token_hint`.

## Pitfalls

- **`getHost()` needs a live request.** It throws when `RequestStack` is empty. In a unit test, inject one (`$formatter->setHttpServerBag($requestStack)`) instead of faking `$_SERVER`.
- **php-saml 4.x rejects SHA-1 signatures** (_Signature validation failed_): sign with SHA-256 on the IdP.
- **Two sessions.** SAML identifiers live in the native `$_SESSION['saml']`; the Centreon user lives in the Symfony session.
- **OneLogin SLO URL:** it often uses a numeric app id while the SSO URL uses a UUID. `logout_from_url` is not derived from `remote_login_url`; copy each from the IdP.
