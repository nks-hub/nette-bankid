# Changelog

Všechny významné změny v tomto projektu budou dokumentovány v tomto souboru.

Formát vychází z [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
a tento projekt dodržuje [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.1] - 2026-11-06

### Fixed
- Scope in the authorization URL is separated by a space, as OpenID Connect requires (it was joined with commas).
- The PKCE `code_verifier` is stored in the session when the authorization URL is built and sent with the code exchange in the callback request (it was lost between the two requests).
- The nonce is verified against the `nonce` claim of the ID token returned by the token endpoint, not against the userinfo response, which does not contain it.
- `tracy/tracy` is no longer required at runtime: logging is skipped when Tracy is not installed. It is now listed in `suggest`.
- README no longer lists `address` among the default user data; BankID returns `addresses` and only for the `profile.addresses` scope.

### Added
- Tests (Nette Tester) for the scope separator, PKCE verifier storage, nonce check and state check.
- `BankIdProvider` accepts an optional `Nette\Http\Session` as the last constructor argument; the DI extension passes it automatically.

### Known limitations
- The signature of the ID token is not verified. The token is read directly from the token endpoint over TLS and only the `nonce` claim is checked.

## [1.1.0] - 2026-03-22

### Added
- PKCE (S256) in the authorization request.
- State validation in `authenticate()` using a constant-time comparison.
- Nonce generation (`getNonce()`) and nonce verification in `authenticate()`.

## [1.0.0] - 2025-10-18

### Added
- Initial stable release
- BankID OAuth2/OpenID Connect provider implementation
- Nette DI Extension for easy configuration and service registration
- Support for Czech BankID (production + sandbox environments)
- Automatic URL configuration based on sandbox mode and country
- Level of Assurance (LOA) support with default LOA3 (highest security)
- Tracy Debug Bar panel for live authentication monitoring
- Debug logging with Tracy file logger (log/bankid.log)
- User data display in Tracy panel after successful authentication
- Official BankID logo in Tracy bar tab
- Comprehensive README with usage examples and troubleshooting
- PHP 8.1, 8.2, 8.3, 8.4 support

### Features
- `BankIdProvider` - OAuth2/OIDC provider with complete authentication flow
- `BankIdExtension` - Nette DI extension with automatic service registration
- `BankIdPanel` - Tracy debug panel with:
  - Live authentication flow logging with timing (ms)
  - Authenticated user data display (sub, email, name, birthdate, etc.)
  - Mode indicator (Sandbox/Production)
  - Event logging with context data
- Configurable debug mode (`debug: true/false`)
- Automatic endpoint resolution based on sandbox/country settings
- Custom endpoint support for advanced configurations
- Helper methods for user data structuring

### Security
- OAuth2 state parameter support (validation must be done in application)
- HTTPS requirement for production callback URLs
- Secure credential handling via Nette DI container
- No sensitive data logging (tokens are not logged in debug mode)

### Documentation
- Complete README with:
  - Installation guide
  - Configuration examples (sandbox & production)
  - Usage examples with Nette presenters
  - Tracy debug panel documentation
  - Security best practices
  - Troubleshooting section
  - GDPR compliance notes

### Technical
- Built on `league/oauth2-client` foundation
- Nette Framework 3.2+ compatible
- PSR-4 autoloading
- Strict types enforcement
- Clean separation: OAuth2 provider only (no database layer)

## [Unreleased]

### Planned
- Slovak BankID endpoints support (SK URLs)
- Token refresh functionality
- Additional debug panel features (request/response raw data)
- Integration tests with BankID sandbox
- PHPStan level 8 compliance
- GitHub Actions CI/CD pipeline
- Multilingual README (EN/SK)
