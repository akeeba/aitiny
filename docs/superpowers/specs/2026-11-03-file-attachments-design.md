# File attachments for generative AI

## Purpose and scope

Implement GitHub issue #31: allow users to attach files to generative AI requests made through AITiny's **Custom…** tool. Attachments must work in TinyMCE and JCE, use provider-specific capabilities, and never leave temporary uploads behind.

User-defined custom actions retain their current one-click initial request. Their Retry and Continue Conversation views may include attachments. Built-in presets never accept attachments. Retry and Continue Conversation clear earlier file inputs, so users must re-attach files.

The implementation supports at most 10 files per request. Each file and the combined file size must not exceed the smaller of 32 MiB, PHP's `upload_max_filesize`, or PHP's `post_max_size`. Both browser and server enforce these limits. Browser validation is for user experience; server validation is authoritative.

## Attachment model

Add two immutable value objects under `src/Library/AITypes/`:

- `Attachment` describes a validated local file: absolute path, original filename, content-detected MIME type, and byte size.
- `EmbeddedAttachment` describes an attachment ready for an AI request: original filename, MIME type, and data URI.

The objects expose read-only getters and do not contain upload, provider, or Joomla application logic. Prompt arrays may contain strings, context arrays, existing message objects, or `EmbeddedAttachment` objects. Public service PHPDoc will describe this expanded input contract.

## Upload lifecycle

Add `src/Library/Helper/FileUpload.php` with distinct public static methods:

- `handleUploadedFiles()` validates and moves incoming files into Joomla's configured temp directory, returning `Attachment[]`.
- `embedFilesAsDataUris()` reads `Attachment[]` and returns `EmbeddedAttachment[]` containing base64 data URIs.
- `cleanupTempFiles()` deletes the files represented by `Attachment[]` when they still exist.
- `resolveMaxUploadBytes()` parses PHP shorthand byte values and returns the effective limit, capped at 32 MiB. Non-positive PHP limits mean no PHP-imposed limit; the 32 MiB cap still applies.

The AJAX handlers retrieve `attachments` through Joomla's input layer. Empty file inputs are ignored. Any other upload error is reported. The handler rejects more than 10 actual files, a file larger than the effective limit, or combined files larger than that limit.

Validation and upload happen in this order:

1. Check the use case and provider capability.
2. Check upload errors, file count, individual sizes, and combined size.
3. Run `Joomla\CMS\Filter\InputFilter::isSafeFile()` for null bytes, forbidden extensions, PHP tags, and phar stubs.
4. Detect the actual MIME type using `finfo_file()` and require an exact match in the provider's supported list. Never trust `$_FILES['type']` for server validation.
5. Generate a unique safe destination name in Joomla's temp directory and move the upload using `Joomla\Filesystem\File::upload()`.

If any step fails after one or more files have been moved, `handleUploadedFiles()` cleans up those files before throwing. Both AJAX handlers wrap embedding and the AI call in `try`/`finally`, so temporary files are removed after success, provider errors, local errors, and streaming completion. Cleanup receives only paths created by the upload helper.

## Provider capabilities and serialisation

Add `getSupportedAttachmentMimeTypes(): array` to `AIServiceInterface`. `AbstractOpenAICompatService` returns an empty array by default, so providers must explicitly opt in.

| Provider | MIME types |
| --- | --- |
| Anthropic | `image/jpeg`, `image/png`, `image/gif`, `image/webp`, `application/pdf` |
| OpenAI | `image/jpeg`, `image/png`, `image/gif`, `image/webp` |
| Google | `image/jpeg`, `image/png`, `image/gif`, `image/webp` |
| Custom | `image/jpeg`, `image/png`, `image/gif`, `image/webp` |
| All others | none |

`AbstractOpenAICompatService::mapUserPrompt()` dispatches `EmbeddedAttachment` objects to a provider-specific attachment message builder. The default builder throws because attachments are unsupported. Supporting providers override it:

- OpenAI, Google, and Custom create their existing OpenAI-compatible image message type.
- Anthropic creates its existing image message for images and a new `Anthropic\DocumentMessage` for PDFs.

`DocumentMessage` serialises as an Anthropic `document` content block with a base64 source containing `media_type` and `data`. Data URI parsing reads only the header and splits once before the payload; it must not regex-match an entire base64 document.

Requests containing base64 payloads must not write those payloads to debug logs. The request logger will substitute a short omission notice when a request body contains base64 data.

