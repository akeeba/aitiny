/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

// Run with: npm run test:js
import {test, describe} from "node:test";
import assert from "node:assert/strict";
import {formatShortcut, matchesShortcut, parseShortcut} from "../../plugins/system/aitiny/media/src/sidecar/shortcuts.js";

const shortcut = (code, mods = {}) => ({
    ctrl:  !!mods.ctrl,
    shift: !!mods.shift,
    alt:   !!mods.alt,
    os:    !!mods.os,
    code,
});

const keyEvent = (code, mods = {}) => ({
    code,
    ctrlKey:  !!mods.ctrl,
    shiftKey: !!mods.shift,
    altKey:   !!mods.alt,
    metaKey:  !!mods.os,
});

describe("parseShortcut", () =>
{
    test("parses the default shortcuts", () =>
    {
        assert.deepEqual(parseShortcut("ALT-SHIFT-I"), shortcut("KeyI", {alt: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-1"), shortcut("Digit1", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-2"), shortcut("Digit2", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-3"), shortcut("Digit3", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("ALT-SHIFT-N"), shortcut("KeyN", {alt: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-BACKSPACE"), shortcut("Backspace", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-,"), shortcut("Comma", {ctrl: true, shift: true}));
    });

    test("accepts all three separators, mixed and repeated", () =>
    {
        const expected = shortcut("KeyA", {ctrl: true, shift: true});

        assert.deepEqual(parseShortcut("CTRL-SHIFT-A"), expected);
        assert.deepEqual(parseShortcut("CTRL+SHIFT+A"), expected);
        assert.deepEqual(parseShortcut("CTRL SHIFT A"), expected);
        assert.deepEqual(parseShortcut("CTRL + SHIFT - A"), expected);
        assert.deepEqual(parseShortcut("  CTRL-SHIFT-A  "), expected);
    });

    test("is case-insensitive", () =>
    {
        assert.deepEqual(parseShortcut("ctrl-shift-a"), shortcut("KeyA", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("Alt+Shift+i"), shortcut("KeyI", {alt: true, shift: true}));
        assert.deepEqual(parseShortcut("cmd-pgup"), shortcut("PageUp", {os: true}));
    });

    test("understands every modifier alias", () =>
    {
        assert.deepEqual(parseShortcut("CTRL-A"), shortcut("KeyA", {ctrl: true}));
        assert.deepEqual(parseShortcut("CONTROL-A"), shortcut("KeyA", {ctrl: true}));
        assert.deepEqual(parseShortcut("SHIFT-A"), shortcut("KeyA", {shift: true}));
        assert.deepEqual(parseShortcut("ALT-A"), shortcut("KeyA", {alt: true}));
        assert.deepEqual(parseShortcut("META-A"), shortcut("KeyA", {alt: true}));
        assert.deepEqual(parseShortcut("OPTION-A"), shortcut("KeyA", {alt: true}));
        assert.deepEqual(parseShortcut("CMD-A"), shortcut("KeyA", {os: true}));
        assert.deepEqual(parseShortcut("COMMAND-A"), shortcut("KeyA", {os: true}));
        assert.deepEqual(parseShortcut("WIN-A"), shortcut("KeyA", {os: true}));
        assert.deepEqual(parseShortcut("SUPER-A"), shortcut("KeyA", {os: true}));
        assert.deepEqual(
            parseShortcut("CTRL-ALT-SHIFT-CMD-Z"), shortcut("KeyZ", {ctrl: true, alt: true, shift: true, os: true})
        );
        assert.deepEqual(parseShortcut("CTRL-CONTROL-A"), shortcut("KeyA", {ctrl: true}));
    });

    test("understands letters, digits and every named key", () =>
    {
        const cases = {
            A: "KeyA", Z: "KeyZ", 0: "Digit0", 9: "Digit9",
            ESC: "Escape", ESCAPE: "Escape", ENTER: "Enter", RETURN: "Enter",
            LEFT: "ArrowLeft", RIGHT: "ArrowRight", UP: "ArrowUp", DOWN: "ArrowDown",
            PGUP: "PageUp", PAGEUP: "PageUp", PGDN: "PageDown", PAGEDOWN: "PageDown",
            HOME: "Home", END: "End", BACKSPACE: "Backspace", DEL: "Delete", DELETE: "Delete",
            INS: "Insert", INSERT: "Insert", SPACE: "Space", TAB: "Tab",
            ",": "Comma", ".": "Period", "/": "Slash", ";": "Semicolon", "'": "Quote",
            "[": "BracketLeft", "]": "BracketRight", "\\": "Backslash", "=": "Equal", "`": "Backquote",
        };

        for (const [token, code] of Object.entries(cases))
        {
            assert.deepEqual(parseShortcut("CTRL-" + token), shortcut(code, {ctrl: true}), token);
        }
    });

    test("understands F1 to F24, with or without modifiers", () =>
    {
        for (let i = 1; i <= 24; i++)
        {
            assert.deepEqual(parseShortcut("F" + i), shortcut("F" + i), "F" + i);
            assert.deepEqual(parseShortcut("SHIFT-F" + i), shortcut("F" + i, {shift: true}), "SHIFT-F" + i);
        }

        assert.equal(parseShortcut("F0"), null);
        assert.equal(parseShortcut("F25"), null);
        assert.equal(parseShortcut("CTRL-F25"), null);
    });

    test("allows a trailing separator character as the key", () =>
    {
        assert.deepEqual(parseShortcut("CTRL-SHIFT--"), shortcut("Minus", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("CTRL+-"), shortcut("Minus", {ctrl: true}));
        assert.deepEqual(parseShortcut("CTRL -"), shortcut("Minus", {ctrl: true}));
        assert.deepEqual(parseShortcut("CTRL-SHIFT-,"), shortcut("Comma", {ctrl: true, shift: true}));
        assert.deepEqual(parseShortcut("ALT-."), shortcut("Period", {alt: true}));
    });

    test("rejects empty and invalid input", () =>
    {
        for (const value of [
            "", "   ", null, undefined, 42, {}, [],
            "CTRL", "CTRL-SHIFT", "CTRL-SHIFT-", "CTRL-SHIFT-+",
            "CTRL-A-B", "HYPER-A", "CTRL-FOO", "CTRL-Ä", "CTRL-SHIFT-11",
        ])
        {
            assert.equal(parseShortcut(value), null, String(value));
        }
    });

    test("rejects shortcuts without modifiers, except function keys", () =>
    {
        assert.equal(parseShortcut("A"), null);
        assert.equal(parseShortcut("1"), null);
        assert.equal(parseShortcut("-"), null);
        assert.equal(parseShortcut("ENTER"), null);
        assert.deepEqual(parseShortcut("F2"), shortcut("F2"));
    });
});

describe("matchesShortcut", () =>
{
    test("matches CTRL-SHIFT-1 on code Digit1 with Shift down", () =>
    {
        const parsed = parseShortcut("CTRL-SHIFT-1");

        // With Shift down, `key` is "!" on a US keyboard; the code is still Digit1.
        assert.equal(matchesShortcut(parsed, {...keyEvent("Digit1", {ctrl: true, shift: true}), key: "!"}), true);
    });

    test("matches by code, not by key", () =>
    {
        // macOS Option turns `key` into another character.
        const parsed = parseShortcut("ALT-SHIFT-I");

        assert.equal(matchesShortcut(parsed, {...keyEvent("KeyI", {alt: true, shift: true}), key: "ˆ"}), true);
        assert.equal(matchesShortcut(parsed, {...keyEvent("KeyJ", {alt: true, shift: true}), key: "I"}), false);
    });

    test("requires exactly the listed modifiers", () =>
    {
        const parsed = parseShortcut("CTRL-SHIFT-1");

        assert.equal(matchesShortcut(parsed, keyEvent("Digit1", {ctrl: true})), false);
        assert.equal(matchesShortcut(parsed, keyEvent("Digit1", {shift: true})), false);
        assert.equal(matchesShortcut(parsed, keyEvent("Digit1", {ctrl: true, shift: true, alt: true})), false);
        assert.equal(matchesShortcut(parsed, keyEvent("Digit1", {ctrl: true, shift: true, os: true})), false);
        assert.equal(matchesShortcut(parsed, keyEvent("Digit1")), false);
    });

    test("maps CMD to metaKey and META to altKey", () =>
    {
        assert.equal(matchesShortcut(parseShortcut("CMD-K"), keyEvent("KeyK", {os: true})), true);
        assert.equal(matchesShortcut(parseShortcut("CMD-K"), keyEvent("KeyK", {alt: true})), false);
        assert.equal(matchesShortcut(parseShortcut("META-K"), keyEvent("KeyK", {alt: true})), true);
        assert.equal(matchesShortcut(parseShortcut("META-K"), keyEvent("KeyK", {os: true})), false);
    });

    test("never matches a null shortcut or a bad event", () =>
    {
        assert.equal(matchesShortcut(null, keyEvent("KeyA")), false);
        assert.equal(matchesShortcut(parseShortcut("CTRL-A"), null), false);
        assert.equal(matchesShortcut(parseShortcut("CTRL-A"), {ctrlKey: true}), false);
    });
});

describe("formatShortcut", () =>
{
    test("formats for Windows and Linux", () =>
    {
        assert.equal(formatShortcut(parseShortcut("ALT-SHIFT-I")), "Alt+Shift+I");
        assert.equal(formatShortcut(parseShortcut("shift+ctrl+1"), false), "Ctrl+Shift+1");
        assert.equal(formatShortcut(parseShortcut("CTRL-SHIFT-BACKSPACE"), false), "Ctrl+Shift+Backspace");
        assert.equal(formatShortcut(parseShortcut("CTRL-SHIFT-,"), false), "Ctrl+Shift+,");
        assert.equal(formatShortcut(parseShortcut("CMD-F5"), false), "Meta+F5");
    });

    test("formats for macOS", () =>
    {
        assert.equal(formatShortcut(parseShortcut("ALT-SHIFT-I"), true), "⌥⇧I");
        assert.equal(formatShortcut(parseShortcut("CTRL-ALT-SHIFT-CMD-ENTER"), true), "⌃⌥⇧⌘↩");
        assert.equal(formatShortcut(parseShortcut("CTRL-SHIFT-BACKSPACE"), true), "⌃⇧⌫");
    });

    test("returns an empty string for a null shortcut", () =>
    {
        assert.equal(formatShortcut(null), "");
        assert.equal(formatShortcut(parseShortcut("nonsense"), true), "");
    });
});
