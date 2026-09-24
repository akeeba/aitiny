# AITiny Translation Flow

How to add/update translations for the AITiny Joomla plugin — source language, file format, glossary convention, chunking, and manifest updates.

## Source language
The canonical source is always **en-GB** (`plugins/system/aitiny/language/en-GB/`).

## Files per language
Each language requires two files in `plugins/system/aitiny/language/{lang-code}/`:
- `plg_system_aitiny.ini` — main language file (~34KB, 436 lines)
- `plg_system_aitiny.sys.ini` — short system file (2 strings: plugin name + description)

## Glossaries
Glossaries live in `build/glossaries/{lang-code}.md`. They are Markdown tables of key technical terms (English → target language). **Always consult the glossary before translating; create it if it doesn't exist; update it with any new terms.**

## Chunking (to avoid output token limits)
The main `plg_system_aitiny.ini` file must be translated in ~3 chunks of 10–12 KiB:
- **Chunk 1 (lines 1–166, ~13.7 KB):** `[PluginConfiguration]` header through `PLG_SYSTEM_AITINY_CONFIG_ALT_MAXSIZE_DESC`
- **Chunk 2 (lines 167–289, ~8.5 KB):** Writing tools labels through image model options
- **Chunk 3 (lines 290–436, ~11.7 KB):** Image sampler/steps/cfg through end of `[CLI]` section

Each chunk must end on a whole line. When appending chunks, read the existing file first, then write the combined content (the Write tool overwrites).

## Manifest update
After creating language files, register them in `plugins/system/aitiny/aitiny.xml` under `<languages folder="language">`. Each language needs two `<language tag="XX-XX">` entries (one for `.ini`, one for `.sys.ini`).

## Supported languages (as of 2026-06-18)
en-GB (source), el-GR, fr-FR, de-DE, es-ES, it-IT, pt-PT

## Joomla! INI format rules
- Keys (before `=`) are code identifiers — never translate.
- Translate only the value (text inside outer double quotes).
- Keep HTML tags, entities, `%s`/`%d` placeholders, and `%command.*%` placeholders unchanged.
- Unicode typographic quotes `"…"` inside values must remain as-is.
- Brand names stay in English: Joomla!, TinyMCE, AITiny, OpenAI, Anthropic, etc.

**Why:** Issue #33 established this as the standard flow for all future translation runs.
**How to apply:** Follow this flow for adding new languages or updating existing translations.
