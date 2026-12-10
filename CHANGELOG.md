# Changelog

All notable changes to WP Database Maker will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-12-11

### Security
- **Fixed SQL Injection in Column DDL**: Strictly whitelisted `int_size` (`TINYINT`, `SMALLINT`, `MEDIUMINT`, `INT`, `BIGINT`) and unified column type resolution across `create_table()`, `add_column()`, and `modify_column_metadata()`, plus migrated identifier queries to `$wpdb->prepare( '... %i ...' )`.
- **Fixed Missing Capability Check**: Added `current_user_can( 'manage_options' )` enforcement to frontend status toggles and converted all state-changing actions (table deletion, row deletion/moderation, schema changes, style resets) from `GET` to nonce-protected `POST` forms.
- **Fixed Open Redirect / Host Header Injection**: Replaced raw `$_SERVER['HTTP_HOST']` + `wp_redirect()` calls with `wp_safe_redirect()` and `wp_get_referer()` / `home_url()`.
- **Hardened Rate Limiting & Spam Protection**: Stopped trusting spoofable proxy headers (`X-Forwarded-For`, `CF-Connecting-IP`) by default unless configured via `wpdm_trusted_proxies` filter; added honeypot field and `wpdm_verify_public_submission` filter hook for Turnstile/reCAPTCHA.
- **Hardened CSS Sanitization**: Whitelisted allowed `font_family` values, stripped unsafe CSS directives (`@import`, `expression()`, `javascript:`, `</style>`), and switched to `wp_add_inline_style()`.
- **CSV Formula Injection & Upload Validation**: Prefixed spreadsheet formula characters (`=`, `+`, `-`, `@`) on CSV export; added file size, extension, and upload checks on CSV import and JSON restore.
- **Safe Regex Compilation**: Validated custom regex patterns before saving to prevent PHP warnings and delimiter injection.

### Fixed
- **Validation Error Reporting**: Fixed `WP_Error` being treated as truthy on public form submissions, frontend editing, and CSV import (users now see the actual validation error message instead of a false success message).
- **Magic Slashes (`wp_unslash`)**: Properly unslashed `$_POST` and `$_GET` inputs across admin and frontend handlers so quotes and apostrophes save cleanly.
- **Required Zero Values**: Replaced `empty()` checks with strict empty checking so numeric `0` is accepted for required fields.
- **Schema Validation Metadata Persistence**: Preserved `validation` rules in MySQL column `COMMENT` metadata on `create_table()`, `add_column()`, `modify_column_metadata()`, and backup restore.
- **Type-Aware Search**: Applied `COLLATE utf8mb4_unicode_ci` only to text/varchar columns and safely cast non-string searchable columns with `CAST(%i AS CHAR)`.
- **Multi-Image Media Uploader**: Fixed singleton closure bug in `admin.js` when a table has multiple image fields.
- **Undefined `$field_label` Warning**: Fixed PHP 8.x warning when rendering image cells on the frontend.
- **PHP 8.4/8.5 Compatibility**: Added explicit `$escape` parameter to all `fputcsv()` / `fgetcsv()` calls and guarded `$_GET` loops with `is_scalar()`.
- **Complete Uninstall & Table Cleanup**: Deleting a table or uninstalling the plugin now removes all associated `wpdm_*` options and transients.

### Added
- **WordPress 7.x Gutenberg Blocks (`apiVersion: 3`)**: Added native `wpdm/table` and `wpdm/form` blocks with zero-build Editor UI, live `ServerSideRender` previews, and full compatibility with WordPress 7.1+ strictly iframed editors.
- **WordPress Interactivity API Support**: Added ES module (`blocks/table/view.js`) for live client-side search, sorting, and pagination without full-page reloads (with progressive fallback).
- **REST API (`/wp-json/wpdm/v1/`)**: Added endpoints for listing tables, inspecting schemas, and full record CRUD with permission callbacks and pagination headers.
- **WordPress 7.0+ Abilities API Integration**: Registered read-only, schema-driven abilities (`wpdm/list-tables`, `wpdm/get-table-schema`, `wpdm/query-records`) when `wp_register_ability()` is available.
- **Admin Bulk Actions & Search**: Added bulk Approve, Hide, and Delete actions plus admin search bar on the Records List screen.
- **Schema Validation Rules UI**: Added min/max length, min/max value, and regex pattern inputs directly in the Schema tab for both adding and editing fields.
- **Modern Image Attachment Support**: Image fields now store WordPress attachment IDs (with backward compatibility for legacy URLs), automatically leveraging AVIF/HEIC, `srcset`, and lazy loading.
- **CI Workflow**: Added GitHub Actions PHP 8.0–8.4 syntax lint & `block.json` validation workflow plus `composer.json` for WPCS checks.

