### Project Guidelines - AITiny

This document provides project-specific information for developers working on the AITiny Joomla plugin.

---

### 1. Build & Configuration Instructions

AITiny consists of a PHP-based Joomla plugin and a JavaScript-based TinyMCE plugin.

#### Prerequisites
- **PHP 8.1+**
- **Node.js & npm**
- **Composer**
- **Phing** (for packaging)

#### Frontend Development (TinyMCE Plugin)
The frontend assets are located in `plugins/system/aitiny/media/src`. We use Webpack for bundling.

- **Install dependencies**: `npm install`
- **Development build**: `npm run dev` (bundles in development mode)
- **Production build**: `npm run build` (bundles and minifies)

The output is generated into `plugins/system/aitiny/media/js`.

#### PHP Development (Joomla Plugin)
Dependencies are managed via Composer.

- **Install dependencies**: `composer install`
- **Autoloading**: The project uses PSR-4 autoloading mapped to `Akeeba\Plugin\System\AITiny\` in `plugins/system/aitiny/src`.

#### Packaging
The project uses Phing for creating distribution packages.
- **Build package**: `phing git`
Note: This requires a sibling directory `../buildfiles/` containing shared Phing build scripts as defined in `build.xml`.

---

### 2. Testing Information

#### PHP Testing
The project is set up for PHPUnit. While not pre-installed in all environments, tests should be added to a `tests` directory (to be created) and follow PSR-4 standards.

**Manual Verification Example:**
You can verify core logic using simple scripts that mock the Joomla environment.

```php
<?php
// Example: verify_logic.php
require_once 'vendor/autoload.php';

// Mock Joomla's defined check
if (!defined('_JEXEC')) {
    define('_JEXEC', 1);
}

// Mock Joomla's Text class if running outside Joomla
if (!class_exists('Joomla\CMS\Language\Text')) {
    class Text {
        public static function _($string) { return $string; }
    }
}

use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;

$prompt = ToneOfVoice::getPrompt('concise');
if ($prompt) {
    echo "Logic verified!\n";
}
```

#### Guidelines for New Tests
- **Frontend**: Use a browser-based testing environment or Jest if integrated later.
- **Backend**: Focus on testing the `Library` classes in `plugins/system/aitiny/src/Library`. Mock Joomla CMS dependencies (like `Text`, `Factory`, etc.) when running unit tests.

---

### 3. Additional Development Information

#### Code Style
- **PHP**: Follow Joomla Coding Standards. Use 4 spaces for indentation, braces on new lines for classes and methods, and underscore-prefixed global checks (`defined('_JEXEC') || die;`).
- **JavaScript**: Modern ES6+ syntax is used in `media/src`. Webpack and Babel handle transpilation for Joomla/TinyMCE compatibility.
- **Naming**: Use CamelCase for PHP classes and filenames. Use lowercase for Joomla-specific folders (`tmpl`, `src`, `services`).

#### Project Structure Highlights
- `plugins/system/aitiny/src/Library/AIService`: Contains implementations for various AI providers (OpenAI, Anthropic, etc.).
- `plugins/system/aitiny/src/voices.json`: Configuration for AI tones of voice.
- `plugins/system/aitiny/media/src/plugin.js`: The main entry point for the TinyMCE plugin.
