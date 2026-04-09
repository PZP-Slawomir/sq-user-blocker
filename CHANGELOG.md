# Changelog

All notable changes to the SQ User Blocker plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.2] — 2026-04-08

### Added
- WooCommerce dependency enforcement at three levels: activation (`wp_die`), runtime (admin notice with install link), plugin list (red "Requires WooCommerce" label).
- Cart clearing on `wp_login` — if a blocked user adds products as guest and then logs in, the cart is emptied and the block message is displayed.

## [1.0.1] — 2026-04-08

### Added
- Dual blocking key: email + user ID — prevents bypass by changing account email.
- Email synchronisation on `profile_update` hook — block follows account email changes.
- New `SQUB_Database::is_user_blocked()` method matching by email OR user_id.
- New `SQUB_Database::sync_email_for_user()` method for email change tracking.

## [1.0.0] — 2026-04-08

### Added
- Admin panel under WooCommerce > User Blocker.
- AJAX user search (Select2 / selectWoo) by name or email.
- Custom block message per user (basic HTML supported).
- Configurable block period with start and optional end date (default: indefinite).
- Activate / deactivate / delete block actions with confirmation.
- Status badges in block list: Active, Inactive, Scheduled, Expired.
- Classic WooCommerce add-to-cart validation hook.
- Classic WooCommerce cart page and checkout validation.
- WooCommerce Blocks / Store API add-to-cart validation.
- WooCommerce Blocks / Store API checkout validation.
- Billing email validation at checkout — prevents bypass via guest checkout.
- Email-based blocking persistence — survives account deletion and re-registration.
- Automatic re-linking of blocks on `user_register` hook.
- HPOS (High-Performance Order Storage) compatibility declaration.
- Per-request caching of block lookups for performance.
- Full nonce, capability, sanitization, and escaping security layer.
- `uninstall.php` for clean removal of database table and options.
