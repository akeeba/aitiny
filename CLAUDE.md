# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

AITiny is a Joomla 5.1+ system plugin that integrates generative AI capabilities into Joomla's TinyMCE and JCE editors. It supports 14+ AI service providers (OpenAI, Anthropic, Google, Mistral, etc.) and custom OpenAI-compatible endpoints for content generation, proofreading, rewriting, alt text generation, and image generation.

## Build Commands

### Frontend (JavaScript/TinyMCE plugin)
```bash
npm install          # Install dependencies
npm run dev          # Development build (webpack)
npm run build        # Production build (minified)
```
Output goes to `plugins/system/aitiny/media/js/`.

### Backend (PHP)
```bash
composer install     # Install dependencies
```

### Packaging
```bash
phing git            # Create distribution package
```
Requires sibling directory `../buildfiles/` with shared Phing scripts.

## Architecture

### Backend Structure (PHP 8.1+)
- **Main plugin**: `plugins/system/aitiny/src/Extension/AITiny.php` - extends CMSPlugin with 11 feature traits
- **AI Services**: `plugins/system/aitiny/src/Library/AIService/` - implementations for each provider (OpenAI, Anthropic, Google, etc.)
- **Image Services**: `plugins/system/aitiny/src/Library/ImageService/` - DALL-E, Gemini, Flux, A1111, etc.
- **AJAX Handlers**: `plugins/system/aitiny/src/Extension/AjaxHandler/` - Proxy, Generate, Image, Models, Altgen
- **CLI Commands**: `plugins/system/aitiny/src/Extension/CliCommand/` - ImageGenerate, ImageEdit, ImageStyles
- **Configuration**: JSON files in `plugins/system/aitiny/src/` (defaults.json, voices.json, styles.json)

Namespace: `Akeeba\Plugin\System\AITiny\`

### Frontend Structure (ES6+)
Source: `plugins/system/aitiny/media/src/`

Webpack entry points (5 bundles):
- `app.js` → `main.bundle.js` - Main TinyMCE plugin
- `mediaaltgen.js` → `altgen.bundle.js` - Alt text generation for media manager
- `mediaimagegen.js` → `imagegen.bundle.js` - Image generation for media manager
- `fields/model_field.js` → `model_field.bundle.js` - Model selection form field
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

## Testing

No automated tests currently. For manual verification of Library classes, mock Joomla dependencies:
```php
if (!defined('_JEXEC')) define('_JEXEC', 1);
// Mock Text, Factory, etc. as needed
```

## Configuration Files

- `plugins/system/aitiny/aitiny.xml` - Plugin manifest and admin form fields
- `plugins/system/aitiny/src/defaults.json` - System prompts and preset actions (gen, proofread, friendly, professional, concise, alt)
- `plugins/system/aitiny/src/voices.json` - 20+ tone of voice presets
- `plugins/system/aitiny/src/styles.json` - Image generation style presets
- `plugins/system/aitiny/media/joomla.asset.json` - Joomla Web Asset Manager config
