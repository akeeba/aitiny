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
- **Production build**: `npm run build` (bundles and minifies, then runs `npm run build:css`)
- **AI overlay CSS**: `npm run build:css` compiles `media/scss/sidecar.scss` → `media/css/sidecar.css` (Dart Sass)
- **JavaScript tests**: `npm run test:js` (`node --test`, files in `tests/js/`)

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
- **Configuration**: JSON files in `plugins/system/aitiny/src/` (defaults.json, voices.json, styles.json, dream.json)
- **Scheduled Tasks**: `Extension/PluginTrait/SchedulerTrait.php` (Joomla's `TaskPluginTrait` in the system plugin; `TASKS_MAP` is a constant of `AITiny`, forms in `plugins/system/aitiny/forms/`) - Dream's routines `aitiny.dream` and `aitiny.dream.cli`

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
- `sidecar.js` → `sidecar.bundle.js` - AI overlay ("sidecar"): shell in `sidecar/overlay.js`, tabs in `sidecar/{ask,image,conversations}.js`
- `memory_profile.js` → `memory_profile.bundle.js` - Memory file controls (Reset button) on the AI Preferences tab of the user edit page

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
- **Frontend Localization**: Any language string used in JavaScript via `Joomla.Text._()` MUST be pushed to the frontend in `plugins/system/aitiny/src/Extension/PluginTrait/LanguageTrait.php` using `Text::script('LANGUAGE_KEY');`. Otherwise, the frontend will display the raw language key instead of the translated text. Exception: keys named `PLG_SYSTEM_AITINY_SIDECAR_JS_*` are pushed automatically by `LanguageTrait::pushSidecarTranslations()`, which reads the key names from the en-GB language file; use that prefix for every new JavaScript string of the AI overlay (sidecar).

## Testing

Two suites, both run by `composer test` (and `phing test`, which delegates to it):

- **Unit** — `composer test:unit` (or plain `phpunit`): offline, free, seconds. `tests/unit/`, configured by the root
  `phpunit.xml`; uses the global `phpunit` binary, never a project copy. The bootstrap stubs the few CMS classes the
  Library code touches (`tests/unit/Stubs/`). Text services are tested by swapping their protected
  `$requestProcessor` for `tests/unit/Support/FakeRequest`; image services through `createRequest()` (and
  `postMultipart()`, `downloadImage()`, `pause()`, `getTemporaryDirectory()`) overridden by
  `tests/unit/Support/RecordsImageHttp`.
- **E2E** — `composer test:integration` = `tests/integration/docker/run.sh`: a throwaway Joomla site in Docker with
  JCE and the built package, **live** AI providers (MiniMax, OpenAI, Google, Anthropic), PHPUnit over HTTP
  (`phpunit-integration.xml`, `tests/integration/src/Tests/`) then Playwright (`tests/browser/`). It costs money;
  see `tests/integration/README.md` for options, `.env` / 1Password setup and how to run one spec and one provider.

Rules that apply to both:

- A test for a **known bug** asserts the correct behaviour and is skipped with the issue number (PHPUnit
  `$this->knownBug(NN, '…')`, Playwright a `KNOWN_BUGS` entry → `test.fixme`). Fixing the bug means deleting the
  skip; the test then guards the fix. `AITINY_RUN_KNOWN_BUGS=1` runs them anyway, to watch one fail.
- Live failures fail the run. The only provider/feature pairs that do not run are the declared ones in
  `tests/integration/exemptions.json`, printed at the start of every run.
- Never assert exact AI wording; never put a request or reply body in an assertion message (it may carry an API key).

## Configuration Files

- `plugins/system/aitiny/aitiny.xml` - Plugin manifest and admin form fields
- `plugins/system/aitiny/src/defaults.json` - System prompts and preset actions (gen, proofread, friendly, professional, concise, alt)
- `plugins/system/aitiny/src/voices.json` - 20+ tone of voice presets
- `plugins/system/aitiny/src/styles.json` - Image generation style presets
- `plugins/system/aitiny/src/dream.json` - Dream's fixed prompts (not editable by site owners); the rules they state are enforced in PHP by `Library/Memory/MemoryDocument.php`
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
| add, change, translate or check language strings (`.ini` files) | `.claude/memory/joomla-language-files.md` — Joomla does not use a plain `parse_ini_file()` |
| add or change E2E or browser tests, or run the live suite | `.claude/memory/browser-tests.md` |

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
