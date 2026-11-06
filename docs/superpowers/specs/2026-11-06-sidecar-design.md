# Sidecar (AI overlay) — Design

Issue: #48, including the design-review comment on Memory / Dream. Packaging question settled by #49: **AITiny
stays a single system plugin**; Scheduler routines, com_privacy and user-deletion handlers live in it.

This document records the decisions. Where it differs from the issue text, it says so and why.

## 1. Scope

One branch, `feature/sidecar`, one PR against `main`, built in phases:

1. Foundation: database, plugin options, access rules, housekeeping.
2. Overlay shell: status-bar button, overlay with tabs, keyboard shortcuts.
3. Ask tab and Conversations tab.
4. Image tab.
5. Per-user AI Preferences, Memory file, privacy and user-deletion integration.
6. Dream (experimental, off by default): processing, Scheduler routines, overlay trigger.
7. Documentation, translations, E2E specs.

Backend (administrator application) only. The overlay never loads in the site application, in `tmpl=component`
pages, for guests, or on non-HTML documents.

## 2. Data model

Created by the manifest's `<install><sql>` and kept current by `<update><schemas>` (MySQL and PostgreSQL). Update
files use `CREATE TABLE IF NOT EXISTS`, because an existing install has no `#__schemas` row and Joomla runs every
update file once. Uninstall drops the tables.

| Table | Columns | Indexes |
|---|---|---|
| `#__aitiny_conversations` | `id` PK, `user_id` int, `title` varchar(255), `options` text (JSON: `model`, `tone`), `created` datetime, `modified` datetime (= time of the last message), `dream_watermark` bigint default 0 (id of the last message Dream processed) | `(user_id, modified)`, `(modified)` |
| `#__aitiny_messages` | `id` PK, `conversation_id` int, `role` varchar(16) (`user` / `assistant`), `content` mediumtext (Markdown), `attachments` text (JSON list of `{name, mime}`, never the data), `created` datetime | `(conversation_id, id)` |
| `#__aitiny_memory` | `id` PK, `user_id` int, `content` text, `source` varchar(16) (`seed` / `user` / `dream` / `rollback`), `created` datetime | `(user_id, id)` |
| `#__aitiny_dream_state` | `user_id` PK, `last_run` datetime null, `lock_until` datetime null | — |

- The current memory file is the newest `#__aitiny_memory` row of the user. Only the newest **10** rows per user
  are kept.
- All datetimes are UTC (`Factory::getDate()->toSql()`).
- Deleting a conversation deletes its messages in the same code path (no FK cascades; Joomla does not use them).

## 3. Settings

### 3.1 Plugin options (new fieldsets)

**Sidecar** (`sidecar`):

| Option | Default | Notes |
|---|---|---|
| `sidecar_enabled` | 1 | Master switch for the overlay. |
| `sidecar_button` | 1 | Show the AI button in the `status` position. Users can override. |
| `sidecar_groups_allow` | `[8]` | Usergroup list. |
| `sidecar_groups_deny` | `[]` | Usergroup list. Deny wins. |
| `sidecar_shortcut_toggle` | `ALT-SHIFT-I` | |
| `sidecar_shortcut_ask` | `CTRL-SHIFT-1` | The issue's `CTRL-SHIFT--1` is a typo. |
| `sidecar_shortcut_image` | `CTRL-SHIFT-2` | |
| `sidecar_shortcut_conversations` | `CTRL-SHIFT-3` | |
| `sidecar_shortcut_new` | `ALT-SHIFT-N` | **Deviation:** the issue says `CTRL-SHIFT-N`; Chromium reserves it (incognito window) and pages can't intercept it. Agreed with the maintainer. |
| `sidecar_shortcut_delete` | `CTRL-SHIFT-BACKSPACE` | |
| `sidecar_shortcut_options` | `CTRL-SHIFT-,` | |

**Conversations** (`conversations`):

