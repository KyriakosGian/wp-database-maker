# WP Database Maker

[![WordPress Plugin Version](https://img.shields.io/badge/version-2.0.0-blue.svg)](https://github.com/KyriakosGian/wp-database-maker)
[![WordPress Compatibility](https://img.shields.io/badge/wordpress-6.5%E2%80%937.2%2B-blue.svg)](https://wordpress.org/)
[![PHP Version](https://img.shields.io/badge/php-8.0%E2%80%938.5-purple.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPL--2.0%2B-green.svg)](LICENSE)

A powerful WordPress plugin for creating and managing custom database tables with a beautiful frontend interface, comprehensive validation, and backup/restore capabilities.

![Main Dashboard](wp-database-maker/assets/screenshot-1.png)

## 🚀 Features

### Core Functionality
- **Custom Database Tables** - Create unlimited custom tables with flexible schema
- **Dynamic Field Types** - Support field types: text, textarea, number, integer, email, URL, dropdown, checkbox
- **Full CRUD Operations** - Complete Create, Read, Update, Delete functionality
- **Data Validation** - Comprehensive server-side and client-side validation
- **Frontend Display** - Beautiful, responsive tables with search, sorting, and pagination
- **User Submissions** - Public submission forms for user-generated content
- **Admin Moderation** - Approve, edit, hide, or delete user submissions

![Admin Moderation](wp-database-maker/assets/screenshot-2.png)

### Advanced & WordPress 7.x Features
- **Gutenberg API v3 Blocks** - Native `Database Maker Table` (`wpdm/table`) and `Database Maker Form` (`wpdm/form`) blocks with live preview and WP 7.1+ iframed editor support
- **Interactivity API** - Live search, column sorting, and pagination without full-page reloads
- **REST API (`/wp-json/wpdm/v1/`)** - Full endpoints for tables, schemas, and record CRUD
- **WordPress 7.0+ Abilities API** - Exposes `wpdm/list-tables`, `wpdm/get-table-schema`, and `wpdm/query-records` for core AI Connectors & automation
- **Bulk Actions & Admin Search** - Bulk Approve, Hide, and Delete records with search in the admin panel
- **Backup & Restore** - JSON-based backup system for schema, validation rules, styling, and data
- **Import/Export** - UTF-8 CSV import/export with formula injection protection
- **Schema Management** - Add, edit, remove, and reorder fields dynamically with validation rules
- **Styling System** - Full customization of colors, fonts, spacing, and sanitized custom CSS
- **Validation Rules** - Email/URL format, min/max length, min/max values, regex patterns
- **Modern Media Support** - Stores WordPress attachment IDs (with legacy URL fallback) for AVIF/HEIC, `srcset`, and lazy loading

![Backup & Restore](wp-database-maker/assets/screenshot-3.png)

### Professional UX
- **Responsive Design** - Works perfectly on all devices
- **Smart Pagination** - Button-based navigation with ellipsis for large datasets
- **Click-to-Copy Shortcodes** - Instant shortcode copying with visual feedback
- **Color Pickers** - Native HTML5 color pickers for styling
- **Row Hover Effects** - Custom hover colors for better UX
- **Compact Action Buttons** - Streamlined interface

![Frontend Display](wp-database-maker/assets/screenshot-4.png)

## 📦 Installation

### Automatic Installation (WordPress.org)
1. Go to WordPress Admin → Plugins → Add New
2. Search for "WP Database Maker"
3. Click "Install Now" and then "Activate"

### Manual Installation
1. Download the plugin ZIP file
2. Go to WordPress Admin → Plugins → Add New
3. Click "Upload Plugin" and select the ZIP file
4. Click "Install Now" and then "Activate"

### From GitHub
```bash
cd wp-content/plugins/
git clone https://github.com/KyriakosGian/wp-database-maker.git
```
Then activate the plugin from WordPress Admin → Plugins.

## 🎯 Quick Start

### 1. Create a Table

1. Navigate to **WP Database Maker** in WordPress admin
2. Click **Create New Table**
3. Enter a table slug (e.g., `customers`)
4. Add fields:
   - **Name:** customer_name, **Type:** Text, **Required:** Yes
   - **Name:** email, **Type:** Email, **Required:** Yes
   - **Name:** phone, **Type:** Text
5. Click **Create Table**

### 2. Display the Table

Add this shortcode to any page or post:

```
[database_maker table="customers"]
```

### 3. Add a Submission Form

Allow users to submit data:

```
[database_maker_form table="customers"]
```

## 📖 Documentation

### Field Types

| Type | Description | Validation |
|------|-------------|------------|
| **Text** | Single-line text | Min/max length, regex pattern |
| **Textarea** | Multi-line text | Min/max length |
| **Number** | Decimal numbers | Min/max values |
| **Integer** | Whole numbers | Min/max values |
| **Email** | Email addresses | Format validation |
| **URL** | Web addresses | Format validation |
| **Date** | Calendar dates (`YYYY-MM-DD`) | Date format validation |
| **Image** | Media Library attachment ID or URL | Attachment ID / URL validation |
| **Dropdown** | Select options | Custom options |
| **Checkbox** | Boolean values | True/false |

### Validation Rules

Set validation rules when creating/editing fields:

- **Email/URL Format** - Automatic format validation
- **Min/Max Length** - For text and textarea fields
- **Min/Max Values** - For number and integer fields
- **Regex Pattern** - Custom validation patterns with error messages

### Styling Options

Access styling from: **Manage Table → Styling Tab**

#### Colors
- Header Background & Text
- Row Even & Odd colors
- Border Color
- Row Hover Color

#### Typography
- Font Family (9 options: Arial, Helvetica, Georgia, etc.)
- Header Font Size
- Row Font Size

#### Layout
- Border Radius (0-50px)
- Custom CSS for advanced styling

### Backup & Restore

**Location:** Settings Tab

#### Schema Backup
- Exports table structure, field definitions, metadata, and styling
- File size: ~10-50 KB
- Use case: Transfer table structure to another site

#### Full Backup
- Exports everything including all records
- File size: Depends on data volume
- Use case: Complete backup before major changes

#### Restore
- Upload JSON backup file
- Option to overwrite existing table
- Validates compatibility before restore

### Import/Export (CSV)

**Location:** Import/Export Tab

#### Export
- Download all table data as CSV
- UTF-8 encoding
- Options to include system fields and pending records

#### Import
- Upload CSV file with auto-conversion to UTF-8
- Duplicate handling: Skip, Update, or Fail
- Status control for imported records
- Detailed import statistics

## 🔧 Advanced Usage

### Shortcode Parameters & Blocks

#### Display Table
```
[database_maker table="slug" per_page="10" interactive="true"]
```
Or insert the native **Database Maker Table** (`wpdm/table`) Gutenberg block.

#### Submission Form
```
[database_maker_form table="slug"]
```
Or insert the native **Database Maker Form** (`wpdm/form`) Gutenberg block.
![Submission Form](wp-database-maker/assets/screenshot-5.png)

### Schema Management

**Add Field:**
1. Go to Manage Table → Schema Tab
2. Click "Add New Field"
3. Configure field properties
4. Click "Add Field"

**Edit Field:**
- Click edit icon next to field name
- Modify properties
- Save changes

**Reorder Fields:**
- Use ↑ ↓ arrows to change field order
- Changes reflect immediately in frontend

**Remove Field:**
- Click × icon next to field name
- Confirm deletion
- ⚠️ Warning: This permanently deletes the column and all its data

## 🛡️ Security

- ✅ **CSRF Protection** - Nonce verification on all actions
- ✅ **SQL Injection Protection** - Prepared statements for all queries
- ✅ **XSS Protection** - Output escaping on all user data
- ✅ **Input Validation** - Comprehensive server-side validation
- ✅ **Capability Checks** - Admin-only access to sensitive operations

## ⚡ Performance

- Optimized database queries with pagination
- No jQuery dependency (Vanilla JavaScript)
- Minimal CSS/JS footprint
- Efficient data handling for large datasets

## 🔄 Requirements

- **WordPress:** 6.5 or higher (tested up to 7.2+)
- **PHP:** 8.0 or higher (PHP 8.3–8.5 compatible)
- **MySQL:** 5.7+ or MariaDB 10.2+

## 📝 Changelog

See [CHANGELOG.md](CHANGELOG.md) for detailed version history.

## 🤝 Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📄 License

This project is licensed under the GPL v2 or later - see the [LICENSE](LICENSE) file for details.

## 👤 Author

**Kyriakos Gian**
- GitHub: [@KyriakosGian](https://github.com/KyriakosGian)

## 🙏 Support

If you find this plugin helpful, please consider:
- ⭐ Starring the repository
- 🐛 Reporting bugs
- 💡 Suggesting new features
- 📖 Improving documentation

## 📸 Screenshots

1. **Admin Dashboard** - Table list with quick actions
2. **Create Table** - Intuitive table creation interface
3. **Field Management** - Add, edit, and reorder fields
4. **Data Management** - View and manage records
5. **Styling Options** - Comprehensive customization
6. **Frontend Display** - Beautiful, responsive tables
7. **Submission Form** - User-friendly public forms
8. **Backup/Restore** - JSON-based backup system

## 🗺️ Roadmap

- [x] Bulk actions for records
- [x] REST API endpoints (`/wp-json/wpdm/v1/`)
- [x] Gutenberg API v3 blocks & Interactivity API
- [x] WordPress 7.x Abilities API integration
- [ ] Advanced multi-column search filters
- [ ] Export to Excel (XLSX)
- [ ] Audit trail logging
- [ ] Multi-language translation packs (.pot/.po)

## ❓ FAQ

### Can I create multiple tables?
Yes! Create unlimited custom tables with different schemas.

### Is the data stored in WordPress database?
Yes, tables are created in the same database with a `wpdm_` prefix.

### Can users submit data from the frontend?
Yes, use the `[database_maker_form]` shortcode for public submissions.

### How do I backup my data?
Use the Backup feature in Settings tab to create JSON backups.

### Can I customize the styling?
Yes, comprehensive styling options available in the Styling tab.

### Is it compatible with page builders?
Yes, shortcodes work with all major page builders (Elementor, Divi, etc.).

## 🐛 Bug Reports

Found a bug? Please [open an issue](https://github.com/KyriakosGian/wp-database-maker/issues) with:
- WordPress version
- PHP version
- Steps to reproduce
- Expected vs actual behavior

## 💬 Support

For support and questions:
- GitHub Issues: [Report a bug](https://github.com/KyriakosGian/wp-database-maker/issues)
- WordPress.org Forums: [Get help](https://wordpress.org/support/plugin/wp-database-maker/)

---

**Made with ❤️ for the WordPress community**
