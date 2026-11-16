# Code style and frontend localization

Read before writing PHP or JavaScript that shows language strings.

- **PHP**: Joomla Coding Standards - 4 spaces indentation, braces on new lines for classes/methods
- **JavaScript**: ES6+ with Babel transpilation, bundled via webpack
- **Guard clause**: `defined('_JEXEC') || die;` at top of PHP files
- **Frontend Localization**: Any language string used in JavaScript via `Joomla.Text._()` MUST be pushed to the frontend in `plugins/system/aitiny/src/Extension/PluginTrait/LanguageTrait.php` using `Text::script('LANGUAGE_KEY');`. Otherwise, the frontend will display the raw language key instead of the translated text. Exception: keys named `PLG_SYSTEM_AITINY_SIDECAR_JS_*` are pushed automatically by `LanguageTrait::pushSidecarTranslations()`, which reads the key names from the en-GB language file; use that prefix for every new JavaScript string of the AI overlay (sidecar).
