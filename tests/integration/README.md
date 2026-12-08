# AITiny E2E tests

The Docker-based end-to-end suite under `tests/integration` is only available to Akeeba staff as it requires an internal version of `buildfiles` which contains the common code for these tests.

A throwaway Joomla site in Docker, with JCE and the AITiny build installed. Tests of AITiny's interface talk to dummy
AI services (see [Dummy AI services](#dummy-ai-services)); tests of each provider integration talk to **live** AI
providers (MiniMax, OpenAI, Google, Anthropic). PHPUnit drives it over HTTP (`src/Tests/`); Playwright drives it in a
real browser (`../browser/`).

> Every full run makes real, paid API calls: a few dozen short text requests and a couple of small images, i.e. a few
> US cents, `--matrix` about twice that. Develop one spec and one provider at a time (`--browser-grep`, `--filter`,
> `--keep-containers`) and run everything before a release.

## Requirements

- Docker (Docker Desktop on macOS).
- `phpunit` installed globally (`composer global require phpunit/phpunit`) and on your `PATH`.
- Phing (builds the package), Node.js (Playwright), `unzip`, `curl`.
- `../buildfiles` checked out next to this repository: the shared Docker images, Playwright toolchain and Joomla
  downloader live there.
- The 1Password CLI (`op`), signed in, when `.env` holds `op://` references.

## Quick start

```bash
tests/integration/docker/run.sh                # Joomla 6 on PHP 8.5: PHPUnit, then Playwright
tests/integration/docker/run.sh --matrix       # both supported Joomla/PHP pairs
composer test                                  # the unit tests, then the above
```

The first run copies `docker/env.dist` to `docker/.env` (git-ignored). Point the `AITINY_*_APIKEY` values at your
1Password items (`op://Vault/Item/field`). `run.sh` resolves them with `op read` before anything else; a value which
is missing or does not resolve stops the run before Docker starts, naming the setting (never its value).

When `op` cannot reach the 1Password app from the shell running the script, resolve the references in a shell where
it can; values already in the environment override `.env`:

```bash
op run --env-file=tests/integration/docker/.env -- tests/integration/docker/run.sh
```

## Remote host

The whole suite can run on another machine over SSH instead: `run.sh --host=HOST`, `E2E_DOCKER_HOST` (environment or
`docker/.env`), or `e2e.docker.host` in your `build.properties`. `--host=local` forces this machine. Every run on the
host gets its own slot (staging tree, Compose project and ports), so any number can run at once, also from Git
worktrees. Playwright reports and traces and the PHP notices reports come back into `tests/integration/remote-results/`.
`HTTP_PORT` and `DB_PORT` apply to local runs only; a kept remote stack (`--keep-containers`, `--no-tests`) prints its
ports and the `ssh -L` command to reach it, and `run.sh --host=HOST --down` takes it down.

1Password is read **on the machine which launches the tests**, never on the host. The `AITINY_*_APIKEY` values (and any
other provider setting which is an `op://` reference) are resolved there, removed from the copied `.env`, and sent over
SSH's standard input. `AITINY_JCE_PRO_KEY` is read only for `--jce-pro`, and its line is never copied. The host does not
need `op`. The keys do end up in the throwaway site's database, which is removed with the stack; a kept stack keeps it
until `--down`. The `op run` recipes above and below work on the local machine; with a remote host plain `run.sh` is
enough, as long as `op` works in the launching shell. `--reset-env` resets only the copy on the host, so use it locally.

Details and host requirements (the host also needs `phpunit`, `perl`, `shasum` and `openssl`): "Remote E2E hosts" in the sibling
`buildfiles` repository's README.

## Options

| Option | What it does |
|---|---|
| `-j`, `--joomla=VERSION` | Joomla version for this run (`6`, `5.4`, `6.2.0`; partial versions mean the latest stable) |
| `-p`, `--php=VERSION` | PHP version for this run (`8.1` … `8.5`) |
| `--matrix` | Every pair in `../buildfiles/docker/e2e/matrix`, one full provision-test-teardown cycle each |
| `--filter=PATTERN` | Only the PHPUnit tests matching PATTERN |
| `--browser-grep=RE` | Only the browser tests whose title matches RE, e.g. `'openai / tinymce'`, `'/ images'`. RE is matched against the full title path (project, file, `describe`), so a leading `^` matches nothing |
| `--jce=2\|3` | JCE line to install: `2` (default, latest 2.9.99.x) or `3` (latest 3.x). Every JCE spec runs on either |
| `--jce-pro` | Install JCE Pro instead of JCE Core; needs your joomlacontenteditor.net download key as `AITINY_JCE_PRO_KEY` in `.env` |
| `--skip-build` | Install the newest `release/plg_system_aitiny-*.zip` instead of running `phing git` |
| `--keep-containers` | Leave the site up afterwards, to re-run tests against it in seconds |
| `--no-tests` | Provision the site and stop (the site stays up) |
| `--no-browser` / `--browser-only` | Skip the Playwright suite / run only the Playwright suite |
| `--down` | Tear everything down and exit |
| `--reset-env` | Back up `.env` to `.env.bak` and recreate it from `env.dist` |

Iterating against a kept-up site:

```bash
tests/integration/docker/run.sh --keep-containers --no-browser
OP_BIOMETRIC_UNLOCK_ENABLED=true op run --env-file=tests/integration/docker/.env -- \
    phpunit -c phpunit-integration.xml --filter ImageAccess
cd tests/browser && OP_BIOMETRIC_UNLOCK_ENABLED=true op run --env-file=../integration/docker/.env -- \
    env AITINY_E2E_DOCKER_DIR=$PWD/../integration/docker node ../../../buildfiles/playwright/run.mjs test --grep 'google /'
tests/integration/docker/run.sh --down
```

## What runs

| Suite | Covers |
|---|---|
| `PluginInstalledTest` | AITiny and JCE installed; AITiny's editor integration loads on the article form in both editors |
| `AjaxAccessTest` | Every AI task refuses requests without the anti-CSRF token, from backend guests and from users below the access level; a control request gets a reply (text dummy) |
| `AccessWarningTest` | With AITiny's own plugin Access not Public, backend pages warn the Super User, whose "Set the Access to Public" link (anti-CSRF token required; internal return URLs only) fixes it; the options page shows the warning as a field instead; no warning while the Access is Public, and frontend users never see or trigger anything |
| `ImageAccessTest` | The image task honours the image feature's visibility and access level (guests in both applications, Registered users, feature off) |
| `WebServicesAccessTest` | The Joomla API endpoints, with API tokens: on Joomla 5.4.11+ / 6.2.1+ users without Access Web Services (`core.api`) get a 403, and get through once granted it; Super Users and users with it generate text (text dummy); a user with only Web Services Login, and one below the feature's Access level, get a JSON 403 on every Joomla version; a request without a token gets a JSON 401 |
| `ImagePromptTest` | "Generate image prompt from article" sends the article text as written (no AI calls: the Custom service points at the `docker/fixtures/echo-ai.php` stub, which echoes the prompt back) |
| `DockerSqlTest` | The suite's SQL helper returns every row and column, empty values included |
| `ModelsTest` | Each provider's model list loads and still offers the test model |
| `UpdateMigrationTest` | Installing the package over a 2.1.0-style install (an update) renames the saved per-action token options, keeping a value already saved under the new name, and replaces retired image models, and the Imagen service with Gemini |
| `UntouchedInstallTest` | With the options as the installer stores them (never saved), the article form loads AITiny, and Generate works once only the provider settings are added (one MiniMax request) |
| `SidecarAccessTest` | Every op of the AI overlay's tasks (`sidecarAsk`, `sidecarConversations`, `sidecarImage`, `sidecarMemory`) refuses guests (backend and site), requests without the token, the site application (even a Super User) and Registered users; unknown ops are bad requests; a control request gets past the checks |
| `SidecarDreamTest` | Dream's overlay trigger (`sidecarDream`) is silent: guests, requests without the token, the site application and Registered users get an empty success and nothing happens (no Dream state, no memory file, no processed messages); nor while Dream is off or has no model for a different service; a control request runs a step (echo stub) |
| `SchedulerTaskTest` | A PHP error in a Dream Scheduled Task (`scheduler:run`) releases the task's lock and records a failed run (no AI calls) |
| `SidecarFeatureSwitchTest` | The overlay's tasks honour the options (overlay, saving, images, Custom action, memory), the denied user groups and the user's own AI Preferences, refusing even a Super User, while the features left on keep working |
| `SidecarConversationsTest` | Saved conversations end to end: send, reply, list, search, rename, options, load, title, current conversation, delete, delete all, retention; another user's conversation is "not found" for every op |
| `SidecarImageTest` | The Image tab task validates its prompt and reference image, and saves or discards only images this session generated (no image is generated: invalid key) |
| `SidecarMemoryTest` | The memory file is created by the first question, and Reset offers a fresh one without saving it |
| `SidecarOverlayTest` | Backend pages carry the overlay, its button and the allowed tabs; none of it when the overlay is off for the user, or on `tmpl=component` pages |
| `SidecarSchemaTest` | The overlay's four tables exist after installing, after updating from a version without them, and an update keeps their data |
| `fixtures.spec` | The browser fixtures' `sql()` returns every row and column, empty values included, `untilDoneOrFailed()` reports a failure which came before the call, and an `alert()` is closed and reported (no AI calls) |
| `smoke.spec` | The article form carries AITiny's editor, image field and meta controls in both editors; the image dialog offers an image size only for models which take one |
| `tinymce-toolbar.spec` | One AITiny button when the toolbar set has the CMS Content button (#52); TinyMCE's default buttons and AITiny's when the set has none (no AI calls) |
| `text-features.spec` | Generate, Proofread, Friendly, Professional, Concise and the "Translate To Greek" custom tool, in TinyMCE and JCE, streaming and not (text dummy); one Generate and one streamed Generate per provider |
| `altgen-metagen.spec` | Alt text from the editor and from an image field; meta description and keywords |
| `images.spec` | Image generation from the editor and an image field, image editing, and a failed request (image dummy); one generation per image provider (Google, OpenAI) |
| `perplexity.spec` | Streaming with Perplexity's Agent API events, played back (no Perplexity key, no AI calls) |
| `sidecar-overlay.spec` | The AI overlay opens and closes with its button and with ALT-SHIFT-I, Escape closes it, it remembers the last tab across page loads, and the shortcut works without the button (no AI calls) |
| `sidecar-ask.spec` | The Ask tab with conversations saved and not saved: warning, reply, AI title, rename, Markdown export, copy menu, reload, delete (no AI calls: the echo stub) |
| `sidecar-conversations.spec` | The Conversations tab: list, search, open in Ask, delete one, delete all after confirming (no AI calls) |
| `sidecar-image.spec` | The Image tab generates an image and saves it, showing its Media URI and URL (image dummy) |
| `sidecar-profile.spec` | The AI Preferences tab of the user edit page; the memory file only on the user's own profile; Reset, saving, restoring an earlier version and deleting the memory file (no AI calls) |
| `jce3.spec` | Only with `--jce=3`: the editor is JCE 3's and AITiny's control is on it |
| `jce-pro.spec` | Only with `--jce-pro`: the article's image fields stay JCE Pro's media fields and carry AITiny's buttons |

The AI overlay ("sidecar") tests use the dummy AI services, so they spend nothing. They create a second backend Super User, `aitiny-e2e-other`, on first
use, to check that nobody sees another user's conversations or memory file. com_ajax answers the overlay's HTTP 403 /
400 / 404 errors with HTTP 200 and `success: false`, so the PHPUnit tests tell them apart by their exact messages.

Checks against live providers are deliberately loose: a reply exists, it is not the input handed back, it carries no
`<think>` reasoning, there is at least one keyword, a generated image is a real image file. Exact wording is the
model's business, not the suite's.

## Dummy AI services

A test of AITiny's interface, as opposed to a provider integration, runs against a dummy AI service in
`docker/fixtures/`: free, and with replies known in advance. Each copies a real API, so the request still goes through
AITiny's real request and reply handling, and each checks the request like the real API does (no stricter): a request
of the wrong shape gets that API's own error, naming the field but never its value. Both fail on demand. They are test
fixtures only, never part of the package. A test copies one into the site's web root and removes it afterwards:
`useTextDummy()` / `useImageDummy()` / `removeDummies()` (browser fixtures and `AbstractE2ETestCase`).

| Dummy | Copies | AITiny setting | Replies |
|---|---|---|---|
| `echo-ai.php` | OpenAI Chat Completions | `Custom` service, endpoint `http://web/echo-ai.php/` | The last user message, as JSON or streamed; for a JSON schema, an object with every property. Modes: `all/` (every user message), `tag/` ("[echo] " before the reply), `fail/` (HTTP 500) |
| `flux-ai.php` | Black Forest Labs (Flux): queue, polling, download | `Flux` image service, endpoint `flux-dummy.test/flux-ai.php` | The same 256×256 picture for every generation and edit. Mode: `/fail` (HTTP 500) |

AITiny only talks to Flux over HTTPS: `run.sh` makes a throwaway certificate for `flux-dummy.test` (a network alias of
the web container, which serves the site over HTTPS as well) and adds it to the site's Joomla CA bundle, the only one
AITiny's requests trust. A dummy cannot tell when a provider changes its API or retires a model: every provider keeps
live tests of its integration.

## Providers and exemptions

| Provider | Connector | Text | Images |
|---|---|---|---|
| MiniMax | `Custom` (OpenAI-compatible) | yes | no |
| OpenAI | `OpenAI` | yes | yes |
| Google | `Google` | yes | yes (`Gemini`) |
| Anthropic | `Anthropic` | yes | no (no image API) |

Pairs a provider cannot do at all are declared in `exemptions.json` and never run; every run prints them as "Not
applicable". Anything else which fails, fails the run: a missing key, a provider outage and a provider error are all
failures, never skips.

## Known bugs

Tests for known bugs assert the correct behaviour and are skipped (`markTestSkipped('Bug #NN: …')`,
`test.fixme(…)`) until the bug is fixed; `AITINY_RUN_KNOWN_BUGS=1` runs them anyway. Removing the skip turns the test
into the regression test.

## Why these Joomla/PHP versions

The matrix is the shared one in `../buildfiles/docker/e2e/matrix` and nothing more:

- **Joomla 5.4 on PHP 8.1** — AITiny's floor: the oldest Joomla its installer accepts (`$minimumJoomla` in
  `aitiny.script.php`) on the oldest PHP `composer.json` allows.
- **Joomla 6 (latest) on PHP 8.5** — the ceiling, and the day-to-day default.

There is deliberately no middle pair: the maintainer has seen no installs outside these two combinations. A green
default run proves the ceiling only; run `--matrix` before a release. For a one-off interior version, use
`run.sh --joomla=6.0 --php=8.3`.
