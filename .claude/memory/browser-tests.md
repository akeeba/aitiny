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

**Why:** that is the site most users run. The never-saved case (#42: an untouched install hit a TypeError on every AI
request) has its own test, `UntouchedInstallTest`, plus offline unit tests in `tests/unit/Library/Config/`.

**How to apply:** test against the baseline by default. A test which changes the options wholesale rebuilds the
suite's state afterwards as `UntouchedInstallTest::tearDown()` does: installer defaults, baseline, MiniMax.

## Interface tests use dummy AI services

A test of the interface, as opposed to a provider integration, runs against a dummy AI service in `docker/fixtures/`:
`echo-ai.php` (OpenAI Chat Completions, through the `Custom` service; JSON or streamed) or `flux-ai.php` (the Flux
API, which also edits images). Each checks the request shape like the real API, no stricter, and fails on demand. Use
`useTextDummy()` / `useImageDummy()` / `removeDummies()` (browser fixtures, `AbstractE2ETestCase`); the tests README
lists their modes. Keep live providers for one call per integration (and one streamed call): a dummy cannot tell
when a provider changes its API or retires a model. Dummies are test fixtures, never part of the package.

**Why:** such tests behave like live ones and cost nothing. The Image tab spec could only be verified with a paid call,
although its bug was in the test's own locator (#56). Live replies can't be asserted exactly, so a live call cannot
show whether the input arrived intact either: #44 (the article text lost its spaces and punctuation through
`getCmd()`) was invisible to every live test.

**How to apply:** when you add or rework a spec which only exercises the UI, or checks what reaches the AI service,
point it at a dummy, extending one as needed. Match the real API's tolerance: AITiny's real payload must pass (e.g. it
sends `response_format.json_schema` as the bare schema). A shape error from a dummy is either a dummy that is too
strict or an AITiny request the real API would refuse; find out which before changing either.

## The Flux dummy needs HTTPS, trusted by Joomla's CA bundle

AUTOMATIC1111 is the only image service with a free-form endpoint, but it cannot edit images (it has no img2img), so
with it AITiny hides every edit control. The image dummy copies Flux instead. AITiny builds `https://<host>/v1/…` from
`image_flux_endpoint` without checking it against the options list, so the setting is
`flux-dummy.test/flux-ai.php[/fail]`. `run.sh` serves the site over HTTPS as `flux-dummy.test` (a network alias of
`web`; port 443 in `integration-vhost.conf`) with a certificate made on every run, and appends it to the site's
`libraries/vendor/composer/ca-bundle/res/cacert.pem`.

**Why:** `OpenAIRequest::request()` pins Symfony HttpClient to `CaBundle::getBundledCaBundlePath()`: the system trust
store is never consulted, so `update-ca-certificates` in the php container does nothing for it. The image download
(`file_get_contents()`) is the opposite, system store only; the dummy serves its samples over plain HTTP
(`http://web/…`) for that reason. `.test` is reserved, so the alias can never shadow a real BFL host.

**How to apply:** keep the dummy's samples on HTTP. A change to how AITiny's requests verify certificates needs a
matching change in `trust_tls_certificate()`.

## Editors

The suite installs JCE Core **2.9.99.x** by default (`run.sh --jce=3` for the latest JCE 3, `--jce-pro` for JCE Pro
of either line). Every JCE spec runs unchanged on JCE 2 and 3; `jce3.spec` and `jce-pro.spec` run only on their own
kind of site. Editor selection sets both the Super User's `params.editor` and the global `editor` (`useEditor()`).

**Why:** JCE 3's editor ("Ibis", `ibis.js`) is JCE 2's TinyMCE 3 fork renamed, and still sets `window.tinymce`; JCE 3
only renamed the render event to `onWfEditorBeforeRender`, which AITiny subscribes to. A JCE 3 incompatibility was
once filed (#47) from reading the file names alone, without running the spec. Before declaring a JCE version
incompatible, run the spec against it. A user's own editor preference overrides the global one.

**How to apply:** TinyMCE's AITiny control is `.tox-tbtn[aria-label="AITiny"]`, its items
`.tox-collection__item[aria-label="…"]`; JCE's is `#jform_articletext_aitiny_generate_open`, items
`.mceMenuItem[title="…"]`.

## Detecting AITiny failures

AITiny reports a failed AI call as `console.error("Error executing the AI command. …")` plus an editor notification
inside the editor, and as `alert()` outside it (e.g. meta). The image dialog always uses `console.error`, also when
opened from an image field. `untilDoneOrFailed()` races the expected result
against both, and the auto fixture fails any test with an unexpected dialog or page problem.

**Why:** waiting for a result element alone turned every provider error into a two-minute timeout with no message.

**How to apply:** wrap every wait for an AI result in `untilDoneOrFailed()` (or use `waitForReply()`).

The `problems` fixture starts watching for these failures when the test starts, and `untilDoneOrFailed()` only reads
what it saw. Never detect them with a `page.waitForEvent()` set up after the action: it cannot see past events, and a
played-back or dummy reply can fail before the click returns, leaving the test to hang until its timeout (#57).

Adding a `page.on('dialog')` listener means the dialog must be closed in code, as `watchAitinyFailures()` does.
Playwright only closes dialogs by itself while there is no listener; an open `alert()` blocks the page, including the
click which opened it. A spec which expects a dialog consumes it with `problems.takeDialogs()`.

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

## Test suites and rules

Two suites, both run by `composer test` (and `phing test`, which delegates to it):

- **Unit** — `composer test:unit` (or plain `phpunit`): offline, free, seconds. `tests/unit/`, configured by the root
  `phpunit.xml`; uses the global `phpunit` binary, never a project copy. The bootstrap stubs the few CMS classes the
  Library code touches (`tests/unit/Stubs/`). Text services are tested by swapping their protected
  `$requestProcessor` for `tests/unit/Support/FakeRequest`; image services through `createRequest()` (and
  `postMultipart()`, `downloadImage()`, `pause()`, `getTemporaryDirectory()`) overridden by
  `tests/unit/Support/RecordsImageHttp`.
- **E2E** — `composer test:integration` = `tests/integration/docker/run.sh`: a throwaway Joomla site in Docker with
  JCE and the built package, dummy AI services for the interface and **live** AI providers (MiniMax, OpenAI,
  Google, Anthropic) for their integrations, PHPUnit over HTTP
  (`phpunit-integration.xml`, `tests/integration/src/Tests/`) then Playwright (`tests/browser/`). It costs money;
  see `tests/integration/README.md` for options, `.env` / 1Password setup and how to run one spec and one provider.

Rules that apply to both:

- A test for a **known bug** asserts the correct behaviour and is skipped with the issue number (PHPUnit
  `$this->knownBug(NN, '…')`, Playwright a `KNOWN_BUGS` entry → `test.fixme`). Fixing the bug means deleting the
  skip; the test then guards the fix. `AITINY_RUN_KNOWN_BUGS=1` runs them anyway, to watch one fail.
- Live failures fail the run. The only provider/feature pairs that do not run are the declared ones in
  `tests/integration/exemptions.json`, printed at the start of every run.
- Never assert exact AI wording; never put a request or reply body in an assertion message (it may carry an API key).
