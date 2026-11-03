# Unit and E2E Test Suites Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give AITiny an offline PHPUnit unit suite over its AI service library, and a live Docker + PHPUnit-over-HTTP + Playwright E2E suite covering every built-in feature and a custom tool against MiniMax, OpenAI, Google and Anthropic.

**Architecture:** Unit tests replace each service's HTTP layer with a recording fake (`$requestProcessor` for text services, a new `createRequest()` seam for image services) and stub the few CMS classes Library code touches. E2E ports the akeebabackup harness (`run.sh`, shared `akeeba-e2e/*` images, notice collector, Playwright via `../buildfiles/playwright`), installs JCE Core and the built AITiny zip into a throwaway Joomla, resolves provider keys from 1Password at run time, and switches provider/editor per spec group with SQL piped over stdin.

**Tech Stack:** PHP 8.1–8.6, PHPUnit 11.5 (global), Joomla 5.4 / 6.x, Docker Compose, Bash 3.2, Playwright (shared toolchain), 1Password CLI (`op`).

**Spec:** `docs/superpowers/specs/2026-11-03-test-suites-design.md`

## Global Constraints

- PHP `>=8.1 <8.7`; Joomla `>=5.4.0 <6.3`. Shipped code must stay PHP 8.1 compatible (no readonly classes, no 8.2+ syntax).
- `phpunit` is the global binary on PATH (`~/.config/composer/vendor/bin/phpunit`); never in `require-dev`, never `vendor/bin/phpunit`.
- New `require-dev` packages must resolve under `config.platform.php` `8.1.999` and must not end up in the built package.
- Matrix: `../buildfiles/docker/e2e/matrix` only (`JOOMLA_MATRIX="5.4:8.1 6:8.5"`, day-to-day Joomla 6 / PHP 8.5). No `matrix.env`.
- Live failures fail the run: missing `op`, an unresolvable `op://` reference, an empty provider value, or any provider error. No retries. No connectivity skips.
- Only declared exemptions don't run: MiniMax × alt text, MiniMax × `models` task. They live in `tests/integration/exemptions.json` and are printed as "not applicable" on every run.
- Tests for bugs #37–#45 assert the **correct** behaviour and are skipped with `Bug #NN: <summary>` as the reason (PHPUnit `markTestSkipped`, Playwright `test.fixme`).
- Never assert exact AI wording. The checks are: non-empty, different from the input, Greek characters (`/[Ͱ-Ͽ]/`) for the custom tool, at least one keyword, and a valid image file.
- Secrets live only in process env and the throwaway DB. Never in a tracked or generated file, an assertion message, a log line, a command line (`sh -c "…key…"`), or a Playwright trace. No browser spec opens the plugin options page or calls the `models` task.
- New protected methods and classes in shipped code carry `@since 2.2.0`. Joomla coding standard (tabs in PHP, braces on new lines). `defined('_JEXEC') || die;` in shipped PHP.
- Refactors are behaviour-preserving and have no CHANGELOG entry. The image access-control fix gets exactly one CHANGELOG line. Test tooling gets none.
- Every commit runs **outside the sandbox** (`dangerouslyDisableSandbox: true`). Every commit message ends with:
  ```
  Signed-off-by: Nicholas K. Dionysopoulos <nicholas@akeeba.com>
  Claude-Session: https://claude.ai/code/session_016p5tqKpQTXT4ryxd7NkyaC
  ```
  Never push.
- Live runs cost money. While developing a spec, run only that spec and one provider (`run.sh --browser-only --keep-containers --browser-grep '<provider>.*<feature>'`). Run the full suite only in Task 14.

## Review Focus

- **A missing, locked or unresolvable `op://` value** makes `run.sh` die before any Docker command. It names each failing variable and never prints a value. Task 7 Step 5 tests it with a bogus reference.
- **Refusal tests that pass trivially.** A refused request must be told apart from a misconfigured one. Each refusal test asserts HTTP 403 **and** the `JERROR_ALERTNOAUTHOR` text, and a control case shows an authorised user gets past that point. Tasks 8 and 9.
- **SIGINT during provisioning** leaves no container, volume or network named `aitiny-integration*`, under Bash 3.2. Task 7 Step 6.
- **Leftover image files from an earlier failed run** must not satisfy a later assertion. Image specs assert on the specific new file their own request returned, not "some file in the folder". Task 13.
- **A failed serial provider group leaves the site on the wrong provider or editor.** Every group sets both in its own `beforeAll`, never relying on the previous group. Tasks 11–13.

---

### Task 1: Unit test scaffolding and entry points

**Files:**
- Modify: `composer.json` (`require-dev`, `autoload-dev`, `scripts`, `scripts-descriptions`), `composer.lock`
- Modify: `build.xml` (add `test` target), `.gitignore`
- Create: `phpunit.xml`, `tests/unit/bootstrap.php`, `tests/unit/Stubs/Text.php`, `tests/unit/Stubs/Log.php`, `tests/unit/Stubs/Factory.php`, `tests/unit/Stubs/Uri.php`, `tests/unit/Stubs/PluginHelper.php`
- Create: `tests/unit/Support/FakeRequest.php`
- Test: `tests/unit/Library/Helper/ToneOfVoiceTest.php`

