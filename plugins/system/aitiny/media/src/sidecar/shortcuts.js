/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Keyboard shortcut parser and matcher for the AI overlay.
 *
 * Pure functions, no imports: tested with `node --test` (tests/js/shortcuts.test.mjs).
 *
 * A shortcut is a string like `ALT-SHIFT-I`: modifiers and one key, separated by `-`, `+` or spaces, in any letter
 * case. A separator character may be the key itself when it comes last (`CTRL-SHIFT--` is Ctrl, Shift and the minus
 * key). Matching uses `KeyboardEvent.code`, so Shift and macOS' Option key don't change the key, and exactly the
 * listed modifiers must be down.
 */

/**
 * Modifier aliases and the property of the parsed shortcut they set.
 *
 * META is the Alt key (as in the issue); CMD / WIN / SUPER / COMMAND are the OS key (`event.metaKey`).
 *
 * @type {Object<string, string>}
 */
const MODIFIERS = {
    CTRL:    "ctrl",
    CONTROL: "ctrl",
    SHIFT:   "shift",
    ALT:     "alt",
    META:    "alt",
    OPTION:  "alt",
    CMD:     "os",
    COMMAND: "os",
    WIN:     "os",
    SUPER:   "os",
};

/**
 * Named keys and their `KeyboardEvent.code`.
 *
 * @type {Object<string, string>}
 */
const NAMED_KEYS = {
    ESC:       "Escape",
    ESCAPE:    "Escape",
    ENTER:     "Enter",
    RETURN:    "Enter",
    LEFT:      "ArrowLeft",
    RIGHT:     "ArrowRight",
    UP:        "ArrowUp",
    DOWN:      "ArrowDown",
    PGUP:      "PageUp",
    PAGEUP:    "PageUp",
    PGDN:      "PageDown",
    PAGEDOWN:  "PageDown",
    HOME:      "Home",
    END:       "End",
    BACKSPACE: "Backspace",
    DEL:       "Delete",
    DELETE:    "Delete",
    INS:       "Insert",
    INSERT:    "Insert",
    SPACE:     "Space",
    TAB:       "Tab",
    ",":       "Comma",
    ".":       "Period",
    "/":       "Slash",
    ";":       "Semicolon",
    "'":       "Quote",
    "[":       "BracketLeft",
    "]":       "BracketRight",
    "\\":      "Backslash",
    "-":       "Minus",
    "=":       "Equal",
    "`":       "Backquote",
};

/**
 * How each key code is shown in tooltips. Letters, digits and F-keys are worked out from the code.
 *
 * @type {Object<string, string[]>}  code => [other platforms, macOS]
 */
const KEY_LABELS = {
    Escape:       ["Esc", "⎋"],
    Enter:        ["Enter", "↩"],
    ArrowLeft:    ["←", "←"],
    ArrowRight:   ["→", "→"],
    ArrowUp:      ["↑", "↑"],
    ArrowDown:    ["↓", "↓"],
    PageUp:       ["PgUp", "⇞"],
    PageDown:     ["PgDn", "⇟"],
    Home:         ["Home", "↖"],
    End:          ["End", "↘"],
    Backspace:    ["Backspace", "⌫"],
    Delete:       ["Del", "⌦"],
    Insert:       ["Ins", "Ins"],
    Space:        ["Space", "Space"],
    Tab:          ["Tab", "⇥"],
    Comma:        [",", ","],
    Period:       [".", "."],
    Slash:        ["/", "/"],
    Semicolon:    [";", ";"],
    Quote:        ["'", "'"],
    BracketLeft:  ["[", "["],
    BracketRight: ["]", "]"],
    Backslash:    ["\\", "\\"],
    Minus:        ["-", "-"],
    Equal:        ["=", "="],
    Backquote:    ["`", "`"],
};

/**
 * Returns the `KeyboardEvent.code` of a key token, or null if it's not a supported key.
 *
 * @param   {string} token  An upper-case key token.
 * @returns {string|null}
 */
