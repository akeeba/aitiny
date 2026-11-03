# AITiny E2E tests

A throwaway Joomla site in Docker, with JCE and the AITiny build installed, talking to **live** AI providers
(MiniMax, OpenAI, Google, Anthropic). PHPUnit drives it over HTTP; Playwright drives it in a real browser.

> Every full run makes real, paid API calls: expect a few dozen US cents. Develop one spec and one provider at a
> time (`--browser-grep`, `--filter`) and run everything only before a release.

## Requirements

- Docker (Docker Desktop on macOS).
- `phpunit` installed globally (`composer global require phpunit/phpunit`) and on your `PATH`.
- Phing (builds the package), Node.js (Playwright), `unzip`, `curl`.
- `../buildfiles` checked out next to this repository (shared Docker images, Playwright toolchain, Joomla downloader).
- The 1Password CLI (`op`), signed in, if `.env` holds `op://` references.

## Quick start

```bash
tests/integration/docker/run.sh                # Joomla 6 on PHP 8.5, everything
tests/integration/docker/run.sh --matrix       # both supported pairs
composer test                                  # unit tests, then the above
```

The first run copies `docker/env.dist` to `docker/.env` (git-ignored). Point the `AITINY_*_APIKEY` values in it at
your 1Password items.

When `op` cannot reach the 1Password app from the shell running the script (for example, a sandboxed agent session),
resolve the references in a shell where it can and pass them down; already-resolved values override `.env`:

```bash
op run --env-file=tests/integration/docker/.env -- tests/integration/docker/run.sh
```

<!-- Finished in Task 14: options table, providers and exemptions, matrix rationale, known-bug skips. -->
