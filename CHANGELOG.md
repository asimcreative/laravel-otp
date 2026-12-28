# Changelog

All notable changes to this package are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## 1.2.0 - 2026-12-28

### Added

- Daily cap on generated codes: `rate_limit.max_codes_per_day` (`OTP_RATE_LIMIT_DAILY_MAX`, default `10`) limits how many codes one identifier can request for a purpose in any 24 hours, on top of the 10-minute window. Without it the windows added up: with the other defaults a patient attacker could make more than 1,700 guesses a day against one identifier; now it is about 40. `0` turns the cap off, and `clearRateLimit()` clears it too. Raised by a reader on dev.to.

### Changed

- An identifier that already requested 10 codes for a purpose in the last 24 hours now gets `OtpThrottledException`. Set `OTP_RATE_LIMIT_DAILY_MAX=0` to keep the old behaviour.
- README: the security notes and FAQ give the real number of guesses (4 per code stay under the lockout), and say that the limits count per identifier, so routes also need per-IP throttling.

## 1.1.0 - 2026-12-21

### Added

- Codes typed with Arabic (`٤٨٢٩١٣`) or Urdu (`۴۸۲۹۱۳`) digits are accepted.

### Fixed

- A correct code pasted with a no-break space, a zero-width space, a line break in the middle or an en dash was rejected and counted as a wrong attempt. These characters are now removed like ordinary spaces and dashes.
- `ValidOtp` no longer throws a `TypeError` (a 500 response) when the identifier it is given from the request is an array, as in `email[]=user@example.com`. The code is reported as invalid instead.
- `generate()` now rejects a per-call `expiryMinutes` below one minute instead of storing a code that is already expired, and an invalid length or expiry no longer uses up one of the codes allowed by the rate limit.

## 1.0.1 - 2026-12-16

### Security

- `check()` now locks the active code row before it reads the lockout state, so the lockout check and the attempt counter are decided under the same row lock. The lockout read itself is a locking read.
- Wrong attempts are counted with an atomic `attempts = attempts + 1` and the stored value is read back before deciding on a lockout, so a concurrent wrong attempt is never lost (this also holds on SQLite, which ignores `FOR UPDATE`).
- Added `SECURITY.md` with a private reporting address.

### Changed

- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet), removed the Packagist badges, noted the SQLite caveat.

## 1.0.0 - 2026-12-16

### Added

- Numeric and alphanumeric one-time passcodes with configurable length and expiry.
- Database storage (`otp_codes` table) with HMAC-SHA256 hashed codes bound to identifier and purpose; plain codes are never stored.
- Constant-time verification, single use, purpose scoping and identifier normalisation.
- Maximum wrong attempts per code with a lockout per identifier and purpose.
- Generation rate limit per identifier and purpose.
- `OtpGenerated`, `OtpVerified` and `OtpFailed` events.
- `ValidOtp` validation rule with translatable messages.
- `OtpNotification` example mail notification.
- `Otp` facade and `otp:prune` command.
- Support for Laravel 12 and 13 on PHP 8.2+.
