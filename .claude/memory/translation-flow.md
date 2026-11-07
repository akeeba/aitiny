# AITiny Translation Flow

How to add/update translations for the AITiny Joomla plugin — source language, file format, glossary convention, chunking, and manifest updates.

## Source language
The canonical source is always **en-GB** (`plugins/system/aitiny/language/en-GB/`).

## Files per language
Each language requires two files in `plugins/system/aitiny/language/{lang-code}/`:
- `plg_system_aitiny.ini` — main language file (~34 KB)
- `plg_system_aitiny.sys.ini` — short system file (2 strings: plugin name + description)

## Glossaries
Glossaries live in `build/glossaries/{lang-code}.md`. They are Markdown tables of key technical terms (English → target language). **Always consult the glossary before translating; create it if it doesn't exist; update it with any new terms.**

## Chunking
If the harness's output limit can't hold the whole main file, translate it section by section, each chunk ending on a whole line. The Write tool overwrites, so when appending a chunk, read the existing file first and write the combined content.

## Manifest update
After creating language files, register them in `plugins/system/aitiny/aitiny.xml` under `<languages folder="language">`. Each language needs two `<language tag="XX-XX">` entries (one for `.ini`, one for `.sys.ini`).

## Supported languages (as of 2026-06-18)
en-GB (source), el-GR, fr-FR, de-DE, es-ES, it-IT, pt-PT

## Joomla! INI format rules
- Keys (before `=`) are code identifiers — never translate.
- Translate only the value (text inside outer double quotes).
- Keep HTML tags, entities, `%s`/`%d` placeholders, and `%command.*%` placeholders unchanged.
- Unicode typographic quotes `"…"` inside values must remain as-is.
- Never put a bare ASCII `"` inside a value; use the language's typographic quotes or `\"`. Validate with `phpunit --filter LanguageFilesTest`, never with a plain `parse_ini_file()` — see [joomla-language-files.md](joomla-language-files.md).
- Brand names stay in English: Joomla!, TinyMCE, AITiny, OpenAI, Anthropic, etc.

**Why:** Issue #33 established this as the standard flow for all future translation runs.
**How to apply:** Follow this flow for adding new languages or updating existing translations.
