# File Attachments Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add secure, provider-aware file attachments to AITiny Custom… requests and custom-action follow-up requests in TinyMCE and JCE.

**Architecture:** Validated uploads become immutable local `Attachment` objects, then immutable `EmbeddedAttachment` objects for provider-specific message serialisation. A shared upload helper and shared browser attachment controller keep size/MIME validation and cleanup consistent across both AJAX handlers and both editor integrations.

**Tech Stack:** PHP 8.1+, Joomla 5.4–6.2 APIs, ES6 private fields/classes, FormData/Fetch, Webpack 5.

**Spec:** `docs/superpowers/specs/2026-11-03-file-attachments-design.md`

## Global Constraints

- Support PHP `>=8.1 <8.7` and Joomla `>=5.4.0 <6.3`; do not use PHP 8.2-only syntax such as readonly classes.
- Support at most 10 files; each file and their combined size must not exceed `min(32 MiB, upload_max_filesize, post_max_size)`.
- Only `custom` and `customaction…` use cases accept attachments; custom actions keep their one-click initial request.
- Provider MIME lists are exactly those in the spec; every other provider defaults to no attachment support.
- Use Joomla input, `InputFilter::isSafeFile()`, content-based `finfo_file()`, and `File::upload()`; never trust browser MIME metadata on the server.
- Always remove moved uploads in `finally`; do not log base64 request bodies.
- Do not add automated test scaffolding to this repository, which currently has no tests. Use executable focused checks and the standard build.
- Add every new language key to all seven shipped languages and register JavaScript-used keys in `LanguageTrait`.
- Write user documentation after implementation is complete, before final end-to-end verification.
- Do not create Git commits unless the operator explicitly asks.

## Review Focus

- Empty upload rows and `UPLOAD_ERR_NO_FILE`: ignore them without hiding real upload errors; Task 1 checks both cases.
- PHP shorthand and zero limits: parse values correctly while retaining the 32 MiB ceiling; Task 1 checks `K`, `M`, `G`, zero, and the cap.
- Crafted preset requests and unsupported providers: reject before upload or AI traffic; Tasks 2 and 3 check capability defaults and use-case guards.
- Partial uploads and thrown provider exceptions: delete every already-moved temp file; Tasks 1 and 3 check both cleanup paths.
- Dynamic add/remove rows and retry state: combined size must use current files only, with stale selections cleared; Task 4 checks the real browser controller behaviour where available.

---

### Task 1: Typed attachments and secure upload lifecycle

**Files:**
- Create: `plugins/system/aitiny/src/Library/AITypes/Attachment.php`
- Create: `plugins/system/aitiny/src/Library/AITypes/EmbeddedAttachment.php`
- Create: `plugins/system/aitiny/src/Library/Helper/FileUpload.php`

**Interfaces:**
- Consumes: Joomla application `tmp_path`, Joomla file-input arrays, and a provider MIME list.
- Produces: `Attachment::__construct(string $path, string $originalName, string $mimeType, int $size)` with `getPath()`, `getOriginalName()`, `getMimeType()`, and `getSize()` getters.
- Produces: `EmbeddedAttachment::__construct(string $originalName, string $mimeType, string $dataUri)` with corresponding getters.
- Produces: `FileUpload::resolveMaxUploadBytes(): int`.
- Produces: `FileUpload::handleUploadedFiles(array $files, array $supportedMimeTypes, ?int $maxBytes = null): array` returning `Attachment[]`.
- Produces: `FileUpload::embedFilesAsDataUris(array $attachments): array` returning `EmbeddedAttachment[]`.
- Produces: `FileUpload::cleanupTempFiles(array $attachments): void`.

- [ ] **Step 1: Add the immutable value objects**

Use private constructor-assigned properties and public getters, with constructor validation for non-empty path/MIME/data URI and non-negative size as appropriate. Do not add Joomla dependencies to either object.

- [ ] **Step 2: Implement limit resolution and upload validation**

`resolveMaxUploadBytes()` parses PHP shorthand case-insensitively, treats non-positive PHP limits as unlimited, and caps at `32 * 1024 * 1024`. `handleUploadedFiles()` ignores only `UPLOAD_ERR_NO_FILE`, rejects malformed entries and other upload errors, uses actual temp-file sizes, and enforces count, individual size, combined size, safe-file checks, and exact content-detected MIME matching. Require a non-empty supported MIME list.

- [ ] **Step 3: Implement moving, embedding, and cleanup**

