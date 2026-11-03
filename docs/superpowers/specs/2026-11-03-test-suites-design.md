# Unit and E2E test suites

Implements GitHub issue #36.

## Intent

AITiny grew from a proof of concept into a product with no automated tests. Bugs reach users and come back as
support tickets or GitHub issues, or the maintainer finds them by hand. The goal is a safety net for **AITiny's own
code**: request building, response parsing, configuration handling, AJAX handlers, and the editor and media-manager
integrations. Tests run before every release, and while a feature is added or a bug is fixed.

Model quirks are explicitly **not** the target. A user picking a model that can't return JSON (the most recent support
ticket was GPT-4-Turbo on a JSON-returning feature) is not something tests should chase.

## Goals

1. **Unit tests** (offline, free, fast) covering at the very least the AI service library: for every text provider
   and every image provider, the exact request sent (path, method, headers, payload) and parsing of success and
   error responses. Plus whatever else is cheaply testable in isolation (see "Unit test scope").
2. **E2E tests** following the company conventions (`e2e-tests` and `browser-tests` skills): a throwaway Docker
   Joomla site installed unattended, AITiny configured programmatically, a small PHPUnit-over-HTTP layer, and
   Playwright driving real Chromium through every built-in feature **and** a custom tool, against **live** AI
   providers.
3. Both suites reachable through `composer test` and `phing test`, per the `project-conventions` skill.

## Non-goals

- Coverage of model-specific behaviour (which model supports which parameter, JSON mode quirks).
- Live E2E coverage of the CLI image commands and the Joomla API endpoints. The maintainer uses them, users have not
  adopted them yet. They get unit coverage of their library logic only.
- JavaScript unit tests (Jest, jsdom, happy-dom). JS behaviour is covered by Playwright in a real browser, per
  convention.
- Fixing the bugs found during recon. They are filed as #37–#45 and stay out of this work (see "Bugs found during
  recon"). The one exception is the image-task access-control hole, which is fixed here (see "Security fix in scope").
- Extra Joomla/PHP pairs beyond the shared matrix.

## Anti-goals

- A live test that silently skips. A live suite that "passes" because a key was missing or a provider was down is
  worse than no suite: it buries real failures in output. **Missing 1Password access, a missing provider key, or a
  provider error fails the run.** No retries.
- Assertions on exact AI wording. They break whenever a provider changes a model and teach the maintainer to ignore
  red runs.
- Asserting today's buggy behaviour as correct to get a green run.
- A per-project Playwright install, a per-project PHP/Apache image, or `phpunit/phpunit` as a project dependency.

## Constraints

- PHP 8.1–8.6 (`composer.json` `require.php` `>=8.1 <8.7`); Joomla 5.4.0 to <6.3 (`extra.akcompat`, and
  `$minimumJoomla` / `$maximumJoomla` in `plugins/system/aitiny/aitiny.script.php`).
- Unit tests run under the highest supported PHP on the host, with a globally installed `phpunit` (never
  `vendor/bin/phpunit`, never in `require-dev`).
- A live run should cost in the order of a few dozen US cents. Prompts and outputs are deliberately tiny; images
  use the smallest/cheapest size each provider allows.
- Shared toolchain only: Docker images from `../buildfiles/docker/e2e/` (`images.sh ensure`), Playwright from
  `../buildfiles/playwright/`, the Joomla/PHP matrix from `../buildfiles/docker/e2e/matrix`.
- The suite must work on a fresh checkout on the maintainer's machines (macOS, Bash 3.2 for scripts).

## Decisions made with the maintainer

### Providers

| Provider | Text features | Image generation & editing |
|---|---|---|
| MiniMax | yes | no |
| OpenAI | yes | yes |
| Google | yes | yes |
| Anthropic | yes | no (no image API) |

**Every text feature runs against all four providers.** Text calls are cheap.

**Declared exemptions.** The maintainer confirmed two things MiniMax cannot do:

- no MiniMax model accepts image input, so **alt text** (editor and media field) does not run on MiniMax;
- MiniMax's OpenAI-compatible API has no model listing, so the **`models` task** test does not run on MiniMax.

These live in one committed exemption list (provider → feature → reason), not in scattered `if`s. Every run prints
the list as "not applicable" at the start of the browser and HTTP suites, so the exemption is visible. They are
not skips for connectivity. Anything not on the list that fails, fails the run. Adding to the list is a maintainer
decision. Image generation and editing run
against Google and OpenAI, which is what most users use.

MiniMax is a text provider here. AITiny has no dedicated MiniMax text connector, so it is configured through the
`Custom` (OpenAI-compatible) connector with MiniMax's OpenAI-compatible endpoint. This makes the test suite the
coverage for the `Custom` connector. The `.env` carries the connector type per provider so this stays data, not code.

### Surfaces under live E2E