## AJAX request flow

`Generate` and `Proxy` share the same attachment semantics:

1. Perform the existing CSRF, use-case, access-level, and service checks.
2. If files were submitted, require the use case to be `custom` or begin with `customaction`. Reject attachments for every built-in preset even when the request is crafted manually.
3. Require a non-empty provider MIME list and pass that list to upload validation.
4. Embed the validated attachments and append them to the typed prompt array after the context and text prompts.
5. Invoke the existing streaming or non-streaming service method.
6. Delete all moved temp files in `finally`.

No attachment data is added to conversation history. A custom action's first request remains unchanged and normally has no files; its follow-up requests can include them.

## Browser options and UI

`ScriptOptionsTrait` adds an `attachments` object:

- `maxFiles`: 10.
- `maxBytes`: the server's effective per-file and combined limit.
- `mimeTypes`: the active text provider's supported list.

An empty MIME list hides all attachment controls. Script-option capability failures fail closed to an empty list.

The shared modal template gains an attachment card containing:

- An **Add Attachment** button.
- A container for dynamically created upload rows.
- An accessible, polite live region for validation errors.

Each **Add Attachment** click creates one labelled, empty, single-file input. Every row has its own **Remove Attachment** button which removes that field and selected file. The Add button becomes unavailable at 10 rows and becomes available again after removal. File inputs use the provider MIME list as their `accept` attribute.

The modal validates on file selection and before calling the send callback:

- No more than 10 files.
- Each file no larger than `maxBytes`.
- Combined files no larger than `maxBytes`.
- A non-empty browser-reported MIME type must be in `mimeTypes`; an empty browser type is left for server detection.

Validation errors prevent submission, are announced through the live region, and are cleared when the user corrects the selection. Removing a row immediately updates combined-size validation.

`AITinyModal` passes the current `File[]` to its send callback. `AITinyAPI.generate()` accepts an optional attachment list and appends each file as `attachments[]` to the existing `FormData`; it does not set a manual `Content-Type` header. CSRF and existing prompt/context fields remain unchanged.

The built-in Custom… flow enables attachments whenever the provider supports them. Custom actions enable the controls only in their modal's Retry and Continue Conversation flows, not their immediate first request. Other presets disable them. Closing, Retry, and Continue Conversation clear all upload rows and errors. TinyMCE (`plugin.js`) and JCE (`jce_plugin.js`) receive equivalent wiring.

## Language and documentation

Write the user documentation after the attachment implementation is complete, before final end-to-end verification.

Add front-end and server language strings for attachment controls, count/size/MIME errors, unsafe uploads, and upload failures. Register every JavaScript-used key in `LanguageTrait`. Add the keys to en-GB and all shipped translations: el-GR, fr-FR, de-DE, es-ES, it-IT, and pt-PT. Follow the project's glossaries and Joomla INI escaping rules.

Update the user documentation with:

- The Custom… attachment workflow and add/remove controls.
- File count and effective size limits.
- The provider/MIME support matrix and hidden button for unsupported providers.
- Custom-action follow-up behaviour and the need to re-attach after Retry or Continue Conversation.
- The fact that files are uploaded to the Joomla server and sent to the configured AI provider.

Add a terse feature entry to the current CHANGELOG section.

## Verification

The repository has no automated test suite, so do not add test scaffolding. Use focused executable verification with mocked Joomla dependencies where necessary:

- PHP shorthand size parsing and the 32 MiB cap.
- File count, per-file size, combined size, actual MIME, and unsupported-provider rejection.
- Cleanup after partial upload failure, AI success, and AI exceptions.
- OpenAI-compatible image payloads and Anthropic image/PDF payloads.
- Rejection of attachments for built-in use cases.

Run PHP syntax checks on changed PHP files and `npm run build` for the browser deliverable. Validate every edited INI file and compare its keys with en-GB. Exercise the real Custom… flow in an available Joomla site/browser, including adding and removing fields and confirming temporary-file cleanup; report any environment-dependent verification that cannot be completed.

## Explicit non-goals

- No Files API or server-side provider file references.
- No PDF support for OpenAI, Google, or Custom in this version.
- No attachments for built-in presets.
- No preservation of file inputs across Retry or Continue Conversation.
- No change to custom actions' immediate first-request behaviour.
- No support for pre-uploaded Joomla media files yet; the typed attachment/embedding separation only prepares for that future feature.