**Interfaces:**
- Produces: namespace `Akeeba\Plugin\System\AITiny\Tests\Unit\` → `tests/unit/` (`autoload-dev`).
- Produces: `FakeRequest implements Akeeba\Plugin\System\AITiny\Library\Request\RequestInterface`:
  - `public array $calls`: each call is `['path'=>string,'method'=>string,'postData'=>string|array|null,'timeout'=>int]`
  - `public function queue(array|\Throwable $response): static`, FIFO. `request()` returns the next array or throws the next Throwable, and fails the test if the queue is empty.
  - `public function lastPayload(): array`, which `json_decode`s the last call's `postData`.
  - `proxyRequest()` throws `LogicException`.
- Produces: stubs that load only `if (!class_exists(...))`:
  - `Text::_($key)` returns `$key`; `Text::sprintf($key, ...$args)` returns `$key . ':' . implode('|', $args)`.
  - `Log` has the Joomla level constants and no-op `add()` / `addLogger()`.
  - `Factory::getApplication()` / `getContainer()` throw `LogicException('Factory used in a unit test')`.
  - `Uri`: `class_alias` of `Joomla\Uri\Uri`, plus static `root()` / `base()` returning `'http://localhost/'`.

- [ ] **Step 1:** Add `require-dev`: `joomla/registry`, `joomla/filesystem`, `joomla/uri`, `symfony/http-client`, `composer/ca-bundle`. Pick the versions Joomla 5.4 ships that resolve on the 8.1 platform pin, and check `libraries/vendor` of a Joomla 5.4 zip. Run `composer update --no-interaction` and commit `composer.lock`.
- [ ] **Step 2:** Write `phpunit.xml`, modelled on `../akeebabackup/phpunit.xml`:
  - schema 11.5; bootstrap `tests/unit/bootstrap.php`; suite `unit` = `tests/unit`
  - `failOnWarning`, `failOnRisky`, cache `tests/unit/.phpunit.cache`
  - `<source><include>`: `plugins/system/aitiny/src/Library`
- [ ] **Step 3:** Write the bootstrap. It defines `_JEXEC` and `AKEEBA_AITINY_DISABLE_LOGGING`, requires `vendor/autoload.php`, and requires the stubs. Model it on `../social-magick/tests/bootstrap.php`.
- [ ] **Step 4: Write `ToneOfVoiceTest`.**
  - `testNoneReturnsNull`: `getPrompt('none')` and `getPrompt('')` return `null`.
  - `testKnownVoiceStartsWithHeading`: `getPrompt('concise')` starts with `"# Tone Of Voice Instructions\n\n- "`.
  - `testEveryVoiceInJsonHasAPrompt`: every key in `src/voices.json` returns a non-empty string.
- [ ] **Step 5:** Run `phpunit`. Expected: 3 tests pass. If a stub is missing, add the narrowest one.
- [ ] **Step 6:** Add the composer scripts:
  - `"test": ["@test:unit", "@test:integration"]`
  - `"test:unit": ["@composer install --no-interaction --quiet", "phpunit"]`
  - `"test:integration": "tests/integration/docker/run.sh"`
  - `scripts-descriptions` for each.

  Add `build.xml` `<target name="test">`, copied from `../akeebabackup/build.xml:357`. Add `.gitignore` entries: `tests/unit/.phpunit.cache/`.
- [ ] **Step 7:** Packaging check. Run `phing git`, then `unzip -l release/plg_system_aitiny-*.zip | grep -Ei 'vendor|symfony|joomla/registry'`. Expected: no output.
- [ ] **Step 8:** Run `composer test:unit`. Expected: PASS. Then commit: "Add unit test scaffolding (#36)".

### Task 2: Config, helper and type unit tests

**Files:**
- Test: `tests/unit/Library/Config/AIServiceConfigurationTest.php`, `UseCaseConfigurationTest.php`, `AIImageConfigTest.php`
- Test: `tests/unit/Library/Helper/DefaultConfigTest.php`, `ImageStyleTest.php`, `FileUploadTest.php`, `ImageOperationsTest.php`, `ImageConversionTest.php`
- Test: `tests/unit/Library/AITypes/AspectRatioEnumTest.php`, `MessagesTest.php`, `AttachmentTest.php`

**Interfaces:**
- Consumes: Task 1 bootstrap. Private methods are reached by `\Closure::bind` or `ReflectionMethod`; add no public API for tests.

- [ ] **Step 1: Write the tests.** Each `fromPlugin()` call passes a `Joomla\Registry\Registry`.
  - **`AIServiceConfiguration`**
    - Temperature clamps to 0..2, `top_p` to 0..1, max tokens caps at 50000.
    - `endpoint` is set only when `service=custom`.
    - `__get` of an unknown property throws `InvalidArgumentException`.
    - `testEmptySystemPromptFallsBackToDefault` and `testMissingMaxTokensIsNull` (Bug #42).
  - **`UseCaseConfiguration`**
    - A built-in `gen_*` prefix, and the `customactions.customactions0.*` lookup.
    - An unknown use case throws.
    - `testFriendlyMaxTokensAreRead` (Bug #38).
  - **`AIImageConfig`**
    - Sampler whitelist, steps 1..150, CFG scale 1..30, the Flux endpoint.
    - `with*` methods return copies.
    - Bug-skipped tests: `testA1111EndpointIsUsed` (#37), `testWithSizeAcceptsString` (#39), `testDefaultStyleIsRead` (#40), `testMissingSamplerStepsCfgUseDefaults` (#42).
  - **`DefaultConfig`**
    - `systemPrompt()` is non-empty.
    - Every action in `defaults.json` has `prompt()`.
    - `testToneBeforeAnyOtherCall` calls `tone()` first in a separate process (Bug #43).
  - **`ImageStyle`**: every slug in `styles.json` gives a prompt; an unknown slug gives empty.
  - **`FileUpload`**
    - `parseIniBytes` handles K, M, G, 0 and -1.
    - `resolveMaxUploadBytes` caps at 32 MiB.
    - `normalizeFilesArray`; `fileToDataUri` equals `'data:<mime>;base64,' . base64_encode(file_get_contents())` for a 3 MiB temp file.
    - The `handleUploadedFiles` preflight rejects: more than 10 files, an oversize file, an oversize total, and an upload error code.
  - **`ImageOperations`**
    - `isValidImage` accepts PNG, JPEG, GIF and WebP magic bytes and rejects text.
    - `validateDataUriImage` rejects a mismatched MIME type.
    - `isHostUnderSite`.
  - **`ImageConversion`**
    - A 2×2 GD-generated PNG converts to png, jpg and webp.
    - The Imagick variant is skipped without ext-imagick.
    - `testGdInvalidDataWithThrowFalseReturnsNull` (Bug #45).
  - **`AITypes`**
    - `AspectRatioEnum::toPixels`, `asFloat`, `fromPixelSize` round-trip.
    - OpenAI `TextMessage::asPayloadArray`.
    - Anthropic `ImageMessage` splits a data URI and throws on a non-`data:` URI.
    - Anthropic `DocumentMessage` payload.
    - `Attachment` / `EmbeddedAttachment` constructor validation.
- [ ] **Step 2:** Run `phpunit --testsuite unit`. Expected: all pass except the named skips.

  Any **other** failure is either a test mistake or a new bug. For a new bug: stop, write a one-line summary, change it to `markTestSkipped('New bug: …')`, and list it in the task report for the maintainer. Do not fix it.
- [ ] **Step 3:** Commit: "Unit tests for configuration, helpers and AI types (#36)".

### Task 3: Text provider unit tests

**Files:**
- Create: `tests/unit/Support/ServiceTestCase.php`
- Test: `tests/unit/Library/AIService/ProviderMatrixTest.php`, `ChatPayloadTest.php`, `AnthropicServiceTest.php`, `CohereServiceTest.php`, `CustomServiceTest.php`, `GitHubServiceTest.php`, `PerplexityServiceTest.php`, `AIServiceFactoryTest.php`

**Interfaces:**
- Consumes: `FakeRequest` (Task 1).
- Produces: `abstract class ServiceTestCase extends TestCase`:
  - `protected function makeService(string $connector, array $config = []): array{0: AIServiceInterface, 1: FakeRequest}` builds the service through `AIServiceFactory`, then replaces the protected `$requestProcessor` by reflection.
  - `protected function useCase(array $params = [], string $useCase = 'gen'): UseCaseConfiguration` builds it via `fromPlugin` with a Registry.

- [ ] **Step 1: Write `ProviderMatrixTest`.** It has a data provider over all 12 connectors with `[connector, endpoint, chatPath, modelsPath, expectedAuthHeader]`. Read the values from each `Service.php`; they pin today's behaviour.
  - `testEndpointAndHeaders`
  - `testChatCompletionHitsChatPath` asserts method `POST` and `timeout` 600.
  - `testModelsListParsedAndFiltered` calls `getModelsRawData()` / `filterModels()` by reflection, never `getModels()` (cache needs Factory).
  - `testHttpErrorPropagates` queues a `RuntimeException` and expects the same one.
  - `testMissingContentThrows`
  - `testSupportedAttachmentMimeTypes` checks the exact lists from the attachments spec table.
- [ ] **Step 2: Write `ChatPayloadTest`**, using OpenAI as the representative.
  - System, override and tone message order; the OpenAI `developer` role.
  - Temperature and `top_p` below 0.001 are dropped.
  - `max_completion_tokens` is present.
  - `response_format.json_schema` is present.
  - An unsupported parameter is filtered per `supportsParameter`.
  - The `mapUserPrompt` variants: string, image data URI, `{role,message}`, `MessageInterface`, an `EmbeddedAttachment` that is accepted, and an unsupported MIME type that throws.
- [ ] **Step 3: Write the provider-specific tests.**
  - **Anthropic**
    - top-level `system`
    - schema becomes text instructions
    - `max_tokens` falls back to 8192
    - temperature is preferred over `top_p`
    - PDF becomes a `document` block
    - `content[0].text` extraction
    - `testNoApiKeyRaisesNoDeprecation` (Bug #45)
  - **Cohere:** the absolute models URL; the `models` → `data` remap; the `generate`/`chat` filter.
  - **Custom:** the endpoint comes from config; the `downloaded` status filter; `try_start` sends `POST models/start`.
  - **GitHub:** the API version header; the whitelist.
  - **Perplexity:** the model list makes no HTTP call.
  - **Factory:** an unknown name throws `RuntimeException`; `list()` contains all 12.
- [ ] **Step 4:** Run `phpunit --testsuite unit`. Expected: pass, with only named skips. Handle new bugs as in Task 2 Step 2.
- [ ] **Step 5:** Commit: "Unit tests for AI text providers (#36)".

### Task 4: Shared AI reply helper (refactor)

**Files:**
- Create: `plugins/system/aitiny/src/Library/Helper/AIReply.php`
- Modify: `plugins/system/aitiny/src/Extension/AjaxHandler/Altgen.php:136-225`, `plugins/system/aitiny/src/Extension/AjaxHandler/Metagen.php:136-215`
- Test: `tests/unit/Library/Helper/AIReplyTest.php`

**Interfaces:**
- Produces: `final class AIReply`, `@since 2.2.0`, all static:
  - `decodeJson(string $reply): mixed`: today's exact fence handling. A leading ```` ```json ```` becomes ```` ``` ````, then `trim($reply, '`')` if it starts with a backtick, then `json_decode(…, false, flags: JSON_THROW_ON_ERROR)`.
  - `truncateText(string $text, int $limit): string`
  - `limitStrings(array $strings, int $charLimit, bool $passThroughDataUris = false): array`. When the flag is true, `data:image/…` strings pass through uncounted. That is Altgen's behaviour; Metagen's is `false`.

- [ ] **Step 1: Write `AIReplyTest`.**
  - `decodeJson`: plain JSON; a ```` ```json ```` fence; a bare ```` ``` ```` fence; invalid JSON throws `JsonException`.
  - `testTrailingWhitespaceAfterFenceIsNotStripped` pins today's quirk: it throws.
  - `truncateText`: cuts at a word boundary; returns short text unchanged.
  - `limitStrings`: total limit; truncates the last string; data URIs count without the flag and pass through with it.
- [ ] **Step 2:** Run it. Expected: FAIL, class not found.
- [ ] **Step 3:** Implement `AIReply`. Replace the private copies and the inline fence code in both handlers; Altgen passes `true`.
- [ ] **Step 4:** Run `phpunit` and `php -l` on both handlers. Expected: PASS.
- [ ] **Step 5:** Commit: "Move duplicated AI reply parsing into a Library helper (#36)".

### Task 5: Image service seams and image provider unit tests

**Files:**
- Modify: `plugins/system/aitiny/src/Library/ImageService/AbstractService.php`
- Modify: all six `Library/ImageService/*/Service.php`, replacing `new OpenAIRequest($endpoint, $headers)` with `$this->createRequest($endpoint, $headers)`
- Modify: `Library/ImageService/OpenAI/Service.php:142-235`, `Library/ImageService/Flux/Service.php:200-245`
- Test: `tests/unit/Library/ImageService/{A1111,Flux,Gemini,Imagen,Minimax,OpenAI}ServiceTest.php`, `tests/unit/Support/ImageServiceTestCase.php`

**Interfaces:**
- Produces (`@since 2.2.0`, protected):
  - `AbstractService::createRequest(string $endpoint, array $headers): RequestInterface` returns `new OpenAIRequest(...)`.
  - On OpenAI `Service`:
    - `postMultipart(string $url, array $fields, array $headers): array` holds today's curl block. It throws `RuntimeException` on a curl error or non-200, and returns the decoded JSON.
    - `getTemporaryDirectory(): string` returns `Factory::getApplication()->get('tmp_path')`.
  - On Flux `Service`: `downloadImage(string $url): string|false` (today's `@file_get_contents`) and `pause(int $microseconds): void` (`usleep`).
- Produces: `ImageServiceTestCase::makeImageService(string $name, array $config = []): array{0: ImageServiceInterface, 1: FakeRequest}`. It builds an anonymous subclass of the concrete `Service` that overrides `createRequest` to return the fake. For OpenAI and Flux, the same subclass also records `postMultipart` and `downloadImage` calls, returns queued values, and makes `pause` a no-op. `AIImageConfig` must always be built with explicit `aspectRatio` and `size`.

- [ ] **Step 1:** Write a test per service that fails on today's code. Example: `OpenAIServiceTest::testTextToImageUsesCreateRequest` asserts the fake recorded one call. Run it: it FAILS because the real `OpenAIRequest` is used.
- [ ] **Step 2:** Add the seams. Behaviour must not change: same URLs, headers, payloads, error messages, cleanup in `finally`.
- [ ] **Step 3: Write the full tests per service.**
  - **Every service:** the capability list; `hasCapability`; the text-to-image payload and path; the image-to-image payload (where supported); response decoding to binary; an error response throws; a missing-path response throws.
  - **OpenAI**
    - `translateAspectRatio` for the dall-e and gpt-image families.
    - The multipart fields for editing.
    - `testGptImage15GetsNoResponseFormat` and `testGptImageMiniGetsNoResponseFormat` (Bug #41).
  - **Flux:** the polling sequence `Pending → Ready`; `Error` throws; download failure throws; `quantize`.
  - **Gemini:** the inline-data parts reducer.
  - **Imagen:** the model list goes through `Text`.
- [ ] **Step 4:** Run `phpunit`; `php -l` the changed files. Expected: PASS, with only named skips.
- [ ] **Step 5:** Commit: "Add HTTP seams to image services; unit tests for image providers (#36)".

### Task 6: `OpenAIRequest` seam and tests

**Files:**
- Modify: `plugins/system/aitiny/src/Library/Request/AbstractRequest.php`, `plugins/system/aitiny/src/Library/Request/OpenAIRequest.php:20-110`
- Test: `tests/unit/Library/Request/OpenAIRequestTest.php`

**Interfaces:**
- Produces: the `AbstractRequest` constructor gets `protected ?\Symfony\Contracts\HttpClient\HttpClientInterface $httpClient = null` as a third promoted parameter (`@since 2.2.0`). `withEndpoint()` and `withHeaders()` pass it through. `OpenAIRequest::request()` uses `$this->httpClient ?? HttpClient::create([...today's options...])`.

- [ ] **Step 1: Write tests using `Symfony\Component\HttpClient\MockHttpClient`.**
  - The method, URL (endpoint + path) and headers are sent.
  - A 2xx JSON response is decoded.
  - On non-2xx, `error.message`, then string `error`, then the bare status ends up in the `RuntimeException` message (`PLG_SYSTEM_AITINY_LIB_ERR_HTTP:<status>|<msg>` with the stub).
  - `withEndpoint` keeps the client.
- [ ] **Step 2:** Run: FAIL (constructor arg). Implement. Run: PASS.
- [ ] **Step 3:** Commit: "Make OpenAIRequest's HTTP client injectable; unit tests (#36)".

### Task 7: E2E harness (Docker, secrets, JCE, AITiny, fixtures)

**Files** (ported from `../akeebabackup/tests/integration/`):
- Create under `tests/integration/docker/`:
  - `run.sh`, `docker-compose.yml`, `env.dist`, `.gitignore`
  - `config/php.ini`, `config/integration-vhost.conf`, `config/e2e-prepend.php`, `notices-report.php`
  - `fixtures/aitiny-params.json`, `fixtures/sample.png`
- Create under `tests/integration/`: `exemptions.json`, `inbox/.gitignore`, `bootstrap-e2e.php`, `config.dist.php`, `README.md` (skeleton; finished in Task 14)
- Create: `tests/integration/src/Engine/*` (port `Autoloader`, `Docker`, `Joomla`, `Request`, `Surfer`, `Uri`; drop `Mailpit` and `Driver` unless needed), `tests/integration/src/AbstractE2ETestCase.php`, `tests/integration/src/Tests/PluginInstalledTest.php`
- Create: `phpunit-integration.xml`
- Modify: `.gitignore` (`tests/integration/reports/`, `tests/integration/config.php`)

**Interfaces:**
- **`run.sh` options:** `-j/--joomla`, `-p/--php`, `--matrix`, `--filter`, `--skip-build`, `--keep-containers`, `--down`, `--no-tests`, `--no-browser`, `--browser-only`, `--browser-grep RE`, `--reset-env`.
- **Compose:** project `name: aitiny-integration`. Services `db`, `php`, `web` with the `x-e2e-labels` anchor. Pick the first free pair from 8180/33317 and up; check with `grep -rh 'HTTP_PORT=\|DB_PORT=' ~/Projects/*/*/tests/integration/docker/env.dist`.
- **Provider env names.** Each `<P>` is one of `MINIMAX`, `OPENAI`, `GOOGLE`, `ANTHROPIC`, with these keys:
  - `AITINY_<P>_SERVICE`
  - `AITINY_<P>_ENDPOINT` (MiniMax/Custom only)
  - `AITINY_<P>_APIKEY`
  - `AITINY_<P>_MODEL`
  - for `OPENAI` and `GOOGLE` also `AITINY_<P>_IMAGE_SERVICE`, `AITINY_<P>_IMAGE_APIKEY`, `AITINY_<P>_IMAGE_MODEL`
- **`env.dist` defaults:**
  - MiniMax: `SERVICE=Custom` with MiniMax's OpenAI-compatible endpoint.
  - Google: `IMAGE_SERVICE=Gemini`.
  - OpenAI: `IMAGE_MODEL=gpt-image-1`, because the mini/1.5 models hit #41. Say so in a comment.
  - Each provider's cheapest current text model. Verify on the provider's model page at implementation time.
  - Every key `op://Vault/Item/field`.