TinyMCE, JCE (Core edition), the media fields (alt text, image generation, image editing), and the article edit
form's meta description and keywords generation. These are the surfaces users rely on.

"Media manager" in this document means AITiny's enhanced media **form fields** (`AITinyMedia` / `AITinyMediaJCE`,
injected in place of Joomla's `media` fields, e.g. the article's intro and full text image), which carry the alt
text, image generation and image editing buttons. It does not mean the `com_media` screen.

### Matrix

The shared matrix and nothing more: **Joomla 6 (latest stable) on PHP 8.5** by default, **plus Joomla 5.4 on
PHP 8.1** with `--matrix`. These two cover every real-world installation the maintainer has seen, and they match
AITiny's declared floor and ceiling exactly, so no `matrix.env` is needed. The browser-tests skill's three-pair
recommendation is deliberately overridden: no middle pair. Both pairs run the same, full suite.

### Secrets

1Password references, resolved at run time. A git-ignored `tests/integration/docker/.env` (copied from the
committed `env.dist`, per the harness convention; the issue's `.env` / `.env.sample` names map onto this) holds,
for each of the four providers:

- connector type (AITiny's `service` value, e.g. `OpenAI`, `Anthropic`, `Google`, `Custom`)
- endpoint (only for `Custom`)
- API key, as an `op://` reference
- text model used for testing
- for Google and OpenAI: the image service value and the image model used for testing. `env.dist` recommends
  `Gemini` for Google, because Imagen cannot edit images (my call).

`env.dist` ships with placeholder `op://Vault/Item/field` references and recommended cheap models. `run.sh`
resolves every value starting with `op://` with `op read --no-newline`, letting stderr through so the biometric
prompt works. This mirrors the existing approach in `assets/videos/produce.php`. If `op` is missing, any reference
fails to resolve, or any required provider value is empty, `run.sh` dies **before** touching Docker, naming
every missing value.

Resolved secrets live only in the process environment and in the throwaway site's database. They are never written
to a tracked file, a log, a Playwright trace/report, or the notices report. Playwright traces and screenshots are
kept only on failure (shared config default); the plugin options page is never opened in a spec, so keys don't
appear in screenshots.

### Bugs found during recon

Reported as GitHub issues, not fixed in this work:

| Issue | Summary |
|---|---|
| #37 | A1111 image endpoint is never used |
| #38 | Per-action max completion tokens ignored for six actions |
| #39 | Image size passed as a string is silently ignored |
| #40 | Default image style setting has no effect server-side |
| #41 | GPT Image 1.5 / GPT Image 1 Mini get wrong size and an unsupported parameter |
| #42 | Fatal TypeError when optional settings are empty or never saved |
| #43 | Default tone of voice depends on call order |
| #44 | Image prompt from article strips spaces and punctuation from the article |
| #45 | Minor code issues (Anthropic `trim(null)`, GD throw, dead match arm, weak handler check) |

Tests that cover these behaviours are **written to assert the correct behaviour** and marked skipped, with the issue
number in the skip reason (PHPUnit `markTestSkipped('Bug #NN: …')`, Playwright `test.fixme(true, 'Bug #NN: …')`).
Fixing a bug means removing the skip, so the test becomes the regression test. E2E provisioning must work around
these bugs (e.g. always save a non-empty system prompt and explicit image sampler/steps/CFG values) so that
unrelated tests are not blocked by #42.

New functional bugs found while writing the suites are handled the same way: recorded, reported to the maintainer
as proposed issues, skipped with a reason, not fixed.

### Security fix in scope: image AJAX task access control

The design review found that the `image` AJAX task (`Extension/AjaxHandler/Image.php`) checks only the CSRF token.
Unlike every other AI-calling task, it never checks `image_show` or `image_accesslevel`; those only hide the button
(`PluginTrait/ScriptOptionsTrait.php`). Anyone with a session token, frontend visitors included, can spend the
site's image-provider credits and write files into the media folder.

The maintainer decided to **fix it in this work**, with no public issue for the unpatched hole, following the
security-fix conventions:

- one commit containing the fix, its test, and its CHANGELOG line (`# [HIGH]` or the severity the maintainer
  assigns, symptom-first, at most 120 characters);
- the E2E refusal test (CSRF-valid request from a user below `image_accesslevel`, and with `image_show` off) is
  shown **failing on the old code** before the fix, then passing after it, and it asserts that no image file was
  written;
- the fix mirrors the existing pattern of the other handlers (`show` + `isAllowedAccessLevel()`), and also covers
  the `image` Joomla API path that wraps the AJAX handler, if that path is not already guarded by the API
  application's own authorisation (the builder checks and reports).

### Refactoring shipped code for testability

Approved, limited to behaviour-preserving changes:

- `ImageService\AbstractService` gains a protected `createRequest(string $endpoint, array $headers): RequestInterface`
  factory. Every image service uses it instead of `new OpenAIRequest(...)`.
- OpenAI image editing's raw curl multipart upload moves behind a protected method (e.g. `postMultipart()`); Flux's
  result download (`file_get_contents`) and polling delay (`usleep`) move behind protected methods too, so tests can
  override them.
- The duplicated JSON-fence stripping, `truncateText()` and `filterAndProcessStrings()` in
  `AjaxHandler/Altgen.php` and `AjaxHandler/Metagen.php` move into one Library helper used by both.

These are internal refactors with no user-visible effect: **no CHANGELOG entry**. They are committed separately from
the test harness. If the live suite shows that a refactor changed behaviour, that is a regression in this work and
gets fixed here.

## Unit test scope

Layout per convention (`phpunit.xml` at the root, `tests/unit/`), modelled on akeebabackup and on the
`social-magick` bootstrap (`../social-magick/phpunit.xml`, `tests/bootstrap.php`).

- **Bootstrap:** defines `_JEXEC` and `AKEEBA_AITINY_DISABLE_LOGGING`, loads Composer's autoloader, and provides
  minimal stand-ins for the CMS classes Library code touches (`Joomla\CMS\Language\Text`, `Joomla\CMS\Uri\Uri`,
  `Joomla\CMS\Log\Log`, and others only as needed). Framework packages that Joomla itself ships (`joomla/registry`,
  `joomla/filesystem`, `joomla/uri`, `symfony/http-client`, `composer/ca-bundle`) go in `require-dev`, at versions
  compatible with the `config.platform.php` 8.1 pin.
- **Text providers:** all 12 connectors (Anthropic, Cohere, Custom, DeepSeek, GitHub, Google, Groq, Mistral, OpenAI,
  OpenRouter, Perplexity, Scaleway). The seam is the protected `$requestProcessor` (a `RequestInterface`), replaced
  after construction with a recording fake that returns canned responses or throws. For each provider: endpoint
  and paths, headers, the chat-completion payload (system/tone/override message order, temperature/top_p rules,
  max tokens, JSON schema handling, parameter filtering), attachment MIME support and message shapes, response
  extraction, model listing and filtering, and error propagation.
- **Image providers:** A1111, Flux, Gemini, Imagen, Minimax, OpenAI, via the new `createRequest()` seam. Payloads
  per capability (text-to-image, image-to-image, reference images), aspect ratio/size translation, response
  decoding, error handling.
- **`OpenAIRequest`** itself: error-message extraction from non-2xx responses and JSON decoding. The seam for this
  is the builder's call (e.g. an optional injected Symfony `HttpClientInterface`, tested with `MockHttpClient`).
- Unit tests pin each provider's current request shape. Where it is cheap, check it against the provider's
  documentation; a discrepancy goes through the new-bug process, not a silent fix.
- **Pure logic:** `Library/Config/*` (clamping, defaults, `fromPlugin` with a `Registry`, built-in versus
  `customactions.<key>` use cases), `DefaultConfig`, `ToneOfVoice`, `ImageStyle`, `AITypes/*` (enums, messages,
  attachments), `FileUpload` preflight and helpers, `ImageOperations` validation, `ImageConversion` (with tiny
  generated images; GD on the host is enough, Imagick paths skipped when the extension is absent), and the new
  JSON helper.
- **Out of unit scope:** AJAX/API handlers, CLI commands, streaming (`proxyRequest`/`proxyChatCompletion`), anything
  needing a booted Joomla. E2E covers the AJAX handlers.

## E2E scope

Port the harness from `j5-akeeba/akeebabackup` (relative to the common projects root): `tests/integration/` and
`tests/browser/`, including the PHP notice collector (`config/e2e-prepend.php`, `notices-report.php`, probe,
per-run reports in `tests/integration/reports/`). `run.sh` supports every option the `e2e-tests` and
`browser-tests` skills require (`-j/--joomla`, `-p/--php`, `--matrix`, `--filter`, `--skip-build`,
`--keep-containers`, `--down`, `--no-tests`, `--no-browser`, `--browser-only`). Pick an unused port pair
(e.g. 8180/33317, after checking other local stacks).

### Provisioning (run.sh)

1. Resolve and validate secrets (fail before Docker if anything is missing).
2. Standard harness: scrub, acquire Joomla, enforce AITiny's declared minimum read from `aitiny.script.php`, bring the
   stack up, install Joomla with its CLI installer, normalise the site, and disable guided-tour autostart.
3. **JCE Core:** download the latest JCE Core package from joomlacontenteditor.net on first run, cache it in
   `tests/integration/inbox/` (git-ignored), reuse it afterwards. Install it with `cli/joomla.php extension:install`
   and verify the `#__extensions` row. If the download fails and no cached zip exists, die with instructions to drop
   the zip into `inbox/`.
4. Build AITiny with `phing git` (unless `--skip-build`), install `release/plg_system_aitiny-*.zip` with the Joomla
   CLI, and verify the plugin row exists and is enabled.
5. Write baseline plugin params with SQL (`#__extensions.params` is plain JSON). The baseline enables every feature
   for Super Users, sets a non-empty system prompt and explicit image settings (works around #42), sets the
   smallest image size, and defines one custom tool ("Translate To Greek", system prompt along the lines of
   "Translate this text to Greek.", shown in the editor, subform key `customactions0`). Provider-specific params
   (`service`, `endpoint`, `apikey`, `model`, `image_service`, `image_apikey`, `image_model`) are switched per
   provider by the specs, through a fixtures helper that updates the params JSON with SQL. Provider values reach the
   specs through environment variables, never through a file in the web root.
6. Seed one article with a short paragraph and one small image in `images/` for alt text and image editing.

### PHPUnit over HTTP (small and cheap)

- The plugin is installed and enabled. Its assets load on the article edit page in both editors.
- Each AJAX task (`generate`, `proxy`, `altgen`, `metagen`, `image`, `imageprompt`, `models`) refuses a request
  without a valid CSRF token, and refuses a logged-in user below the configured access level. `models` is guarded by
  `core.edit` on `com_plugins` rather than an access level, so its test checks that permission instead. The tests
  assert both the refusal and that no AI call happened.
- The `models` task returns a non-empty model list for each of the four providers (one cheap live call each).

### Browser tests (Playwright, live)

Run per provider as a `serial` group, after switching the plugin's provider params. Assertions are deliberately
loose:

- **Text features, in TinyMCE and again in JCE:** generate, proofread, friendly, professional, concise, and the
  "Translate To Greek" custom tool. Pass when the response is non-empty and differs from the input, the result can be
  inserted into the editor, and the editor content changes. "Translate To Greek" additionally requires Greek
  characters (`/[Ͱ-Ͽ]/`).
- **Streaming:** generate once per provider with `stream` on, in TinyMCE only, to cover the proxy path. My call:
  `stream` defaults to off, and the non-streaming path is what the rest of the suite uses.
- **Alt text:** in the editor's image dialog and in the media manager. Pass when the result is non-empty.
- **Meta description and keywords:** on the article edit form. Pass when the description is non-empty and there is at
  least one keyword.
- **Images (Google and OpenAI only):** generate an image from the editor and from the media manager, and edit the
  seeded image from the media manager. Pass when a file appears under the configured image folder, and it is a valid
  image (magic bytes / non-zero dimensions). The spec deletes the files it created.
- Every page also goes through `collectPageProblems`: no console errors, failed requests or page errors, and no
  `PHP_ERROR_PATTERN`. The browser-tests skill's view smoke test does not apply as such, because AITiny has no
  component views. Its equivalent is opening the article edit page in each editor and the media manager cleanly.

Notices are collected, never failing the run, and reported OURS / CALLED / EXTERNAL after each run.

### Failure semantics

Any live call error (HTTP error, timeout, empty response) fails the test that made it. No retries, no skips for
connectivity. Timeouts are generous (text: tens of seconds; images: a few minutes), so slowness doesn't read as
failure.

## Entry points and documentation

- `composer.json` scripts: `test` → `test:unit` + `test:integration`; `test:unit` → `phpunit`;
  `test:integration` → `tests/integration/docker/run.sh`, with `scripts-descriptions`.
- `build.xml`: a `test` target delegating to `composer test` (the shared `buildfiles/phing/common.xml` has none).
- `tests/integration/README.md`: requirements (Docker, host PHPUnit, Phing, Node, 1Password CLI), quick start,
  `run.sh` options, the `.env` / 1Password setup, cost expectations, and the matrix rationale.
- `AGENTS.md`: replace "No automated tests currently" with how to run both suites, and add a project memory row for a
  new `.claude/memory/browser-tests.md` (provisional conventions, per the browser-tests skill).
- `.gitignore` additions for `.env`, `www/`, `inbox/*.zip`, `reports/`, `config.php`, `tests/browser/{.auth,results,report}/`,
  and the PHPUnit cache.
- Test tooling gets no CHANGELOG entry.

## Left to the builder

- Exact cheap default models and image sizes to recommend in `env.dist`.
- Stand-in class shapes in the unit bootstrap, fake request recorder design, and fixture/canned-response file layout.
- How specs drive each UI (selectors, waits), and how fixtures switch providers between serial groups.
- How to find the JCE Core download URL robustly (stable link versus scraping the downloads page).
- The `OpenAIRequest` test seam.
- Commit granularity beyond "refactors separate from the harness; harness separate from tests where sensible".