### Changed
- **Modular Admin Architecture**: Refactored the ~3,000-line `class-wpdm-admin.php` into a slim orchestrator, 6 dedicated admin controllers (`includes/admin/`), and 9 separated view templates (`templates/admin/`). Removed obsolete dead file `includes/class-wpdm-admin-import-export.php`.
- **Performance & Caching**: Switched to conditional frontend asset loading (zero overhead on pages without tables/forms), added WordPress Object Cache (`wp_cache_*`) for table lists and schemas, streamed CSV exports in chunks, and added `idx_status` / `idx_created_at` indexes on newly created tables.
- Updated minimum WordPress requirement to **6.5+** (tested up to **7.2**).

---

## [1.1.1] - 2026-01-13

### Added
- **Backup & Restore System**
  - Schema-only backup (exports structure, metadata, styling)
  - Full backup (exports schema + all data)
  - JSON format for portability
  - Version compatibility checks
  - Restore with overwrite protection
  - Comprehensive validation
- **Data Validation Rules**
  - Email format validation (server-side + HTML5)
  - URL format validation (server-side + HTML5)
  - Min/max length validation for text/textarea fields
  - Min/max value validation for number/integer fields
  - Custom regex pattern validation with error messages
  - HTML5 validation attributes for instant feedback
- **Enhanced Security**
  - SQL injection fix in uninstall.php
  - Comprehensive nonce verification (25 actions)
  - Input validation on all field types
  - File upload validation for backup restore

### Fixed
- **SQL Injection**: Table name validation in uninstall.php
- **Validation**: Proper metadata preservation during restore

### Changed
- Moved Backup/Restore UI from Import/Export tab to Settings tab
- Improved error messages for validation failures
- Enhanced backup file structure with metadata

### Security
- Added table name validation in uninstall.php (regex pattern check)
- Comprehensive nonce verification audit completed
- All admin and frontend actions protected

---

## [1.0.0] - 2026-01-05

### Added
- Initial release of WP Database Maker
- Custom database table creation with flexible schema
- Dynamic field types (text, textarea, number, integer, date, URL, email, dropdown, checkbox)
- Frontend table display with search, sorting, and pagination
- Public submission forms for user-generated content
- Admin moderation system (approve, edit, hide, delete)
- Comprehensive styling system with organized sections:
  - Colors: Header, rows, borders, hover effects
  - Typography: Font family (9 options), custom sizes
  - Layout & Spacing: Border radius (0-50px)
  - Advanced: Custom CSS
- Native HTML5 color pickers for all color options
- Row hover color with smart contrast
- Styling for submission forms (consistent with tables)
- Smart button-based pagination:
  - First/Previous/Next/Last navigation
  - Smart ellipsis for large datasets
  - Disabled states for unavailable actions
  - Form-based navigation
- Click-to-copy shortcode functionality:
  - Table shortcode: `[database_maker table="slug"]`
  - Form shortcode: `[database_maker_form table="slug"]`
  - Visual feedback (📋 → ✓)
  - Fallback for older browsers
- Compact action buttons with consistent styling
- Status toggle (Approve/Hide) with visual indicators
- Reset to defaults functionality
- Optimized column widths in admin table list
- Responsive design for all screen sizes
- CSV Import/Export functionality:
  - UTF-8 encoding support
  - Duplicate handling (skip/update/fail)
  - Status control for imported records
  - Detailed import statistics
  - Error reporting
- Schema Management:
  - Add new fields dynamically
  - Edit existing fields
  - Remove fields (with confirmation)
  - Reorder fields (move up/down)

### Changed
- Improved table list layout with better column distribution
- Enhanced button styling across admin and frontend
- Extended styling to pagination and search elements
- Organized styling tab into logical sections

### Security
- Nonce verification on all forms
- Input sanitization and validation
- SQL injection protection via prepared statements
- XSS protection with output escaping
- Admin-only access to sensitive operations
- Capability checks (manage_options)

### Performance
- Removed jQuery dependency for faster load times
- Optimized CSS generation
- Efficient database queries with pagination
- Minimal JavaScript footprint
- Indexed database columns

### Developer
- Clean, maintainable code structure
- Comprehensive inline documentation
- Reusable CSS classes
- Scoped styling to prevent conflicts
- Action and filter hooks for extensibility
- WordPress Coding Standards compliance

---

## Version History

### [1.1.1] - 2026-01-13
- Added backup/restore system
- Added comprehensive data validation
- Fixed security issues
- Enhanced metadata preservation

### [1.0.0] - 2026-01-13
- Initial stable release
- Production-ready with full feature set
- Comprehensive documentation
- Professional UX/UI

---

## Upgrade Notice

### 1.1.1
**Important Update:** Adds backup/restore functionality and comprehensive data validation. Includes security fixes. Recommended for all users.

### 1.0.0
Initial release. No upgrade required.

---

## Contributing

We welcome contributions! Please see our [Contributing Guidelines](CONTRIBUTING.md) for details.

---

## Support

- **GitHub Issues**: [Report bugs](https://github.com/KyriakosGian/wp-database-maker/issues)
- **WordPress Forums**: [Get help](https://wordpress.org/support/plugin/wp-database-maker/)
- **Documentation**: [Read the docs](README.md)