| Option | Default | Notes |
|---|---|---|
| `conversations_save` | 1 | When 0: the Conversations tab is hidden for everyone, nothing is saved and the tables are emptied (see §9). |
| `conversations_groups_allow` / `_deny` | `[8]` / `[]` | |
| `conversations_max_per_user` | 100 | 0 = no limit. |
| `conversations_max_total` | 0 | 0 = no limit. |

**Memory** (`memory`):

| Option | Default | Notes |
|---|---|---|
| `memory_enabled` | 1 | When 0: memory files and their history are deleted (§9). |
| `memory_groups_allow` / `_deny` | `[8]` / `[]` | |

**Dream** (`dream`), labelled *experimental*:

| Option | Default | Notes |
|---|---|---|
| `dream_enabled` | 0 | Off by default. |
| `dream_groups_allow` / `_deny` | `[8]` / `[]` | |
| `dream_trigger` | `overlay` | `overlay` (when the overlay opens or a new conversation starts) or `scheduler` (Scheduled Tasks only). |
| `dream_cooldown` | 15 | Minutes between overlay-triggered runs for the same user. |
| `dream_idle` | 60 | Minutes a conversation must be inactive before it's processed. |
| `dream_expiry` | 12 | Months after which an unconfirmed Dream line is dropped. |
| `dream_service`, `dream_endpoint`, `dream_apikey`, `dream_model` | empty | Empty service = use the main service and its key. A different service needs its own key (and endpoint for Custom). The model field reuses `AIModelField`. |

The Ask tab uses the **Custom…** tool's settings (`custom_*`: show, access level, model, tokens, temperature,
top_p, prompt). The Image tab uses the image generation settings (`image_*`).

### 3.2 Per-user AI Preferences

A fieldset `aitiny` on `com_users.user` (backend user edit, including Edit Account). Stored in `#__users.params`
under the `params` group, so Joomla saves them with no extra code.

| Preference | Values | Shown when |
|---|---|---|
| `aitiny_overlay` | Yes (default) / No | The edited user may use the overlay (§4) ignoring their own preference. |
| `aitiny_button` | Use Global (default) / Yes / No | as above |
| `aitiny_save` | Use Global (default) / Yes / No | as above, and conversations are enabled and allowed for them |
| `aitiny_memory` | Use Global (default) / Yes / No | as above, and memory is enabled and allowed. **Addition:** the issue has no opt-out from Memory, but a deleted memory file is re-seeded on the next message, so without this a user could never opt out. |
| `aitiny_siteinfo` | Yes (default) / No | with `aitiny_memory`. "Send Joomla, database, and PHP version with the memory". |
| `aitiny_dream` | Use Global (default) / Yes / No | as above, and Dream enabled and allowed; requires Save conversations and Memory |

"Use Global" means "follow the plugin option". A master switch that is off hides the preference.

**Owner only (review follow-up):** `aitiny_save`, `aitiny_memory`, `aitiny_siteinfo` and `aitiny_dream` are about the
user's own data (choosing No deletes it), so they are shown only on the user's own profile, like the memory file
controls. Another administrator sees `aitiny_overlay` and `aitiny_button` only. Their stored values survive another
administrator's save with no extra code: `Form::filter()` drops submitted values without a field in the form, and
`User::bind()` merges the submitted `params` into the stored ones (`Registry::loadArray()`).

Memory file controls (owner only, see §7.2) are **not** in `params`; they use a separate form group
`aitiny_memory_file` handled in `onUserAfterSave`.

## 4. Access rules

One class, `Library\Sidecar\SidecarAccess`, decides everything. It is constructed from the plugin params and a
`UserContext` value object (id, authorised group ids, user params, backend access flag, a callable for view-level
checks), so it is unit-testable without Joomla.

```
groupAllowed(feature) = (authorisedGroups ∩ allow ≠ ∅) and (authorisedGroups ∩ deny = ∅)
```

`getAuthorisedGroups()` (inherited groups included) is used: putting "Administrator" in the allow list allows
its child groups too, as everywhere else in Joomla.