- **`exemptions.json`:** `{"minimax": {"altgen": "No MiniMax model accepts image input", "models": "MiniMax's OpenAI-compatible API has no model listing"}}`.
- **The environment `run.sh` exports to PHPUnit and Playwright:**
  - `AKEEBA_E2E_BASE_URL`, `AKEEBA_E2E_ADMIN_USER`, `AKEEBA_E2E_ADMIN_PASSWORD`, `AKEEBA_E2E_WWW`
  - `AKEEBA_E2E_FRONTEND_USER`, `AKEEBA_E2E_FRONTEND_PASSWORD` (a Registered user)
  - all resolved `AITINY_*` values
  - `AITINY_E2E_ARTICLE_ID`, `AITINY_E2E_IMAGE` (path relative to the site root)
- **Produces:** `AbstractE2ETestCase` with:
  - `adminSurfer()` and `frontendSurfer()`: logged-in sessions.
  - `providers(): array` maps each provider key to its env values.
  - `exemption(string $provider, string $feature): ?string`
  - `sql(string $query): array` runs via the Docker engine, SQL on stdin.
  - `setPluginParams(array $values): void` does a `JSON_SET` on `#__extensions.params` for `element='aitiny' AND folder='system'`, with the SQL piped over stdin.

- [ ] **Step 1: Port the run flow.** Start from akeebabackup's `run.sh`, keeping:
  - scrub, `acquire_joomla` (getcms), the version guards, `images.sh ensure php|web`, compose up, DB wait
  - the CLI install, `normalise_site`, the guided-tour autostart off
  - the teardown handler with the `FINISHED` guard
  - the notice collector, probe, and reports copied to `tests/integration/reports/`

  Remove the akeebabackup-specific services and steps. Read `MIN_JOOMLA_VERSION` from `$minimumJoomla` in `plugins/system/aitiny/aitiny.script.php`.
