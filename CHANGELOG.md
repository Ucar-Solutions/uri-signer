# Changelog

## [3.0.0] - 2026-11-26
**Version 3.0.0 – PSR-20 clock instead of doganoo/di-services**

- BC break: `UriSignerService` and `ParameterSignerService` take a `Psr\Clock\ClockInterface` instead of `doganoo\DI\DateTime\DateTimeServiceInterface`; a signature is valid while its expiry is not before `ClockInterface::now()`.
- Requires `psr/clock` ^1.0; `doganoo/di-services` (and with it `ezyang/htmlpurifier`) is no longer required.

## [2.1.0] - 2026-11-26
**Version 2.1.0 – Reject tokens that were not made by this signer**

- `UriSignerService::verify()` accepts only tokens with subject `Signed URL` and a numeric expiry; the signature parameter must be a non-empty string.
- `ParameterSignerService::verify()` accepts only tokens with subject `Signed Payload`, a data object and a numeric expiry, and treats malformed tokens (`DomainException`, `InvalidArgumentException`) as invalid instead of throwing.

## [2.0.1] - 2025-09-24
**Version 2.0.1 – Bugfix**

## [2.0.0] - 2025-09-24
**Version 2.0.0 – Add ParameterSignerService which signs parameters only**

## [1.0.1] - 2024-12-27
**Version 1.0.1 – Bug Fix**

**Key Features:**

- **Updated composer.json description (PSR-15 to PSR-7)

## [1.0.0] - 2024-09-09
**Version 1.0.0 – Initial Release**

**Key Features:**

- **URI Signing:** Securely sign URIs to guarantee their integrity.
- **Signature Validation:** Validate signed URIs to confirm their authenticity.
- **Customizable Expiration:** Set expiration times for signed URIs, ensuring they are only valid for a specific duration.
- **HMAC-Based Security:** Uses industry-standard HMAC algorithms to sign and verify URIs.