| Decision | Rule |
|---|---|
| `canAsk()` | `custom_show` and view level `custom_accesslevel` |
| `canImage()` | `image_show` and view level `image_accesslevel` |
| `overlayFeatureAllowed()` | backend user (`core.login.admin`) and `sidecar_enabled` and groupAllowed(sidecar) and (`canAsk()` or `canImage()`) |
| `canUseOverlay()` | `overlayFeatureAllowed()` and pref `aitiny_overlay` ≠ 0 |
| `showButton()` | `canUseOverlay()` and pref `aitiny_button` resolved against `sidecar_button` |
| `saveConversations()` | `canUseOverlay()` and `canAsk()` and `conversations_save` and groupAllowed(conversations) and pref `aitiny_save` resolved against `conversations_save` |
| `useMemory()` | `canUseOverlay()` and `canAsk()` and `memory_enabled` and groupAllowed(memory) and pref `aitiny_memory` resolved (global = 1) |
| `sendSiteInfo()` | `useMemory()` and pref `aitiny_siteinfo` ≠ 0 |
| `useDream()` | `dream_enabled` and groupAllowed(dream) and `saveConversations()` and `useMemory()` and pref `aitiny_dream` resolved against `dream_enabled` |

Every AJAX handler re-checks these server-side; hiding UI is never the only guard.

## 5. Overlay shell

