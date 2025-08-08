# Theme JSON Editor

Edit any theme's `theme.json` with JSON+schema validation, backups via revisions, and import/export — from **Appearance → Theme JSON Editor**.

## Install
1. Copy this folder to `wp-content/plugins/theme-json-editor/`
2. Activate **Theme JSON Editor**
3. Open **Appearance → Theme JSON Editor**

## Features
- **CodeMirror editor** with JSON validation and syntax highlighting
- **Schema warnings panel** - dedicated sidebar for validation errors
- **Create-if-missing flow** - create theme.json files on demand
- **Import/Export** - backup and restore theme.json files
- **Infinite backups** - automatic revisions stored in database (Not yet implemented)

## Usage
1. **Select a theme** from the dropdown (defaults to active theme)
2. **Edit JSON** in the CodeMirror editor
3. **View schema warnings** in the right sidebar
4. **Save changes** with automatic backup creation
5. **Import/Export** for backup and sharing

## Development

### PHP CodeSniffer
```bash
# Install dependencies
composer install

# Run PHPCS
./vendor/bin/phpcs --standard=phpcs.xml.dist .

# Auto-fix issues
./vendor/bin/phpcbf --standard=phpcs.xml.dist .
```

### WordPress Coding Standards
The plugin follows WordPress Coding Standards:
- **WordPress-Core** - Core WordPress standards
- **WordPress-Extra** - Extended WordPress standards
