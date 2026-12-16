# Changelog

All notable changes to this package are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## 1.0.0 - 2026-12-16

### Added

- Numeric and alphanumeric one-time passcodes with configurable length and expiry.
- Database storage (`otp_codes` table) with HMAC-SHA256 hashed codes bound to
  identifier and purpose; plain codes are never stored.
- Constant-time verification, single use, purpose scoping and identifier normalisation.
- Maximum wrong attempts per code with a lockout per identifier and purpose.
- Generation rate limit per identifier and purpose.
- `OtpGenerated`, `OtpVerified` and `OtpFailed` events.
- `ValidOtp` validation rule with translatable messages.
- `OtpNotification` example mail notification.
- `Otp` facade and `otp:prune` command.
- Support for Laravel 12 and 13 on PHP 8.2+.