Generate cryptographically random destination names using an extension derived from the validated MIME type, move using `File::upload()`, and clean up earlier moves on any failure. Embedding checks readability and uses `base64_encode()` with the already detected MIME type. Cleanup is idempotent and unlinks only existing files represented by the supplied `Attachment` objects.

- [ ] **Step 4: Verify the lifecycle with focused PHP checks**

Run `php -l` on all three files. Using mocked Joomla classes and temporary fixture files supplied through standard input to PHP, assert: 10-file limit; per-file and combined rejection; ignored empty rows; rejection of real upload errors; MIME spoof rejection; 32 MiB cap and shorthand parsing; cleanup after a later-file failure; valid data URI embedding; idempotent cleanup.

Expected: all assertions pass and no fixture files remain.

### Task 2: Provider capabilities and attachment messages

**Files:**
- Create: `plugins/system/aitiny/src/Library/AITypes/Messages/Anthropic/DocumentMessage.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/AIServiceInterface.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/AbstractOpenAICompatService.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/Anthropic/Service.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/OpenAI/Service.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/Google/Service.php`
- Modify: `plugins/system/aitiny/src/Library/AIService/Custom/Service.php`
- Modify: `plugins/system/aitiny/src/Library/Request/OpenAIRequest.php`

**Interfaces:**
- Consumes: `EmbeddedAttachment` from Task 1.
- Produces: `AIServiceInterface::getSupportedAttachmentMimeTypes(): array`.
- Produces: `AbstractOpenAICompatService::createAttachmentMessage(EmbeddedAttachment $attachment): MessageInterface`, protected and unsupported by default.
- Produces: Anthropic `DocumentMessage` accepting a PDF data URI and serialising a `document` content block.

- [ ] **Step 1: Add the capability contract and safe defaults**

Add the interface method and public base implementation returning `[]`. Add the protected base message builder which throws the unsupported-attachment exception. Expand prompt PHPDoc to include `EmbeddedAttachment` objects.

- [ ] **Step 2: Dispatch typed attachments to provider builders**

Update `mapUserPrompt()` so an `EmbeddedAttachment` becomes the message returned by `createAttachmentMessage()` with role USER. Preserve all existing string, context, image data-URI, and `MessageInterface` handling.

- [ ] **Step 3: Implement provider lists and builders**

Return the exact spec lists in Anthropic, OpenAI, Google, and Custom. OpenAI/Google/Custom build their OpenAI-compatible `ImageMessage`; Anthropic selects `ImageMessage` for its four image MIME types and `DocumentMessage` for `application/pdf`, rejecting anything else.

- [ ] **Step 4: Implement Anthropic PDF serialisation and log omission**

`DocumentMessage` extends `AbstractMessage`, stores the data URI, uses type `document` and payload key `source`, and parses only the URI header before returning `type: base64`, `media_type: application/pdf`, and the unchanged base64 data. In `OpenAIRequest`, replace request-body debug logging with an omission notice whenever the body contains `;base64,`.

- [ ] **Step 5: Verify provider payloads**

Run PHP syntax checks on changed files. With mocked Joomla dependencies, assert every provider list, the empty default, OpenAI image serialisation, Anthropic image serialisation, exact Anthropic PDF serialisation, and rejection of an unsupported embedded MIME type.

Expected: all assertions pass; no full base64 payload appears in the request-log check.

### Task 3: Attach both AJAX handlers with guaranteed cleanup

**Files:**
- Modify: `plugins/system/aitiny/src/Extension/AjaxHandler/Generate.php`
- Modify: `plugins/system/aitiny/src/Extension/AjaxHandler/Proxy.php`

**Interfaces:**
- Consumes: all `FileUpload` methods, `Attachment[]`, `EmbeddedAttachment[]`, and provider MIME capabilities from Tasks 1–2.
- Produces: `attachments[]` support in non-streaming and streaming custom requests.

- [ ] **Step 1: Retrieve and guard uploaded files**

Read `attachments` using `$this->getApplication()->getInput()->files->get('attachments', [])`. When the submitted value is non-empty, require `custom` or a `customaction…` key and a non-empty provider MIME list before processing. Built-in presets and unsupported providers fail closed.

- [ ] **Step 2: Embed and append attachments**

Initialise `$attachments = []`; inside `try`, call `handleUploadedFiles()`, `embedFilesAsDataUris()`, and merge the embedded objects after the existing context/text prompt entries. Pass the expanded array to the existing service call.

- [ ] **Step 3: Guarantee cleanup**