- [ ] **Step 2: Add `resolve_secrets()`, which runs after `.env` is sourced and before any Docker call.**
  - Missing `op` with any `op://` value: die.
  - Resolve each `op://` value with `op read --no-newline "$ref"`, leaving stderr attached for the biometric prompt, then `export` the result.
  - Collect the names of every value that failed or ended up empty. If there are any, die listing names only.
  - Use no `set -x` anywhere in the script.
- [ ] **Step 3: Add `install_jce()` and `install_aitiny()`.**
  - **JCE:**
    - Cache `inbox/pkg_jce_*.zip`. If absent, download the latest JCE Core package from joomlacontenteditor.net; find a stable URL, falling back to scraping the downloads page.
    - If the download fails, die and tell the user to drop the zip into `tests/integration/inbox/`.
    - Install with `cli/joomla.php extension:install --path=…` and verify the `com_jce` and `plg_editors_jce` rows exist and are enabled.
  - **AITiny:**
    - Run `phing git` unless `--skip-build`.
    - Install the newest `release/plg_system_aitiny-*.zip` and verify the `#__extensions` row. If the installer left it disabled, enable it with SQL.
- [ ] **Step 4: Add `configure_aitiny()` and `seed_content()`.**
  - **`fixtures/aitiny-params.json`** is committed and holds no secrets. Derive the feature list from `aitiny.xml`. It holds:
    - every `<feature>_show=1` and `<feature>_accesslevel=3` (Special)
    - `image_show=1`, `image_accesslevel=3`
    - a non-empty `system_prompt`, numeric `max_completion_tokens`
    - explicit `image_sampler`/`image_steps`/`image_cfg_scale` (avoids #42)
    - the smallest `image_size`, `image_aspect=1:1`, `stream=0`, `logging=0`
    - `customactions.customactions0` = `{title:"Translate To Greek", show:1, system_prompt:"Translate this text to Greek. Reply with the translation only.", override_system:1, tone:"none", accesslevel:3}`
  - Write that JSON with SQL. Then apply the MiniMax provider values as the starting provider with `JSON_SET`, SQL over stdin.
  - Seed one published article with one short English paragraph via SQL, including `#__workflow_associations`. Copy `fixtures/sample.png` to `www/images/aitiny-e2e/sample.png`.
  - Create the frontend Registered user with `cli/joomla.php user:add`.
  - Print `exemptions.json` as a "Not applicable" block.
- [ ] **Step 5: Verify secrets handling.**
  - Set `AITINY_ANTHROPIC_APIKEY=op://NoSuchVault/x/y` in `.env` and run `tests/integration/docker/run.sh --no-tests`. Expected: it dies before `docker compose` output, names `AITINY_ANTHROPIC_APIKEY`, and prints no secret.
  - Restore `.env`.
- [ ] **Step 6: Verify provisioning and teardown.**
  - Run `run.sh --no-tests --keep-containers`. Expected: the site loads at `http://localhost:<port>/administrator/`.
  - Run `run.sh --down`.
  - Start `run.sh --no-tests` again, send SIGINT to its process group mid-provisioning, then run `docker ps -a; docker volume ls; docker network ls | grep aitiny-integration`. Expected: nothing.
- [ ] **Step 7:** Write `bootstrap-e2e.php`, `config.dist.php` and `phpunit-integration.xml` as in akeebabackup (no `<source>`). Write `PluginInstalledTest`:
  - `testPluginEnabled`
  - `testJceInstalled`
  - `testArticleEditLoadsAitinyInTinyMce`: the admin article edit page HTML references `plg_system_aitiny` assets.
  - `testArticleEditLoadsAitinyInJce`: switch the admin's `params.editor` to `jce` and set the global `editor`.

  Run `run.sh --no-browser`. Expected: PASS.
- [ ] **Step 8:** Commit: "Docker E2E harness with live provider secrets (#36)".

### Task 8: PHPUnit-over-HTTP tests

**Files:**
- Test: `tests/integration/src/Tests/AjaxAccessTest.php`, `tests/integration/src/Tests/ModelsTest.php`

**Interfaces:**
- Consumes: `AbstractE2ETestCase` (Task 7).
- **AJAX URL:** `index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=<task>`. Use `/administrator/` for the admin actor and the site root for the frontend actor.

- [ ] **Step 1: Write `AjaxAccessTest`**, with a data provider over `generate`, `proxy`, `altgen`, `metagen`, `imageprompt` and minimal valid POST fields for each.
  - `testRefusedWithoutToken`: the admin session without a token gets 403 + `JERROR_ALERTNOAUTHOR`.
  - `testRefusedBelowAccessLevel`: the frontend Registered user, with a token scraped from a site page, gets 403 + the not-authorised text.
  - `testAdminPassesAccessCheck` is the control. The admin with a token gets a response that is **not** that refusal, which proves the refusal tests can fail. Use `generate` with `prompt="Say OK"` on the current provider.
  - `models`:
    - without a token → refused
    - the frontend user → refused, because it lacks `core.edit` on `com_plugins`
  - `image` is **not** in this data provider; Task 9 adds it.
- [ ] **Step 2: Write `ModelsTest::testModelListNonEmpty`**, with a data provider over the providers, omitting the exempt ones.
  - POST `service`, `endpoint`, `apikey` as admin.
  - Assert a non-empty list.
  - Assertion messages name the provider only, never the request or response body.
- [ ] **Step 3:** Run `run.sh --no-browser --filter 'AjaxAccess|Models'`. Expected: PASS.
- [ ] **Step 4:** Commit: "HTTP tests for AJAX access control and model listing (#36)".

### Task 9: Security fix — the `image` AJAX task enforces `image_show` and `image_accesslevel`

**Files:**
- Modify: `plugins/system/aitiny/src/Extension/AjaxHandler/Image.php` (after the token check at :40)
- Modify: `CHANGELOG` (2.2.0 section, after the `~` line)
- Test: `tests/integration/src/Tests/ImageAccessTest.php`

- [ ] **Step 1: Write `ImageAccessTest`.**
  - `testFrontendUserBelowAccessLevelRefused`: the frontend Registered user, with a token scraped from a site page, POSTs `aktask=image` with `prompt="a red dot"` to the site `com_ajax`. Assert 403 + `JERROR_ALERTNOAUTHOR`, and that no new file appeared under `www/images/` (compare a recursive listing before and after).
  - `testImageShowOffRefusesEvenAdmin`: set `image_show=0`, then admin with a token gets 403. Restore it in `tearDown`.
  - `testRefusedWithoutToken`
- [ ] **Step 2: Show it fails on the old code.** Run `run.sh --no-browser --filter ImageAccess`. Expected: FAIL on the first two tests: no 403, or a provider-error response instead of the refusal. Keep this output for the report.
- [ ] **Step 3: Implement the check.**
  - Mirror `ScriptOptionsTrait.php:100-101`: refuse with `RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403)` unless `params->get('image_show', 1)` is set and `isAllowedAccessLevel(params->get('image_accesslevel', '6'))`.
  - Check whether `Extension/API/Image.php` needs the same check. If the API app's own authorisation already covers it, say so in the commit message.
- [ ] **Step 4:** Run it again. Expected: PASS. Then run the full `run.sh --no-browser`. Expected: PASS.
- [ ] **Step 5:** Add the CHANGELOG line, at most 120 characters: `# [HIGH] Users without access to image generation could still generate images through the AJAX "image" task`.
- [ ] **Step 6:** Commit the test, fix and CHANGELOG line together: "Enforce image feature visibility and access level in the AJAX image task". Put the red/green evidence in the body.

### Task 10: Playwright wiring, fixtures and smoke spec

**Files** (ported from `../akeebabackup/tests/browser/`):
- Create: `tests/browser/playwright.config.mjs`, `tests/browser/fixtures.mjs`, `tests/browser/.gitignore` (`.auth/ results/ report/`), `tests/browser/specs/auth.setup.mjs`, `tests/browser/specs/smoke.spec.mjs`
- Modify: `tests/integration/docker/run.sh` (the `run_browser_tests()` port, `--browser-grep` passthrough)

**Interfaces:**
- Produces, in `fixtures.mjs` (imports only from `../../buildfiles/playwright/lib/index.mjs`):
  - `sql(stmt)`: stdin, `#__` resolved.
  - `joomlaCli(...args)`
  - `useProvider(key)`: `JSON_SET` of `service`, `endpoint`, `apikey`, `model`, plus the image keys when present, from `process.env`, SQL over stdin.
  - `useEditor('tinymce'|'jce')`: sets the admin user's `params.editor` (`COALESCE(NULLIF(params,''),'{}')`) **and** the global `editor`.
  - `setParams(obj)`
  - `providers()`: the four keys, each with `{service, model, hasImages}`.
  - `isExempt(provider, feature)`: reads `tests/integration/exemptions.json`.
  - `articleEditUrl()`
  - `newFilesUnder(dir, since)`
- Produces: a page fixture that attaches `collectPageProblems` to every test and asserts them empty in `afterEach`.

- [ ] **Step 1:** Write the config: `defineAkeebaConfig()`, a `setup` project and a `backend` project with storage state `.auth/superuser.json` and `reducedMotion: 'reduce'`. `auth.setup.mjs` logs in via `loginToJoomlaAdmin`.
- [ ] **Step 2: Write `smoke.spec.mjs`.** For each editor in [`tinymce`, `jce`]:
  - Open the seeded article; assert the AITiny toolbar/menu entry is present.
  - Assert the AI buttons are present on the "Images and Links" tab's intro image field.
  - Assert no `PHP_ERROR_PATTERN` and no page problems.

  If the JCE button is missing, stop here and find out whether JCE Core needs a profile change. If it does, add that to `run.sh` provisioning before any feature spec.
- [ ] **Step 3:** Run `run.sh --browser-only`. Expected: smoke passes on both editors.
- [ ] **Step 4:** Commit: "Playwright wiring and smoke tests for TinyMCE and JCE (#36)".

### Task 11: Text features spec (TinyMCE and JCE, all providers)

**Files:**
- Test: `tests/browser/specs/text-features.spec.mjs`

- [ ] **Step 1: Write the spec.**
  - **Groups.** Build one `test.describe.serial(`${provider} / ${editor}`)` group per provider × editor. Each group's `beforeAll` calls `useProvider` and `useEditor`.
  - **Tests per group:** `gen`, `proofread`, `friendly`, `professional`, `concise`, `translate-greek`. Each one:
    - puts a known short input in the editor (or a prompt for `gen`)
    - triggers the action from AITiny's UI
    - waits up to 90 s for the result
    - asserts the result is non-empty and `!== input`
    - inserts it and asserts the editor content changed
  - **Greek:** `translate-greek` also asserts `/[Ͱ-Ͽ]/`.
  - **Streaming:** per provider, TinyMCE only, a test `streaming gen` with `setParams({stream: 1})` in its own `beforeAll`, restored in `afterAll`.
  - **Test titles** contain the provider and feature, so `--browser-grep` can select them.
- [ ] **Step 2:** Develop against one provider: `run.sh --browser-only --keep-containers --browser-grep 'openai / tinymce'`. Then run each other provider's TinyMCE group once, then the JCE groups. Expected: PASS.
- [ ] **Step 3:** Commit: "Browser tests for text features in TinyMCE and JCE (#36)".

### Task 12: Alt text and meta description/keywords spec

**Files:**
- Test: `tests/browser/specs/altgen-metagen.spec.mjs`

- [ ] **Step 1: Write the spec.** Groups per provider, each with `beforeAll` calling `useProvider` + `useEditor('tinymce')`.
  - **`alt text in editor`:** insert `images/aitiny-e2e/sample.png` into the article, open the AITiny alt-text action, and assert a non-empty result.
  - **`alt text in media field`:** set the intro image to the sample image and click the field's alt-text button. Assert that the alt field, which the field's `altfieldname` data attribute points to, becomes non-empty.
  - **`meta description and keywords`:** click the AITiny metagen control on the article form's Publishing tab. Assert a non-empty meta description and at least one keyword.
  - **MiniMax:** the alt-text tests are not generated (`isExempt`). Metagen runs.
- [ ] **Step 2:** Run per provider with `--browser-grep`. Expected: PASS.
- [ ] **Step 3:** Commit: "Browser tests for alt text and meta generation (#36)".

### Task 13: Image generation and editing spec (Google, OpenAI)

**Files:**
- Test: `tests/browser/specs/images.spec.mjs`

- [ ] **Step 1: Write the spec.** One group for each provider with `hasImages`; `beforeAll` calls `useProvider` + `useEditor('tinymce')`; the timeout is 240 s per test. Every test:
  - records the AJAX response's returned image path (`page.waitForResponse` on `aktask=image`)
  - asserts that exact file exists under `AKEEBA_E2E_WWW`, has PNG/JPEG/WebP magic bytes, and has non-zero dimensions
  - deletes it in `afterEach`

  The three tests:
  - **`generate from editor`:** prompt "a single red circle on white".
  - **`generate from media field`:** the intro image field's generate button.
  - **`edit from media field`:** intro image = sample, the edit button, prompt "make the background blue".
- [ ] **Step 2:** Run each provider once with `--browser-grep`. Expected: PASS.
- [ ] **Step 3:** Commit: "Browser tests for image generation and editing (#36)".

### Task 14: Documentation, memory and full matrix run

**Files:**
- Modify: `tests/integration/README.md`, `AGENTS.md` (the "Testing" section and the memory table row)
- Create: `.claude/memory/browser-tests.md`

- [ ] **Step 1: Finish the README.**
  - Requirements: Docker, global `phpunit`, Phing, Node, `op` signed in, `../buildfiles`.
  - Quick start; the options table; the `.env` / 1Password setup; the provider list and exemptions.
  - Expected cost per run, measured in Step 4.
  - Matrix rationale: 5.4/8.1 is AITiny's floor and 6/8.5 the ceiling. The maintainer has seen no installs between them. There is deliberately no middle pair.
  - The known-bug skips list.
- [ ] **Step 2: Update `AGENTS.md`.** Replace "No automated tests currently" with `composer test`, `composer test:unit`, `run.sh` and its key options, and the exemption and bug-skip rules. Add a memory row: "Before you add or change browser/E2E tests → `.claude/memory/browser-tests.md`". In that file, record the provisional conventions: provider switching via SQL on stdin, editor switching sets both the user and global params, no spec opens plugin options, and the JCE provisioning facts found in Task 10. Follow the rule / **Why:** / **How to apply:** format.
- [ ] **Step 3:** Run `composer test`. Expected: unit + HTTP + browser all PASS on Joomla 6 / PHP 8.5.
- [ ] **Step 4:** Run `tests/integration/docker/run.sh --matrix`. Expected: PASS on both pairs. Record per pair: the pass/skip counts and the notice totals OURS / CALLED / EXTERNAL. Also record the provider spend shown on each provider's usage page, if checked.
- [ ] **Step 5:** Commit: "Document the test suites (#36)".
- [ ] **Step 6: Report to the maintainer.**
  - per-pair results
  - OURS/CALLED notice highlights
  - every new bug found, as a proposed issue title + one line; do not file it
  - anything provisional in the memory file
