# Code style and frontend localization

Read before writing PHP or JavaScript.

- **PHP**: Joomla Coding Standards - 4 spaces indentation, braces on new lines for classes/methods
- **JavaScript**: ES6+ with Babel transpilation, bundled via webpack
- **Guard clause**: `defined('_JEXEC') || die;` at top of PHP files
- **Frontend Localization**: Any language string used in JavaScript via `Joomla.Text._()` MUST be pushed to the frontend in `plugins/system/aitiny/src/Extension/PluginTrait/LanguageTrait.php` using `Text::script('LANGUAGE_KEY');`. Otherwise, the frontend will display the raw language key instead of the translated text. Exception: keys named `PLG_SYSTEM_AITINY_SIDECAR_JS_*` are pushed automatically by `LanguageTrait::pushSidecarTranslations()`, which reads the key names from the en-GB language file; use that prefix for every new JavaScript string of the AI overlay (sidecar).

## Hand-built `.dropdown-menu` elements

A menu which uses Bootstrap's `.dropdown-menu` styling but has no `data-bs-toggle="dropdown"` button must handle
Escape, Arrow Up and Arrow Down in a capture listener on `window`, added while the menu is open, and call
`stopPropagation()` there. See `onMenuKeyDown()` in `plugins/system/aitiny/media/src/sidecar/copy.js`.

**Why:** Bootstrap's dropdown plugin listens for those keys in any `.dropdown-menu` with a capture listener on
`document`, so a listener on the menu runs too late to consume them. Without a toggle button it throws
`Cannot read properties of undefined (reading 'parentNode')` (#54).

**How to apply:** test all three keys with the focus inside the open menu in a browser spec, whose page problem check
catches the exception.
