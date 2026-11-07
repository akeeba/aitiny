# How Joomla reads language files

Joomla does **not** read `.ini` language files with a plain `parse_ini_file()`. Checking a file with
`parse_ini_file($file)` (default mode), or even with `INI_SCANNER_RAW` alone, proves nothing about what Joomla shows.
Use `tests/unit/Source/LanguageFilesTest.php` (part of `phpunit`), which applies Joomla's rules to every shipped file.

What Joomla 5/6 actually does (`libraries/src/Language/LanguageHelper.php::parseIniFile()` and
`libraries/src/Language/Language.php::debugFile()`):

1. `parse_ini_file($file, false, INI_SCANNER_RAW)` — raw mode: no escape processing, no constant or `${}`
   expansion, values keep their backslashes.
2. Any PHP warning while parsing is turned into an exception and the **whole file is dropped**: every key then shows
   as its raw `PLG_SYSTEM_AITINY_…` name. With Debug Language off nothing is logged.
3. Afterwards **only** `\"` is unescaped (`str_replace('\"', '"', …)`). No other escape exists: `\n`, `\\`, `\t` stay
   literally as typed. `"_QQ_"` was removed in Joomla 4.
4. With Debug Language on, `debugFile()` reports a line when, after removing `\"`, it has an odd number of `"`, is not
   `KEY="value"` (key: `[A-Z][A-Z0-9_:*\-.]*`), or its key is YES, NO, NULL, FALSE, ON, OFF, NONE or TRUE.

Rules for this project, enforced by `LanguageFilesTest`:

- A literal double quote inside a value is `\"`, or better a typographic quote of the language (“…”, «…», „…“).
  Never a bare `"`: raw mode happens to keep balanced bare quotes on current PHP, but an odd count fails Joomla's
  debug check, and one stray quote (a quote at the very start or end of a value is easy to miss) shifts where PHP
  thinks the value ends. Typographic quotes are also what the en-GB source uses.
- Never end a value with a backslash: `…\"` is read as an escaped quote, the line's real closing quote is lost and the
  file stops parsing. A literal backslash elsewhere is a single `\` (the shortcut key list `' [ ] \ - = `` is fine).
- Comments start with `;` at the beginning of a line. `#` comments are not allowed.
- Every language has exactly the keys of en-GB, and each value has the same sprintf placeholders (`%s`, `%d`,
  `%1$s`) in the same order. A literal percent sign in a string passed to `Text::sprintf()` / `Translate::sprintf()`
  must be `%%`; in a string used with `Text::_()` (labels, descriptions) a plain `%` is fine.
- Keys used from JavaScript reach the browser through `Text::script()` (see AGENTS.md, "Frontend Localization").

**Why:** translated strings with bare `"` inside values (e.g. `="“Custom…“ action"` translated as
`=""Personalizzato…" azione"`) slipped into el-GR, es-ES, it-IT and pt-PT over several sessions, because each check
used `parse_ini_file()` and saw no error. The issue came back in nearly every translation session until the rules were
written down and tested (feature/sidecar, 2026-11).

**How to apply:** after adding or translating strings, run `phpunit --filter LanguageFilesTest`. When writing a
one-off check, reproduce steps 1–4 above, never a bare `parse_ini_file()`. See also
[translation-flow.md](translation-flow.md).
