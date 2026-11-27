# Architecture and configuration files

Read before adding or changing a provider, AJAX handler, trait, webpack entry point or configuration file.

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

## AJAX handlers must refuse guests themselves

`onAjaxAitiny` carries `#[AllowUnauthorizedAdministratorAccess]`, so Joomla's `com_ajax` guest refusal never applies:
every handler is reachable by a guest in both applications. A new handler checks authorisation itself (a feature access
level, a permission, or an explicit guest check) before doing anything, and gets a backend guest test. An anti-CSRF token
is not authentication: the login form gives a guest a valid one.

**Why:** `com_ajax` only refuses backend guests from Joomla 5.4.4 and 6.0.4, so without the attribute the same request
behaved differently across supported versions (gh-55).

**How to apply:** add the new task to `AjaxAccessTest` (or `SidecarAccessTest` for overlay tasks).

## Configuration Files

- `plugins/system/aitiny/aitiny.xml` - Plugin manifest and admin form fields
- `plugins/system/aitiny/src/defaults.json` - System prompts and preset actions (gen, proofread, friendly, professional, concise, alt)
- `plugins/system/aitiny/src/voices.json` - 20+ tone of voice presets
- `plugins/system/aitiny/src/styles.json` - Image generation style presets
- `plugins/system/aitiny/src/dream.json` - Dream's fixed prompts (not editable by site owners); the rules they state are enforced in PHP by `Library/Memory/MemoryDocument.php`
- `plugins/system/aitiny/media/joomla.asset.json` - Joomla Web Asset Manager config

## Joomla API routes (`APIRouteTrait`)

AITiny's API routes point at `com_aitiny`, which doesn't exist. `onAfterInitialiseDocument` answers them and closes the
app, so Joomla's `ApiDispatcher` never runs. Whatever `ApiDispatcher` does, AITiny must do itself: today that is the
"Access Web Services" (`core.api`) check, on the root asset, behind `method_exists($app, 'getActiveRoute')`. Joomla's
`ExceptionHandler` fires `onAfterInitialiseDocument` **again** while it renders an error, with the request still routed to
`com_aitiny`. The handler steps aside when it has already run, or when there is no logged-in user (the routes are never
public).

**Why:** without that guard, every error on these routes (Joomla's own 401 included) threw a second exception inside the
error page and came out as a bare HTML 500 (gh-58).

**How to apply:** any new check or handler step there throws a Joomla exception type the JSON:API renderer knows
(`NotAllowed` is 403, `AuthenticationFailed` is 401). Anything else renders as a JSON 500 "Internal server error",
whatever its code; that is why the trait rethrows the AJAX handlers' `RuntimeException` coded 403 as `NotAllowed`.
`WebServicesAccessTest` covers these routes.
