# Changelog

All notable changes to WP Database Maker will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