Wrap upload, embedding, and the AI invocation in the same `try`/`finally`; call `cleanupTempFiles($attachments)` in `finally`. Preserve existing logging and exception propagation. Apply equivalent ordering to Proxy despite its `never`-returning service method.

- [ ] **Step 4: Verify handler behaviour**

Run PHP syntax checks. With mocked application/input/service objects, assert crafted preset attachments are rejected before service invocation, unsupported providers are rejected, valid custom attachments reach the typed prompt, and temp files are deleted after return and after a thrown provider exception in both handlers.

Expected: all assertions pass and no temp files remain.

### Task 4: Expose capabilities and add the modal attachment controller

**Files:**
- Create: `plugins/system/aitiny/media/src/attachments.js`
- Modify: `plugins/system/aitiny/src/Extension/PluginTrait/ScriptOptionsTrait.php`
- Modify: `plugins/system/aitiny/tmpl/modal.php`
- Modify: `plugins/system/aitiny/media/src/modal.js`

**Interfaces:**
- Consumes: active service configuration and `FileUpload::resolveMaxUploadBytes()`.
- Produces: script options `attachments: {maxFiles: 10, maxBytes: number, mimeTypes: string[]}`.
- Produces: `AITinyAttachments.configure({enabled, maxFiles, maxBytes, mimeTypes}): void`, `clear(): void`, `getFiles(): File[]`, `validate(): boolean`, and `setDisabled(boolean): void`.
- Produces: modal config `attachments: {enabled: boolean, maxFiles: number, maxBytes: number, mimeTypes: string[]}` and send callback fourth argument `File[]`.

- [ ] **Step 1: Push attachment options**

Instantiate the configured text service using `AIServiceFactory` and `AIServiceConfiguration::fromPlugin()`. Add the three attachment options, catching capability/setup failures with an empty MIME list while retaining count and byte limits.

- [ ] **Step 2: Add semantic template controls**

Add an initially hidden attachment card with a visible label, Add Attachment button, empty rows container, and `aria-live="polite"` validation element. Use type `button` for all dynamic controls and unique label/input associations.

- [ ] **Step 3: Implement the dynamic attachment controller**

Each Add click creates one empty single-file row with its own Remove Attachment button; Add is unavailable at 10 rows and available after removal. Apply `accept`, enforce per-file/combined/count limits and non-empty browser MIME membership, announce errors, and recompute after every selection/removal. `getFiles()` returns only current non-empty selections; `clear()` removes all rows/errors; `setDisabled()` controls all current inputs and buttons without hiding capability controls.

- [ ] **Step 4: Integrate the modal lifecycle**

Configure the controller in `open()`. In `onSend()`, validate before invoking the callback or changing history, pass files as the fourth callback argument, and disable attachment controls during submission. Clear and re-enable controls on close, Retry, and Continue Conversation; Stop only re-enables them and preserves the current selections. Hide the whole card when disabled or when `mimeTypes` is empty.

- [ ] **Step 5: Verify syntax and controller behaviour**

Run `npm run dev`. In the available browser/Joomla environment, assert 10-row cap, independent row removal, combined-size recalculation, MIME/count/size errors, no send callback after invalid input, and cleared rows after close/Retry/Continue.

Expected: Webpack succeeds and browser checks show the specified behaviour.

### Task 5: Send files from API, TinyMCE, and JCE

**Files:**
- Modify: `plugins/system/aitiny/media/src/api.js`
- Modify: `plugins/system/aitiny/media/src/plugin.js`
- Modify: `plugins/system/aitiny/media/src/jce_plugin.js`

**Interfaces:**
- Consumes: modal send callback `File[]` and script attachment options from Task 4.
- Produces: `AITinyAPI.generate(useCase, prompt, context = [], tone = '', attachments = [])`.

- [ ] **Step 1: Extend FormData construction**

Accept the optional fifth argument, pass it through `#fetchFromBackend()`, and append each current file as `attachments[]` using its filename. Keep CSRF, prompt, context, streaming, and automatic multipart headers unchanged.

- [ ] **Step 2: Wire the built-in Custom… flows**

In both editor plugins, accept the callback's fourth argument and pass it to `api.generate()`. Enable modal attachments with the global attachment options when the MIME list is non-empty.

- [ ] **Step 3: Wire custom-action follow-ups without changing initial actions**

In both `generateAndInsert()` implementations, enable attachments only when `useCase.startsWith('customaction')`. Leave the initial `api.generate(useCase, prompt)` call unchanged; subsequent modal sends pass files. Keep all built-in presets disabled.

