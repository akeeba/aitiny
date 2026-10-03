# AGENTS.md

This file provides guidance to coding agents when working with code in this repository.

## Project Overview

AITiny is a Joomla 5.4 to 6.2 system plugin that integrates generative AI capabilities into Joomla's TinyMCE and JCE editors. It supports 14+ AI service providers (OpenAI, Anthropic, Google, Mistral, etc.) and custom OpenAI-compatible endpoints for content generation, proofreading, rewriting, alt text generation, image generation, and image editing.

## Build & Configuration Instructions

AITiny consists of a PHP-based Joomla plugin and a set of JavaScript-based TinyMCE and JCE plugins.

#### Prerequisites
- **PHP 8.1+**
- **Node.js & npm**
- **Composer**
- **Phing** (for packaging)

#### Frontend Development (TinyMCE and JCE Plugins)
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

## Architecture

### Backend Structure (PHP 8.1+)
- **Main plugin**: `plugins/system/aitiny/src/Extension/AITiny.php` - extends CMSPlugin and composes the feature traits in `Extension/PluginTrait/`
- **AI Services**: `plugins/system/aitiny/src/Library/AIService/` - implementations for each provider (OpenAI, Anthropic, Google, etc.)
- **Image Services**: `plugins/system/aitiny/src/Library/ImageService/` - DALL-E, Gemini, Flux, A1111, etc.
- **AJAX Handlers**: `plugins/system/aitiny/src/Extension/AjaxHandler/` - Proxy, Generate, Image, ImagePrompt, Models, Altgen, Metagen
- **CLI Commands**: `plugins/system/aitiny/src/Extension/CliCommand/` - ImageGenerate, ImageEdit, ImageStyles
- **Configuration**: JSON files in `plugins/system/aitiny/src/` (defaults.json, voices.json, styles.json)

Namespace: `Akeeba\Plugin\System\AITiny\`

### Frontend Structure (ES6+)
Source: `plugins/system/aitiny/media/src/`

Webpack entry points (defined in `webpack.config.js`):
- `app.js` → `main.bundle.js` - Main TinyMCE plugin
- `mediaaltgen.js` → `altgen.bundle.js` - Alt text generation for media manager
- `mediaimagegen.js` → `imagegen.bundle.js` - Image generation for media manager
- `mediaimageedit.js` → `imageedit.bundle.js` - Image editing for media manager
- `fields/model_field.js` → `model_field.bundle.js` - Model selection form field
- `metagen.js` → `metagen.bundle.js` - Meta description and keywords generation
- `jce.js` → `jce.bundle.js` - JCE editor integration

Key modules: `plugin.js` (core), `modal.js` (dialogs), `api.js` (backend communication), `cleanText.js` (sanitization)

External dependency: `editor-api` (Joomla's editor module)

### Key Patterns
- **Service Factory**: `AIServiceFactory` and `ImageServiceFactory` for dynamic provider instantiation
- **Plugin Traits**: Modular traits for web assets, script options, TinyMCE integration, access control, JCE support
- **AJAX Handlers**: Abstract handler pattern with interface for request processing

## Code Style

- **PHP**: Joomla Coding Standards - 4 spaces indentation, braces on new lines for classes/methods
- **JavaScript**: ES6+ with Babel transpilation, bundled via webpack
- **Guard clause**: `defined('_JEXEC') || die;` at top of PHP files
- **Frontend Localization**: Any language string used in JavaScript via `Joomla.Text._()` MUST be pushed to the frontend in `plugins/system/aitiny/src/Extension/PluginTrait/LanguageTrait.php` using `Text::script('LANGUAGE_KEY');`. Otherwise, the frontend will display the raw language key instead of the translated text.

## Testing

No automated tests currently. For manual verification of Library classes, mock Joomla dependencies:
```php
if (!defined('_JEXEC')) define('_JEXEC', 1);
// Mock Text, Factory, etc. as needed
```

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

### Guidelines for New Tests
- **Frontend**: Use a browser-based testing environment or Jest if integrated later.
- **Backend**: Focus on testing the `Library` classes in `plugins/system/aitiny/src/Library`. Mock Joomla CMS dependencies (like `Text`, `Factory`, etc.) when running unit tests.

## Configuration Files

- `plugins/system/aitiny/aitiny.xml` - Plugin manifest and admin form fields
- `plugins/system/aitiny/src/defaults.json` - System prompts and preset actions (gen, proofread, friendly, professional, concise, alt)
- `plugins/system/aitiny/src/voices.json` - 20+ tone of voice presets
- `plugins/system/aitiny/src/styles.json` - Image generation style presets
- `plugins/system/aitiny/media/joomla.asset.json` - Joomla Web Asset Manager config

## Git: commit and tag outside the sandbox

Commits and tags are always signed, with a key held in 1Password. The 1Password signing agent is reached
over a local socket that agent sandboxes do not expose, so a sandboxed `git commit` or `git tag` **always**
fails (e.g. `error: 1Password: Could not connect to socket. Is the agent running?`).

Run every `git commit` and `git tag` **outside the sandbox from the first attempt** — in Claude Code with
`dangerouslyDisableSandbox: true`, in other harnesses with their equivalent unsandboxed / escalated
execution. Do not try the sandboxed form first, do not diagnose the failure, and never work around it
with `--no-gpg-sign`, `-c commit.gpgsign=false` or unsigned tags.

## Project memory

Project memory lives in `.claude/memory/`, committed with the code, so that it is shared across machines
and across agentic harnesses (Claude Code, Codex, Qwen Code, Kimi Code, Junie, …). Read the relevant file
**before** starting work that matches its trigger:

| Before you… | Read |
|---|---|
| add, change or translate language strings, or add a new language | `.claude/memory/translation-flow.md` |

### Recording new memories

This is the **default and only** place for project memory. Do not write memories for this project to a
harness's private memory store (such as Claude Code's auto-memory under `~/.claude/projects/`); write
them here instead:

- Add to the existing topic file when one fits; otherwise create a new kebab-case `.md` file named after
  the topic, and add a row for it to the table above with a concrete trigger.
- Plain Markdown, no frontmatter. State the rule, then **Why:** (the reason or incident behind it) and
  **How to apply:**. Link related files with relative Markdown links.
- Don't record what the code, Git history or an existing `AGENTS.md` already says — update that
  `AGENTS.md` instead when the rule belongs there. Remove or correct entries that turn out wrong.
- These files are committed: no secrets, credentials, customer data or personal details.
