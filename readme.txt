=== WP DataBase Maker ===
Contributors: KyriakosGian
Tags: database, mysql, crud, custom tables, forms
Requires at least: 6.0
Tested up to: 6.4
Requires PHP: 8.0
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A powerful WordPress plugin for creating and managing custom database tables with a professional interface, data validation, and backup capabilities.

== Description ==

WP Database Maker allows you to create unlimited custom MySQL tables directly from your WordPress admin area. It's designed for developers and site owners who need to store custom data without bloating the default WordPress tables.

= Key Features =
* **Custom Database Tables:** Create tables with a `wpdm_` prefix.
* **Dynamic Field Types:** Supports text, number, email, URL, dropdown, and more.
* **Full CRUD:** Manage your data (Create, Read, Update, Delete) easily.
* **Frontend Display:** Use the `[database_maker]` shortcode to show your data.
* **Public Forms:** Collect data from users with the `[database_maker_form]` shortcode.
* **Backup & Restore:** Export your schema and data to JSON files.
* **Security First:** Built-in SQL injection protection and Nonce verification.

== Installation ==

1. Upload the `wp-database-maker` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to 'DB Maker' in the sidebar to start creating tables.

== Frequently Asked Questions ==

= Can I create multiple tables? =
Yes! You can create as many custom tables as you need.

= Where is the data stored? =
The data is stored in your WordPress MySQL database in separate tables with the `wpdm_` prefix.

== Screenshots ==

1. The main dashboard where you manage your custom tables.
2. The table creation interface with dynamic fields.
3. Frontend table display using shortcodes.

== Changelog ==

= 1.1.1 =
* Added JSON-based Backup & Restore system.
* Enhanced data validation for Email and URL fields.
* Fixed SQL injection vulnerability in uninstall.php.
* Improved metadata preservation.

= 1.0.0 =
* Initial stable release.