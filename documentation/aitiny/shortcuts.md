# Keyboard shortcuts

Keyboard shortcuts allow you to execute a feature quickly, by pressing a combination of keys on your keyboard.

AITiny allows you to set up shortcuts for any prebuilt or custom action.

AITiny has two kinds of keyboard shortcuts, which use a **different syntax**:

* **Editor shortcuts**, for the AI actions in the TinyMCE and JCE editors. These are handled by the editor itself and
  use TinyMCE's syntax, e.g. `Ctrl+Shift+13`. They are described in the first part of this page.
* **AI Assistant shortcuts**, for opening the [AI Assistant](sidecar.md) and moving around in it. These are handled by
  AITiny and use a more flexible syntax, e.g. `CTRL-SHIFT-1`. See [AI Assistant shortcuts](#overlay) below.

> [!WARNING]
> JCE is based on an older version of TinyMCE. It appears that shortcuts using some special keys –such as ENTER, or the
> F-row keys– do not work with JCE even though they do work with TinyMCE.
>
> If you have users who will be using JCE on your site and you want them to access certain features using keyboard
> shortcuts you should use shortcuts which consist only of modifiers (CTRL, ALT, SHIFT etc) and printable character keys
> (letters A-Z, and numbers 0-9).

## Shortcut expressions

A shortcut expression usually consists of a number of modifier keys (such as Ctrl, Shift, Alt / Option) and a key joined
together with the plus sign (`+`). For example, `Ctrl+Shift+A` means that the shortcut is activated when the user
presses the `Ctrl` (Control), `Shift`, and `A` keys at the same time.

Special keys which do not correspond to a printable letter or symbol are represented by their numeric key code. For
example, `Ctrl+Shift+13` means that the shortcut is activated when the user presses the `Ctrl` (Control), `Shift`, and
`ENTER` keys at the same time; 13 is the key code for the `ENTER` key.

The modifiers and key names are case insensitive. For example, the following work identically:

* Ctrl+Shift+A
* ctrl+shift+a
* CTRL+SHIFT+A

Do not leave any spaces around the plus sign; TinyMCE does not officially support this format; it requires the plus
signs to be snug against the modifiers and keycodes.

## Modifier keys

TinyMCE knows of the following modifiers:

**Table of modifier keys known to TinyMCE**

| Modifier | Windows / Linux | macOS |
| --- | --- | --- |
| `Meta` | `CTRL` | `CMD` |
| `Shift` | `SHIFT` | `SHIFT` |
| `Ctrl` | `CTRL` | `CTRL` |
| `Alt` | `ALT` | `OPT` |
| `Access` | `SHIFT`+`ALT` | `CTRL`+`OPT` |

## Special Keys

Special keys are referred to by their keycode. You can find the keycodes of special keys at various online resources,
such as [Toptal](https://www.toptal.com/developers/keycode/table).

> [!CAUTION]
> You cannot use keycodes below 10, as they are understood to be numeric keys. In practice, this means you cannot use
> `TAB` or `BACKSPACE` in your shortcuts.
>
> Do NOT use the keycodes for any modifier keys. This will have unexpected results which may render your editor
> unusable.

## <a id="general-advice"></a>General advice and warnings

Your shortcuts will override any shortcut [already defined by
TinyMCE](https://www.tiny.cloud/docs/tinymce/latest/keyboard-shortcuts/).

Support for keyboard shortcuts and key codes varies widely across Operating Systems, browsers, and their different
versions. For example, macOS binds F13 to F19 to some of the special actions you see above the F1 – F12 keys on an Apple
keyboard, and handles them directly, without passing them to the browser. Linux, on the other hand, understands F13 to
F20 (and sometimes up to F24) without a problem.

Mobile devices with external keyboards attached typically allow for a fraction of the shortcuts and key codes supported
by the equivalent desktop / laptop operating system. For example, iPadOS supports a fraction of the key codes that macOS
does, even though they both have the same kernel. Likewise, Android supports a fraction of the key codes that Linux
does, even though Android uses a (modified) Linux kernel.

Finally, try to bring a balance between ease of use and overcrowding your editor with shortcuts. Think about which
features your editors are likely to use the most and assign shortcuts only to them. If AI integration is something that
is going to be used sporadically you may want to disable shortcuts altogether.

## <a id="overlay"></a>AI Assistant shortcuts

The [AI Assistant](sidecar.md) has its own keyboard shortcuts, which you can change in the [AI
Assistant](plugin-params.md#params-sidecar) tab of the plugin options:

| Shortcut | Default | Works |
| --- | --- | --- |
| Open / close the AI Assistant | `ALT-SHIFT-I` | On any backend page, whether the AI Assistant is open or not. |
| Ask tab | `CTRL-SHIFT-1` | While the AI Assistant is open. |
| Image tab | `CTRL-SHIFT-2` | While the AI Assistant is open. |
| Conversations tab | `CTRL-SHIFT-3` | While the AI Assistant is open. |
| New | `ALT-SHIFT-N` | While the keyboard focus is inside the AI Assistant; clicks the active tab's New button. |
| Delete | `CTRL-SHIFT-BACKSPACE` | While the keyboard focus is inside the AI Assistant; clicks the active tab's Delete button. |
| Options | `CTRL-SHIFT-,` | While the keyboard focus is inside the AI Assistant; clicks the active tab's Options button. |

Leave a shortcut empty to disable it.

> [!IMPORTANT]
> **You cannot use the AI Assistant's shortcuts while you are typing in a WYSIWYG editor** such as TinyMCE or JCE. These
> editors run in a frame of their own and receive the key presses themselves, so the page never sees them. This is how
> these editors work; AITiny can't do anything about it. The same can happen with page builders, code editors and other
> extensions which handle the keyboard themselves, without letting the key presses reach the page.
>
> In these cases, use the **AI Assistant** button in the header of the page (the `status` module position) to open the
> panel, or click outside the editor first.

### Shortcut syntax

An AI Assistant shortcut consists of zero or more modifier keys, and exactly one key, in this order. For example,
`CTRL-SHIFT-1` means holding down the `Ctrl` (Control) and `Shift` keys, and pressing the `1` key.

**Separators**. You can separate the modifiers and the key with a dash (`-`), a plus sign (`+`), or a space. The
following are all the same shortcut:

* `CTRL-SHIFT-1`
* `CTRL+SHIFT+1`
* `CTRL SHIFT 1`

**Letter case** does not matter: `CTRL-SHIFT-A`, `Ctrl-Shift-A` and `ctrl-shift-a` are the same.

**Modifiers** and their aliases:

| Modifier | Aliases | The key on Windows / Linux | The key on macOS |
| --- | --- | --- | --- |
| `CTRL` | `CONTROL` | Ctrl | Control (⌃) |
| `SHIFT` | | Shift | Shift (⇧) |
| `ALT` | `META`, `OPTION` | Alt | Option (⌥) |
| `CMD` | `COMMAND`, `WIN`, `SUPER` | Windows key / Super key | Command (⌘) |

Please note that `META` means the Alt / Option key, not the Command / Windows key.

**Keys**:

* Letters `A` to `Z`.
* Digits `0` to `9` (the ones in the row above the letters, not the numeric keypad).
* Function keys `F1` to `F24`.
* `ESC` (or `ESCAPE`), `ENTER` (or `RETURN`), `BACKSPACE`, `DEL` (or `DELETE`), `INS` (or `INSERT`), `HOME`, `END`,
  `PGUP` (or `PAGEUP`), `PGDN` (or `PAGEDOWN`), `LEFT`, `RIGHT`, `UP`, `DOWN` (the arrow keys), `SPACE`, `TAB`.
* The punctuation keys `,` `.` `/` `;` `'` `[` `]` `\` `-` `=` and `` ` ``.

You can use a separator character as the key when it comes last. For example, `CTRL-SHIFT--` means `Ctrl`, `Shift` and
the minus key, and `CTRL-SHIFT-,` means `Ctrl`, `Shift` and the comma key. The plus key is not supported; on most
keyboards it's `Shift` and `=`, so use e.g. `CTRL-SHIFT-=` instead of `CTRL-+`.

A shortcut without any modifier is only allowed for the function keys (e.g. `F9`), so that a shortcut can never get in
the way of normal typing.

### How shortcuts are matched

* **All the modifiers you list, and only those, must be held down.** `CTRL-SHIFT-1` does not fire when you press
  `Ctrl`+`Alt`+`Shift`+`1`.
* **Keys are matched by their position on the keyboard, not by the character they type.** The position is the one of
  that key on a US English keyboard. This way, holding `Shift` or `Option` doesn't change the key. On other keyboard
  layouts, the key may be labelled differently. For example, on a German keyboard `CTRL-SHIFT-Y` is the key labelled
  `Z`, and on a French keyboard `CTRL-SHIFT-1` is the key labelled `&` / `1`.
* An invalid shortcut is ignored. AITiny writes a warning about it in your browser's developer console.
* The tooltip of the **AI Assistant** button shows the open / close shortcut.

### Choosing shortcuts

Browsers and operating systems keep some keyboard shortcuts for themselves, and do not let web pages use them. For
example, `CTRL-SHIFT-N` opens a new private window in Chrome and Edge, and `CTRL-N`, `CTRL-T` and `CTRL-W` open and
close windows and tabs. That's why the default for **New** is `ALT-SHIFT-N`. On Windows, most shortcuts with the Windows
key belong to Windows; on macOS, many Command (`CMD`) shortcuts belong to macOS or the browser.

The other caveats under [General advice and warnings](#general-advice) apply as well: try your shortcuts on the browsers
and operating systems your users use.
