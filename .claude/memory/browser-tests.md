# E2E and browser tests

Conventions specific to AITiny's live E2E suite (`tests/integration/`, `tests/browser/`). The general architecture
comes from the `e2e-tests` and `browser-tests` skills; this records what differs and why. Entries marked
*provisional* were proven on one machine only.

## 1Password from an agent session

`op` launched from an app-hosted shell (a Claude Code session) lists no accounts unless
`OP_BIOMETRIC_UNLOCK_ENABLED=true` is set, even outside the sandbox; macOS also denies that process the 1Password
group container. `run.sh` exports it by default.

**Why:** without it every `op read` failed with "No accounts configured", although the desktop app integration was on.

**How to apply:** run `run.sh` (and any `op` call) outside the sandbox. To iterate on a kept-up stack, resolve the
keys for one command: `OP_BIOMETRIC_UNLOCK_ENABLED=true op run --env-file=tests/integration/docker/.env -- phpunit
-c phpunit-integration.xml --filter …` (`op run` also masks the keys in the output). Already-resolved `AITINY_*`
values in the environment override `.env`. *Provisional.*

## Secrets never travel on a command line

Plugin parameters (which hold API keys) are written by `tests/integration/docker/scripts/merge-params.php` inside the
php container, with the JSON on STDIN — from `run.sh`, `Engine/Docker.php` and `fixtures.mjs` alike. Specs never open
the plugin options page or call the `models` task in a browser, and assertion messages never include a request or
reply body.

**Why:** command lines show up in process listings and in the error text of a failed `docker compose exec`, and
Playwright keeps traces and screenshots of failed tests.

**How to apply:** set state with `setParams()` / `useProvider()` (browser) or `mergePluginParams()` /
`useProvider()` (PHPUnit). Do not add SQL that embeds a provider value.

## Baseline settings mimic a saved options form

`scripts/baseline-params.php` writes the default prompts from `defaults.json` into the prompt options, as the options
form does when an administrator opens and saves it once. The installer stores them empty.

**Why:** an untouched install hits bug #42 (empty system prompt → TypeError) on every AI request.

**How to apply:** when #42 is fixed, consider a test against an untouched install as well.

## Editors

The suite installs JCE **2.9.99.x** by default (`run.sh --jce=3` for the latest JCE 3). Editor selection sets both
the Super User's `params.editor` and the global `editor` (`useEditor()`).

**Why:** AITiny integrates with JCE's TinyMCE 3-based editor. JCE 3 renamed `onBeforeWfEditorRender` and replaced
TinyMCE with its own editor, so AITiny never appears there (`specs/jce3.spec.mjs`, fixme). A user's own editor
preference overrides the global one.

**How to apply:** TinyMCE's AITiny control is `.tox-tbtn[aria-label="AITiny"]`, its items
`.tox-collection__item[aria-label="…"]`; JCE's is `#jform_articletext_aitiny_generate_open`, items
`.mceMenuItem[title="…"]`.

## Detecting AITiny failures

AITiny reports a failed AI call as `console.error("Error executing the AI command. …")` plus an editor notification
inside the editor, and as `alert()` outside it (meta, image fields). `untilDoneOrFailed()` races the expected result
against both, and the auto fixture fails any test with an unexpected dialog or page problem.

**Why:** waiting for a result element alone turned every provider error into a two-minute timeout with no message.

**How to apply:** wrap every wait for an AI result in `untilDoneOrFailed()` (or use `waitForReply()`).

## Reasoning models

Text tests also check the **raw** AJAX reply (`rawReplies()`) for `<think>`; the rendered reply hides unknown tags.

**Why:** MiniMax-M3 returns its reasoning inline as `<think>…</think>`; AITiny inserted it into the article and the
rendered check could not see it. The maintainer classed this as an AITiny bug (strip reasoning blocks).

**How to apply:** keep the raw-reply check in any new text feature spec.

## Choosing test models

`ModelsTest` asserts each provider still offers the `.env` test model, so a retired model fails loudly instead of as
a vague provider error. Pick models that accept AITiny's default parameters: `claude-haiku-5-5` rejects any
`temperature`, which is a model quirk outside the suite's scope.

**Why:** MiniMax-M2 was retired between writing `env.dist` and the first live run.

**How to apply:** when a provider retires a model, update `env.dist` (and your `.env`) to its cheapest current one.

## PHP notices

`run.sh` keeps one notices report per Joomla/PHP pair in `tests/integration/reports/`; `notices-report.php` counts
paths containing `aitiny` as ours. The report heuristic does not catch notices raised inside AITiny's bundled
JavaScript, only PHP.

## `Docker::sql()` loses empty values

`Engine/Docker.php`'s `sql()` trims the `mysql -N` output and drops empty lines, so an empty value at the start or end
of a row loses its column, and a one-column row holding `''` disappears. Bracket each selected value in the SQL
(`CONCAT('[', …, ']')`) and strip the brackets in PHP, as `UpdateMigrationTest::params()` does.

**Why:** a fresh site saves `image_model` as `''`; reading it alone returned no rows, which the test reported as
"AITiny is not installed". It passed against a kept-up site, where an earlier spec had set a model.

**How to apply:** whenever a test reads an option that may be empty through `Docker::sql()`.
