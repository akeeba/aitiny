# AGENTS.md

This file provides guidance to coding agents when working with code in this repository.

## Project Overview

AITiny is a Joomla 5.4 to 6.2 system plugin that integrates generative AI capabilities into Joomla's TinyMCE and JCE editors. It supports 14+ AI service providers (OpenAI, Anthropic, Google, Mistral, etc.) and custom OpenAI-compatible endpoints for content generation, proofreading, rewriting, alt text generation, image generation, and image editing.

## Essentials

- Frontend: `npm install`, `npm run dev` / `npm run build` (output in `plugins/system/aitiny/media/js`); PHP: `composer install`; package: `phing git` (needs `../buildfiles`). See [build-and-packaging.md](.claude/memory/build-and-packaging.md).
- Tests: `composer test` (and `phing test`, which delegates to it) runs both suites; `composer test:unit` is offline and free, `composer test:integration` hits live AI providers and costs money. See [browser-tests.md](.claude/memory/browser-tests.md).

## Always-on rules

- Run every `git commit` and `git tag` outside the sandbox from the first attempt (1Password signing agent); never use `--no-gpg-sign`. See [git-signing.md](.claude/memory/git-signing.md).
- Any language string used in JavaScript via `Joomla.Text._()` MUST be pushed with `Text::script()` in `LanguageTrait.php`, or the raw key shows. See [code-style.md](.claude/memory/code-style.md).
- PHP files start with `defined('_JEXEC') || die;`. Namespace: `Akeeba\Plugin\System\AITiny\`.

## Project memory

Project memory lives in `.claude/memory/`. Read the matching file before starting that kind of work.

| File | Read it when… |
|------|---------------|
| [`translation-flow.md`](.claude/memory/translation-flow.md) | Before you add, change or translate language strings, or add a new language |
| [`joomla-language-files.md`](.claude/memory/joomla-language-files.md) | Before you add, change, translate or check language strings (`.ini` files) — Joomla does not use a plain `parse_ini_file()` |
| [`browser-tests.md`](.claude/memory/browser-tests.md) | Before you add or change unit, E2E or browser tests, or run the live suite |
| [`build-and-packaging.md`](.claude/memory/build-and-packaging.md) | Before you install dependencies, bundle the frontend (Webpack, Sass), or build a package |
| [`architecture.md`](.claude/memory/architecture.md) | Before you add or change an AI/image service, AJAX handler, plugin trait, webpack entry point, or a configuration file (`defaults.json`, `voices.json`, …) |
| [`code-style.md`](.claude/memory/code-style.md) | Before you write PHP or JavaScript, or add a language string used from JavaScript |
| [`git-signing.md`](.claude/memory/git-signing.md) | Before you run `git commit` or `git tag` |

## Recording new memories

This is the **default and only** place for project memory. Do not write memories for this project to a
harness's private memory store (such as Claude Code's auto-memory under `~/.claude/projects/`); write
them here instead:

- Add to the existing topic file when one fits; otherwise create a new kebab-case `.md` file named after
  the topic, and add a row for it to the table above with a concrete trigger.
- Plain Markdown, no frontmatter. State the rule, then **Why:** (the reason or incident behind it) and
  **How to apply:**. Link related files with relative Markdown links.
- Don't record what the code, Git history or an existing `AGENTS.md` already says — update that
  `AGENTS.md` instead when the rule belongs there. Remove or correct entries that turn out wrong.
- These files are committed: no secrets, credentials, customer data or personal details.