- [ ] **Step 4: Build and inspect the request**

Run `npm run build`. In a real browser request, verify multipart fields contain the expected files only for Custom… and custom-action follow-ups, with no files for initial custom actions or built-in presets.

Expected: production build succeeds and request payloads match the use-case rules.

### Task 6: Add complete language coverage

**Files:**
- Modify: `plugins/system/aitiny/src/Extension/PluginTrait/LanguageTrait.php`
- Modify: `plugins/system/aitiny/language/en-GB/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/el-GR/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/fr-FR/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/de-DE/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/es-ES/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/it-IT/plg_system_aitiny.ini`
- Modify: `plugins/system/aitiny/language/pt-PT/plg_system_aitiny.ini`
- Modify: `build/glossaries/*.md` only where a new attachment term is missing.

**Interfaces:**
- Consumes: UI and server errors introduced in Tasks 1–5.
- Produces: localised attachment controls and errors in every shipped language.

- [ ] **Step 1: Add canonical en-GB strings**

Add `PLG_SYSTEM_AITINY_MODAL_ATTACHMENTS`, `PLG_SYSTEM_AITINY_MODAL_ATTACHMENT`, `PLG_SYSTEM_AITINY_MODAL_ADD_ATTACHMENT`, and `PLG_SYSTEM_AITINY_MODAL_REMOVE_ATTACHMENT`. Add shared errors `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_COUNT`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_TOTAL_SIZE`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UPLOAD`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_UNSAFE`, `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_READ`, and `PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED`, with stable `%s`/`%d` placeholders where values are shown. Use British English and Joomla escaping.

- [ ] **Step 2: Register and translate**

Register all JavaScript-used strings in `LanguageTrait`. Translate every new key into el-GR, fr-FR, de-DE, es-ES, it-IT, and pt-PT using each language's glossary; preserve placeholders, brand names, escaped double quotes, and plain apostrophes.

- [ ] **Step 3: Validate language files**

For every edited INI file, run `php -r 'var_dump(parse_ini_file($argv[1]) !== false);' path/to/file.ini`, diff keys against en-GB, and search edited files for invalid `''` and `\'` escapes.

Expected: every file parses, key sets are identical, and no invalid escapes are present.

### Task 7: Document the completed feature and add release metadata

**Files:**
- Modify: `documentation/aitiny/using-in-tinymce.md`
- Modify: `documentation/aitiny/ai-service-reference.md`
- Modify: `CHANGELOG`

**Interfaces:**
- Consumes: the completed behaviour from Tasks 1–6.

- [ ] **Step 1: Document usage and privacy**

After implementation is complete, document Add/Remove Attachment controls, 10-file and effective byte limits, Custom… usage, custom-action follow-up-only behaviour, re-attachment after Retry/Continue, and upload to Joomla followed by transmission to the configured provider.

- [ ] **Step 2: Document provider support and changelog**

Add the exact provider/MIME matrix and hidden-controls behaviour to the service reference. Add one current-version `+` CHANGELOG line, at most 120 characters, describing attachment support.

- [ ] **Step 3: Verify documentation accuracy**

Compare every statement against the completed code and the spec; check documentation Markdown links and CHANGELOG ordering.

Expected: no documented behaviour differs from the implementation.

### Task 8: Final deliverable verification

**Files:**
- Verify all changed source, template, language, documentation, and generated `media/js` bundle files.

- [ ] **Step 1: Run static and build checks**

Run `php -l` on every changed PHP file, all INI/key checks from Task 6, and `npm run build` on the final tree.

Expected: all commands exit successfully.

- [ ] **Step 2: Exercise the end-to-end scenario**

In an available Joomla site with a configured supporting provider, use Custom… to add/remove multiple fields, submit valid and invalid files, verify generated content, inspect provider payloads where possible, and confirm temp cleanup after success and failure. Repeat for JCE and a custom-action follow-up; verify a preset and unsupported provider expose no attachment controls.

Expected: the issue workflow succeeds and no temporary uploads remain. If a Joomla/provider environment is unavailable, finish all other checks and explicitly report this scenario as unverified.

- [ ] **Step 3: Inspect the final diff**

Run `git diff --check` and `git status --short`; review for unintended files, stale comments, missing generated bundles, and all spec requirements.

Expected: no whitespace errors or unrelated changes, with any unverified environment-dependent item clearly disclosed.