- **Button.** Injected into the `status` position. Atum renders that position by calling
  `ModuleHelper::getModules('status')` and the module renderer (see Atum's `html/layouts/status.php`), not
  `<jdoc:include>`, so the button is a **synthetic module** appended to the module list in
  `onAfterCleanModuleList` (position `status`), rendered by handling `onRenderModule` / `onAfterRenderModule` for
  that synthetic module. Fallback if that proves unworkable: insert the markup in `onAfterRender` before
  `id="header-more-items"`. The button is a `<button>` with the AITiny logo, `aria-controls` the overlay and
  `aria-expanded`.
- **Overlay.** A right-side panel ("sidecar"), `role="dialog"`, `aria-modal="false"` (the page stays usable),
  rendered from `tmpl/sidecar.php` into the document only when `canUseOverlay()`. It has three tabs: Ask, Image,
  Conversations (the last only when `saveConversations()`; Image only when `canImage()`; Ask only when
  `canAsk()`). Escape closes it. The last active tab is remembered in `localStorage`
  (`plg_system_aitiny.sidecar.tab`), wrapped in try/catch.
- **Assets.** New webpack entry `sidecar.js` → `sidecar.bundle.js`, WAM asset `plg_system_aitiny.sidecar`, and a
  stylesheet `media/css/sidecar.css` (source `media/scss/sidecar.scss`). Uses Bootstrap 5 / Atum CSS variables
  so it follows the dark mode of Atum.
- **Selection capture.** On `pointerdown` of the button and on the toggle shortcut, before focus moves, the current
  selection is captured: HTML → Markdown with `turndown` (new npm dependency), falling back to plain text; `<img>`
  elements inside the selection become image attachments (data URI via canvas, or their URL when tainted). On
  open, selected text goes into the Ask input, selected images become Ask attachments, and the Image tab receives
  the first selected image as the image to edit.

### 5.1 Keyboard shortcuts

Parser `media/src/sidecar/shortcuts.js`, pure, no imports, tested with `node --test` (`tests/js/`).

- Tokens separated by `-`, `+` or space; case-insensitive. A trailing separator character as key is allowed
  (`CTRL-SHIFT--` means key `-`; `CTRL-SHIFT-,` means key `,`).
- Modifiers: `CTRL`/`CONTROL`; `SHIFT`; `ALT`/`META`/`OPTION` → Alt; `CMD`/`WIN`/`SUPER`/`COMMAND` → OS key
  (`event.metaKey`). (The issue maps META to ALT; we follow it.)
- Keys: `A`–`Z`, `0`–`9`, `F1`–`F24`, `ESC`/`ESCAPE`, `ENTER`/`RETURN`, `LEFT`, `RIGHT`, `UP`, `DOWN`,
  `PGUP`/`PAGEUP`, `PGDN`/`PAGEDOWN`, `HOME`, `END`, `BACKSPACE`, `DEL`/`DELETE`, `INS`/`INSERT`, `SPACE`, `TAB`,
  and the punctuation `, . / ; ' [ ] \ - = ``.
- Matching uses `KeyboardEvent.code` (`KeyA`, `Digit1`, `Comma`, `F1`, …) so Shift and macOS Option don't change
  the key. Exactly the listed modifiers must be down.
- An unparseable shortcut is ignored (and logged once with `console.warn`).
- The toggle shortcut is listened for on `document` in the capture phase at all times; the others only while the
  overlay is open and the focus is inside it (the overlay is not modal: a chord typed in the page must not act on
  it). Editors (TinyMCE / JCE / CodeMirror iframes and page builders) swallow key events; this is
  documented, not worked around.
- New / Delete / Options click the active tab's button of that name if it exists and is enabled.

## 6. Ask tab

- Toolbar: **New**, **Export**, **Delete**, **Options**. Title with a pencil button for inline rename. Conversation
  area. Input (textarea; Enter sends, Shift+Enter newline) with attachments (reusing `AITinyAttachments`) and a
  Send / Stop button.
- Focus moves to the input when the tab activates.
- Default title "New conversation". After the first reply, a title is generated (`op=title`) with the same
  service and model, asynchronously; failures leave the default.
- Warnings: before the first message, the full warning (with the "saved unencrypted in the database…" sentence
  when `saveConversations()`); removed after the first message. A short line "Don't send secrets, or personal /
  sensitive information." is always visible under the input.
- The current conversation id lives in the Joomla session (`plg_system_aitiny.sidecar.conversation`), pushed in
  the script options; 0 = new conversation.
- When conversations are **not** saved, the conversation exists only in the page: the client sends the history as
  `context`, and New / Delete just clear it.
- **Replies** are rendered from Markdown with `marked` + `DOMPurify`. Each reply has a copy button with a dropdown:
  - Plain text: the rendered HTML's `innerText`, no images.
  - Markdown: the stored Markdown with image syntax removed.
  - HTML: the sanitised HTML with `<img>` removed.
  - Rich text: `ClipboardItem` with `text/html` (images inlined as data URIs when they can be fetched) and
    `text/plain`; falls back to HTML-as-text when `ClipboardItem` is unavailable.
- **Export**: the client builds a Markdown file (`# Title`, then `## You` / `## AI` sections with timestamps) and
  downloads it as `<slugified-title>.md`.
- **Delete**: deletes the conversation (no confirmation; it's the explicit toolbar action) and starts a new one. If
  Dream had processed messages from it, a notice says extracted memories stay in the memory file, with a link to
  the user's profile.
- **Options** (collapsible panel): model (select from the service's model list, default `custom_model`, plus free
  text) and tone of voice (from `voices.json`). Saved in the conversation's `options` when saved; otherwise kept in
  memory.
- **System prompt** for a reply = the Custom tool's system prompt and tone, followed by, when `useMemory()`, a
  "What you know about the user" section with the memory file, and, when `sendSiteInfo()`, a line with the Joomla,
  database (server type and version) and PHP versions, generated per request.

## 7. Memory file

### 7.1 Library

- `Library\Memory\MemoryDocument` — pure functions on Markdown text: line classification (tagged `(YYYY-MM)` at
  end of line vs. untagged), `untaggedLinesPreserved(old, new)`, `pruneExpired(text, now, months)`,
  `enforceCap(text, 4000)` (drop oldest tagged lines first), `validateRewrite(old, new)` (reject empty, over cap,
  or shorter than 50 % of a previous version of 400+ characters), `CAP = 4000`.
- `Library\Memory\MemoryRepository` — current, history (10), save (trims to 10), rollback, delete all for a user,
  truncate.
- `Library\Memory\MemorySeeder` — seed text: name; language (Joomla user language param → most frequent
  `language` of the user's articles that isn't `*` → site default language) as a language tag and its native
  name; empty sections `## About me`, `## Preferences`, `## Decisions`. No site info.
- `Library\Memory\SiteInfo` — "Joomla! x.y.z, MySQL 8.0.36, PHP 8.3.6".

When `useMemory()` and the user has no memory file, a seed is generated and saved (`source=seed`) the first time a
reply is generated.

### 7.2 Profile UI (owner only)

Shown in the `aitiny` tab only when the edited user is the current user (the MFA pattern) and either a memory file
exists or `useMemory()`:

- Markdown editor: `editor` field forced to CodeMirror (`editor="codemirror|none"`), content capped at 4,000
  characters on save (validation error when over).
- **Reset**: a button that fetches a fresh seed (`sidecarMemory`, `op=seed`) and puts it in the editor. Nothing is
  saved until the profile is saved.
- **History**: a list of stored versions (date, source, first line) with a "Restore this version on save" radio.
- **Delete my memory file**: checkbox; on save deletes the file and all history.

`onUserAfterSave` applies these only when the saved user id equals the current user id. Order: delete → rollback
→ content change (saved as `source=user` only if it differs from the version the form was opened with, carried in a
hidden `opened_version` field). If a newer version was saved meanwhile (e.g. by Dream), an unedited editor leaves it
alone; an edit still wins (last saver wins), with a message that the newer version can be restored from the history.

## 8. Image tab

Agreed with the maintainer: **generate to a temporary file, Save writes to Media Manager.**

- Toolbar: **New**, **Options** (style, size, aspect ratio from `styles.json` / the image options). Prompt input
  focused on activation. If an image was selected on the page when the overlay opened, the tab is in edit mode
  showing that image as the reference.
- `sidecarImage op=generate` calls the image service directly (no hash cache), writes the result to
  `<tmp_path>/aitiny_sidecar/<user_id>/<token>.<ext>` and returns a random 32-hex token plus a data-URI preview.
  Tokens are recorded in the session; every op checks the token belongs to the session and the current user.
  Files older than 24 hours in the user's temp folder are deleted on every generate, and every user's on backend
  page loads (at most once an hour, see §9).
- After a result: **Save** (optional filename; writes via `ImageOperations::saveImage()` to the configured image
  folder; shows the Media URI and URL with copy buttons), **Discard** (= New: deletes the temp file, clears the
  prompt), **Retry** (deletes the temp file, keeps the prompt, generates again), **Edit** (keeps the image as the
  reference, clears the prompt for an edit instruction; only when the service has img2img).
- The existing editor image modal gets the same **Edit** action (follow-up of the issue's "we can probably
  transfer this to our regular image generation"): it re-opens the modal with the generated image's media path as
  `reference_image_path`.

## 9. Housekeeping, privacy, user deletion

- **Emptying disabled features.** On each backend HTML page load (cheap `SELECT 1 … LIMIT 1` per table, only when
  the feature is off): `conversations_save = 0` → truncate conversations and messages; `memory_enabled = 0` →
  truncate memory and dream state. Also run right away in `onExtensionAfterSave` for AITiny.
- **Per-user opt-out.** On `onUserAfterSave`, when the saved user is the current user, `aitiny_save` resolving to No
  deletes that user's conversations; `aitiny_memory` resolving to No deletes their memory file and history.
- **Temporary images.** On backend HTML page loads, at most once an hour (the modification time of
  `<tmp_path>/aitiny_sidecar/.gc`), images older than 24 hours are deleted for every user, and emptied user folders
  removed.
- **Retention.** After a conversation is created: delete the user's oldest (by `modified`) beyond
  `conversations_max_per_user`, then the site's oldest beyond `conversations_max_total`. Eviction can remove
  conversations Dream has not processed yet; documented.
- **User deletion.** `onUserAfterDelete` (on success) deletes conversations, messages, memory, history, dream
  state and the user's temporary images folder.
- **com_privacy** (no `PrivacyPlugin` base class, per #49):
  - `onPrivacyCollectAdminCapabilities`: key `AITiny` (unique); a conversations notice when
    `conversations_save`, a separate memory notice when `memory_enabled` (mentions name and optional site details
    are sent to the AI provider with every conversation).
  - `onPrivacyCanRemoveData`: always `canRemove = true`.
  - `onPrivacyRemoveData`: same as user deletion, for the request's user.
  - `onPrivacyExportRequest`: domains `aitiny_conversations` (one item per message, with conversation id/title)
    and `aitiny_memory` (one item per stored version).
  - **Deviation:** export and removal act on any stored data the user has, whatever their current access. The
    issue gates the integration on access + saving enabled; that gate is applied to the capability notices only,
    because a user who lost access can still have stored data, and they're entitled to it.

## 10. Dream (experimental)

- `Library\Dream\DreamProcessor::step(int $userId): DreamResult` — one user, at most one LLM call:
  1. Acquire the user's lock (`lock_until = now + 15 min`, longer than the slowest AI call: 600 s request timeout,
     610 s PHP limit; atomic `UPDATE … WHERE lock_until IS NULL OR lock_until < now`).
  2. Pick the user's conversations with `modified < now − dream_idle` and messages with `id > dream_watermark`;
     up to a budget of 30 new messages (oldest conversations first).
  3. **Move each conversation's watermark to its newest picked message id before the LLM call.**
  4. Build the input: the current memory file; for each conversation, the 2 messages before the first new one as
     context, then the new messages, each marked `USER (may create or confirm memories)` or
     `ASSISTANT (context only, never a source)`.
  5. Call the Dream service with the fixed system prompt (`src/dream.json`), asking for the full new Markdown
     document. Prompt excludes GDPR special-category data and requires `(YYYY-MM)` tags on every line it writes
     or confirms, with this month's tag.
  6. Validate (`MemoryDocument::validateRewrite`, `untaggedLinesPreserved`); on failure keep the old version.
     Then `pruneExpired` and `enforceCap`; save as `source=dream` if changed, as a compare-and-swap: only when the
     user may still use Dream, the picked conversations still exist, and the memory file is still the version read
     before the call (`MemoryRepository::saveIfCurrent()`). Otherwise the rewrite is discarded (an edit, restore,
     deletion or erasure during the call wins); the watermarks stay moved.
  7. Release the lock (only if `lock_until` is still the value this step set) and set `last_run`; an UPDATE only,
     which never re-creates the row of a user whose data was erased meanwhile.
- `DreamProcessor::nextUser(): ?int` — a user with dirty, idle conversations for whom `useDream()` holds
  (evaluated with that user's `UserContext`).
- **Scheduler routines** (`TaskPluginTrait` in the system plugin; forms in `plugins/system/aitiny/forms/`):
  - `aitiny.dream` (resumable): runs `step()` for successive users until ~80 % of the time budget (default 10 s,
    routine param), returns `WILL_RESUME` if work remains, else `OK`. No state needed between invocations: the
    watermarks are the state.
  - `aitiny.dream.cli` (CLI only): loops until no work. AITiny sets `cli_exclusive = 1` on tasks of this routine
    when they're saved (`onContentAfterSave`, context `com_scheduler.task`); the routine also returns `NO_RUN`
    outside the CLI (for "Run Test").
  - `enhanceTaskItemForm()` is called from the existing `onPreprocessForm` handler (one handler per event).
- **Overlay trigger** (`dream_trigger = overlay`): on overlay open and on New, the client fires
  `sidecarDream op=step` without awaiting it and ignores the result. The server runs one step for the current
  user only when `useDream()`, the cooldown has passed and the lock is free; it never returns errors to the UI.

## 11. AJAX contract

All tasks: `index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=<task>`, POST, CSRF token
required, administrator application only, logged-in user only. Results are wrapped by com_ajax as
`{success, data: [result]}`, as for the existing tasks. Errors: `RuntimeException` with an HTTP code (400 bad
input, 403 access, 404 not found / not owned).

| Task / `op` | Input | Output |
|---|---|---|
| `sidecarAsk` / `send` | `conversation_id` (0 = new), `message` | `{conversation_id, message_id}`. Only when `saveConversations()`. |
| `sidecarAsk` / `reply` | `conversation_id`; when not saved: `context` (JSON `[{role, message}]`) and `message`; `images[]` (data URIs); `attachments[]` (files); `model`, `tone` | streaming: SSE proxied exactly like the `proxy` task; else `{reply, message_id}` (`message_id` null when not saved) |
| `sidecarAsk` / `saveReply` | `conversation_id`, `content` | `{message_id}`. Only if the conversation's last message is a user message. |
| `sidecarAsk` / `title` | `conversation_id` or `message` | `{title}` |
| `sidecarAsk` / `options` | — | `{models: [..], tones: {key: label}, defaultModel, defaultTone}` |
| `sidecarAsk` / `setOptions` | `conversation_id`, `model`, `tone` | `{}` |
| `sidecarConversations` / `list` | `page`, `limit`, `search`, `ordering` (`modified`/`created`/`title`), `direction` | `{items: [{id, title, created, modified}], total, page, limit}` |
| `sidecarConversations` / `load` | `id` | `{id, title, options, created, modified, messages: [{id, role, content, attachments, created}]}` |
| `sidecarConversations` / `delete` | `id` | `{hadProcessed}` |
| `sidecarConversations` / `deleteAll` | — | `{deleted, hadProcessed}` |
| `sidecarConversations` / `rename` | `id`, `title` | `{title}` |
| `sidecarConversations` / `setCurrent` | `id` | `{}` |
| `sidecarImage` / `generate` | `prompt`, `style`, `size`, `aspect_ratio`, one of `reference_token` / `reference_image` (data URI) / `reference_image_path` | `{token, preview}` |
| `sidecarImage` / `save` | `token`, `filename` (optional) | `{media, url, mediaFieldUri}` |
| `sidecarImage` / `discard` | `token` | `{}` |
| `sidecarDream` / `step` | — | `{}` (always 200) |
| `sidecarMemory` / `seed` | — | `{content}` (own user only) |

Script options key `plg_system_aitiny_sidecar` (pushed only when `canUseOverlay()`): endpoints, tab flags, `save`,
`stream`, `currentConversation`, `shortcuts`, `dreamOnOverlay`, image options (styles, sizes, aspect ratios,
defaults, `img2img`), `attachments` limits, `profileUrl`.

## 11a. Testing

- **Unit (PHPUnit, offline).** `joomla/database` becomes a dev dependency so repository tests run on in-memory
  SQLite (tables created from a SQLite variant of the schema in `tests/unit/Support/`). Covered: `SidecarAccess`
  truth table; repositories (CRUD, ownership, search, ordering, pagination, retention, history trimming,
  rollback); deletion cascades and privacy export/removal; `MemoryDocument` (untagged-line guard, expiry, cap
  pruning, validation); `MemorySeeder` language inference; `DreamProcessor` with `FakeRequest` (watermark moved
  before the call, idle rule, lock, rejection keeps old version, assistant lines context only).
- **JS (node --test).** Shortcut parser and matcher.
- **E2E (written, not run in the cloud session).** PHPUnit-over-HTTP access tests for the new tasks; Playwright
  specs for the overlay (open/close/toggle shortcut, tab memory, Ask with the echo stub, conversations CRUD, image
  generate/save, profile memory controls). The maintainer runs them locally before merging.

## 12. Documentation

New pages under "Using the plugin": `sidecar.md` (overview, button, shortcuts and the editor limitation),
`sidecar-ask.md`, `sidecar-image.md`, `sidecar-conversations.md`, `sidecar-preferences.md`
(per-user and group settings), `memory.md` (Memory and Dream: how and why, trigger trade-offs, idle rule, eviction
trade-off, deletion doesn't remove extracted memories, date tags / untagged lines are permanent, cheap models,
running cost, cross-provider policy note), plus updates to `plugin-params.md`, `shortcuts.md`, `user-groups.md`,
`security-considerations.md` and `_manifest.json`. CHANGELOG entry.
