# AITiny E2E tests

A throwaway Joomla site in Docker, with JCE and the AITiny build installed, talking to **live** AI providers
(MiniMax, OpenAI, Google, Anthropic). PHPUnit drives it over HTTP (`src/Tests/`); Playwright drives it in a real
browser (`../browser/`).

> Every full run makes real, paid API calls. A full single-pair run is roughly 100 short text requests and a handful of
> small images: expect a few dozen US cents, `--matrix` about twice that. Develop one spec and one provider at a time
> (`--browser-grep`, `--filter`, `--keep-containers`) and run everything before a release.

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

## Options

| Option | What it does |
|---|---|
| `-j`, `--joomla=VERSION` | Joomla version for this run (`6`, `5.4`, `6.2.0`; partial versions mean the latest stable) |
| `-p`, `--php=VERSION` | PHP version for this run (`8.1` … `8.5`) |
| `--matrix` | Every pair in `../buildfiles/docker/e2e/matrix`, one full provision-test-teardown cycle each |
| `--filter=PATTERN` | Only the PHPUnit tests matching PATTERN |
| `--browser-grep=RE` | Only the browser tests whose title matches RE, e.g. `'openai / tinymce'`, `'/ images'` |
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
| `AjaxAccessTest` | Every AI task refuses requests without the anti-CSRF token and from users below the access level; a control request gets through |
| `ImageAccessTest` | The image task honours the image feature's visibility and access level (guests, Registered users, feature off) |
| `ImagePromptTest` | "Generate image prompt from article" sends the article text as written (no AI calls: the Custom service points at the `docker/fixtures/echo-ai.php` stub, which echoes the prompt back) |
| `DockerSqlTest` | The suite's SQL helper returns every row and column, empty values included |
| `ModelsTest` | Each provider's model list loads and still offers the test model |
| `UpdateMigrationTest` | Installing the package over a 2.1.0-style install (an update) renames the saved per-action token options, keeping a value already saved under the new name, and replaces retired image models, and the Imagen service with Gemini |
| `UntouchedInstallTest` | With the options as the installer stores them (never saved), the article form loads AITiny, and Generate works once only the provider settings are added (one MiniMax request) |
| `fixtures.spec` | The browser fixtures' `sql()` returns every row and column, empty values included (no browser, no AI calls) |
| `smoke.spec` | The article form carries AITiny's editor, image field and meta controls in both editors; the image dialog offers an image size only for models which take one |
| `text-features.spec` | Generate, Proofread, Friendly, Professional, Concise and the "Translate To Greek" custom tool, in TinyMCE and JCE, per provider; plus streaming |
| `altgen-metagen.spec` | Alt text from the editor and from an image field; meta description and keywords |
| `images.spec` | Image generation from the editor and an image field, and image editing (Google, OpenAI) |
| `perplexity.spec` | Streaming with Perplexity's Agent API events, played back (no Perplexity key, no AI calls) |
| `jce3.spec` | Only with `--jce=3`: the editor is JCE 3's and AITiny's control is on it |
| `jce-pro.spec` | Only with `--jce-pro`: the article's image fields stay JCE Pro's media fields and carry AITiny's buttons |

Checks are deliberately loose: a reply exists, it is not the input handed back, it carries no `<think>` reasoning,
the "Translate To Greek" tool replies with Greek, there is at least one keyword, a generated image is a real image
file. Exact wording is the model's business, not the suite's.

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
