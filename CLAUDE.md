# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

SQ User Blocker is a WordPress/WooCommerce plugin that allows store administrators to block specific customers from adding products to cart. Blocks are tied to email addresses (not just user IDs), surviving account deletion and re-registration. The plugin supports both Classic WooCommerce and Block-based (Store API) checkout flows.

## Development Environment

This is a standard WordPress plugin — no build step, no package manager, no tests. To develop:

1. Symlink or copy the `sq-user-blocker` directory into a WordPress installation's `wp-content/plugins/`.
2. Activate WooCommerce first (hard dependency), then activate this plugin.
3. Admin UI is at **WooCommerce > User Blocker** (`admin.php?page=squb-user-blocker`).

## Architecture

The plugin uses a flat class structure with the `SQUB_` prefix. All classes are in `includes/`.

**Bootstrap flow** (`sq-user-blocker.php`):
- `class-squb-database.php` is loaded immediately (needed for activation hook).
- All other classes are loaded inside the `plugins_loaded` action, after confirming WooCommerce is active.
- `SQUB_Admin` and `SQUB_Ajax` are instantiated only in `is_admin()` context.
- `SQUB_Blocker` is always instantiated (handles frontend validation hooks).

**Class responsibilities:**
- `SQUB_Database` — static-only class. Custom table `{prefix}_squb_blocks` with `dbDelta` for creation/upgrades. All SQL queries are here. Versioned via `squb_db_version` option.
- `SQUB_Blocker` — hooks into WooCommerce validation at multiple points: add-to-cart, cart page, checkout (classic + Store API). Also handles user lifecycle events (`wp_login`, `user_register`, `profile_update`) to enforce blocks and keep email/user_id in sync.
- `SQUB_Admin` — registers the WooCommerce submenu page, renders the form and blocks table, handles POST/GET actions (save, delete, toggle) with nonce verification.
- `SQUB_Ajax` — single endpoint `squb_search_users` returning Select2-compatible JSON for the user search field.

**Blocking logic (dual-key system):**
- Blocks match by `email OR user_id` for logged-in users (`is_user_blocked`).
- Blocks match by `email` only for guest checkout (`is_email_blocked`).
- On `profile_update`, the stored email is synced to prevent bypass via email change.
- On `user_register`, existing blocks are re-linked to the new user_id.
- On `wp_login`, a blocked user's cart is emptied.

**Frontend assets** (`assets/`):
- `squb-admin.js` — jQuery-based; initializes selectWoo for user search, client-side form validation, delete confirmation.
- `squb-admin.css` — admin form and status badge styles.
- Both depend on WooCommerce's bundled `selectWoo` and `woocommerce_admin_styles`.

## Key Conventions

- All database access goes through `SQUB_Database` static methods — no direct `$wpdb` calls in other classes.
- Security: every admin action requires `manage_woocommerce` capability + nonce verification. AJAX uses `check_ajax_referer`.
- The plugin declares HPOS compatibility via `FeaturesUtil::declare_compatibility`.
- Text domain: `sq-user-blocker`. All user-facing strings are wrapped in `__()` / `esc_html_e()`.
- `uninstall.php` drops the custom table and deletes the `squb_db_version` option.
- Block status is computed at display time from `is_active` + date range (Active/Inactive/Scheduled/Expired) — not stored as a separate column.
- Per-request caching in `SQUB_Blocker::$current_user_block` avoids repeated DB lookups within a single request.
