=== WP DataBase Maker ===
Contributors: KyriakosGian
Tags: database, mysql, crud, custom tables, forms, blocks, rest-api
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create and manage custom MySQL tables with full CRUD, Gutenberg API v3 blocks, Interactivity API, REST API, and WordPress 7.x Abilities API support.

== Description ==

WP Database Maker allows you to create unlimited custom MySQL tables directly from your WordPress admin area. It is designed for developers and site owners who need to store structured custom data without bloating the default WordPress tables.

= Key Features =
* **Custom Database Tables:** Create tables with a `wpdm_` prefix, indexed system columns, and dynamic schema management.
* **Dynamic Field Types:** Supports text, textarea, number, integer, email, URL, date, image (Media Library attachment IDs with AVIF/HEIC & srcset support), dropdown, and checkbox.
* **Full CRUD & Bulk Actions:** Manage records easily with search, status moderation (Approved/Pending), and bulk Approve/Hide/Delete actions.
* **Gutenberg Blocks & Shortcodes:** Use native API v3 blocks (`Database Maker Table` & `Database Maker Form`) or classic `[database_maker]` and `[database_maker_form]` shortcodes.
* **Live Interactivity API:** Smooth client-side search, sorting, and pagination without full-page reloads.
* **REST API & WordPress 7.x Abilities API:** Full `/wp-json/wpdm/v1/` endpoints and read-only `wpdm/*` abilities for AI Connectors and automation workflows.
* **Backup & Restore + CSV Import/Export:** Portable JSON backups and UTF-8 CSV import/export with formula injection protection.
* **Security First:** `$wpdb->prepare()` with `%i` identifiers, POST-only state mutations with nonces, capability checks, honeypot & rate limiting, and CSS sanitization.

== Installation ==

1. Upload the `wp-database-maker` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to 'DB Maker' in the sidebar to start creating tables.

== Frequently Asked Questions ==

= Can I create multiple tables? =
Yes! You can create as many custom tables as you need.

= Where is the data stored? =
The data is stored in your WordPress MySQL database in separate tables with the `wpdm_` prefix.

= Is it compatible with WordPress 7.x and PHP 8.4+? =
Yes! Version 2.0.0 supports WordPress 6.5 through 7.2+ (including API v3 iframed blocks, Interactivity API, and Abilities API) and PHP 8.0 through 8.5.

== Screenshots ==

1. The main dashboard where you manage your custom tables.
2. The table creation interface with dynamic fields.
3. Frontend table display using blocks or shortcodes.

== Changelog ==

= 2.0.0 =
* Security hardening: fixed SQLi vector in column type alteration, added missing capability check on frontend status toggle, converted all state-changing actions to POST with nonces, added CSV formula injection protection, hardened CSS sanitization, safe redirects, and proxy-safe IP rate limiting + honeypot.
* Bug fixes: fixed WP_Error handling on form submit & CSV import, added wp_unslash(), preserved validation rules on create/restore, fixed multi-image media uploader, and added PHP 8.4/8.5 compatibility.
* Refactored admin area into modular controllers and separated templates; added Object Caching, conditional asset loading, and admin bulk actions + search.
* Added WordPress 7.x features: Gutenberg API v3 blocks (wpdm/table & wpdm/form), Interactivity API view module, REST API (/wp-json/wpdm/v1/), Abilities API integration, and attachment ID image rendering.

= 1.1.1 =
* Added JSON-based Backup & Restore system.
* Enhanced data validation for Email and URL fields.
* Fixed SQL injection vulnerability in uninstall.php.
* Improved metadata preservation.

= 1.0.0 =
* Initial stable release.