function keyCode(token)
{
    if (/^[A-Z]$/.test(token))
    {
        return "Key" + token;
    }

    if (/^[0-9]$/.test(token))
    {
        return "Digit" + token;
    }

    const fKey = /^F([1-9]|1[0-9]|2[0-4])$/.exec(token);

    if (fKey)
    {
        return "F" + fKey[1];
    }

    return Object.prototype.hasOwnProperty.call(NAMED_KEYS, token) ? NAMED_KEYS[token] : null;
}

/**
 * Parses a shortcut string.
 *
 * Without any modifier only the function keys F1–F24 are accepted, so that a shortcut can never swallow plain typing.
 *
 * @param   {string} str  The shortcut, e.g. `CTRL-SHIFT-1`.
 * @returns {{ctrl: boolean, shift: boolean, alt: boolean, os: boolean, code: string}|null}  Null when empty or invalid.
 */
export function parseShortcut(str)
{
    if (typeof str !== "string")
    {
        return null;
    }

    let rest = str.trim().toUpperCase();

    if (rest === "")
    {
        return null;
    }

    // A separator character used as the key: the last character, right after another separator, or on its own.
    let keyToken = null;
    const last   = rest.charAt(rest.length - 1);

    if ((last === "-" || last === "+") && (rest.length === 1 || /[-+ ]/.test(rest.charAt(rest.length - 2))))
    {
        keyToken = last;
        rest     = rest.slice(0, -1);
    }

    const tokens = rest.split(/[-+ ]+/).filter(token => token !== "");

    if (keyToken === null)
    {
        keyToken = tokens.pop() ?? null;
    }

    if (keyToken === null)
    {
        return null;
    }

    const parsed = {ctrl: false, shift: false, alt: false, os: false, code: keyCode(keyToken)};

    if (parsed.code === null)
    {
        return null;
    }

    for (const token of tokens)
    {
        if (!Object.prototype.hasOwnProperty.call(MODIFIERS, token))
        {
            return null;
        }

        parsed[MODIFIERS[token]] = true;
    }

    const hasModifier = parsed.ctrl || parsed.shift || parsed.alt || parsed.os;

    if (!hasModifier && !/^F\d+$/.test(parsed.code))
    {
        return null;
    }

    return parsed;
}

/**
 * Does a keyboard event match a parsed shortcut?
 *
 * @param   {Object|null} parsed  The result of parseShortcut().
 * @param   {KeyboardEvent|{code: string, ctrlKey: boolean, shiftKey: boolean, altKey: boolean, metaKey: boolean}} event
 * @returns {boolean}
 */
export function matchesShortcut(parsed, event)
{
    if (!parsed || !event || typeof event.code !== "string")
    {
        return false;
    }

    return event.code === parsed.code
           && !!event.ctrlKey === parsed.ctrl
           && !!event.shiftKey === parsed.shift
           && !!event.altKey === parsed.alt
           && !!event.metaKey === parsed.os;
}

/**
 * Formats a parsed shortcut for people, e.g. `Alt+Shift+I` or, on macOS, `⌥⇧I`.
 *
 * @param   {Object|null} parsed  The result of parseShortcut().
 * @param   {boolean}     isMac   Use macOS symbols?
 * @returns {string}  Empty string for a null shortcut.
 */
export function formatShortcut(parsed, isMac = false)
{
    if (!parsed || typeof parsed.code !== "string")
    {
        return "";
    }

    let key = parsed.code;

    if (/^Key[A-Z]$/.test(key))
    {
        key = key.slice(3);
    }
    else if (/^Digit[0-9]$/.test(key))
    {
        key = key.slice(5);
    }
    else if (KEY_LABELS[key])
    {
        key = KEY_LABELS[key][isMac ? 1 : 0];
    }

    if (isMac)
    {
        return (parsed.ctrl ? "⌃" : "") + (parsed.alt ? "⌥" : "") + (parsed.shift ? "⇧" : "")
               + (parsed.os ? "⌘" : "") + key;
    }

    const parts = [];

    parsed.ctrl && parts.push("Ctrl");
    parsed.alt && parts.push("Alt");
    parsed.shift && parts.push("Shift");
    parsed.os && parts.push("Meta");
    parts.push(key);

    return parts.join("+");
}
