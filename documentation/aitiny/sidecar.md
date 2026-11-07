# The AI Assistant

The AI Assistant –also called the “sidecar”– is a panel which slides in on the right-hand side of any page of your
site's administrator backend. It lets you talk to the AI and create images without having to open an editor, or a
separate AI chatbot site or application.

Think about the times you have a question about Joomla, or the content you are working on, while you are on a page which
has no editor: a list of articles, the Global Configuration, a component's options. Instead of opening a chatbot in
another browser tab, copying and pasting things back and forth, you open the AI Assistant, ask, and copy the answer
back.

The AI Assistant has up to three tabs:

* **[Ask](sidecar-ask.md)**. Have a conversation with the AI.
* **[Image](sidecar-image.md)**. Create a new image, or edit an existing one, and save it to the Media Manager.
* **[Conversations](sidecar-conversations.md)**. Your past conversations, if your site saves them.

The AI Assistant can also remember a few things about you –your name, language and preferences– in a per-user [memory
file](memory.md), and use them in every conversation. An experimental feature called [Dream](memory.md#dream) can keep
that memory file up-to-date by reading your past conversations.

## <a id="who"></a>Who can see the AI Assistant?

The AI Assistant only appears in the administrator backend of your site, and only to logged-in users who are allowed to
log into the backend. It never appears in the frontend of your site, in modal dialogs and other pages which are only
shown inside another page (`tmpl=component` pages), or to guests.

A user sees the AI Assistant when ALL of the following are true:

* **Enable the AI Assistant** is set to Yes in the [AI Assistant](plugin-params.md#params-sidecar) tab of the plugin
  options. This is the default.
* The user belongs to one of the AI Assistant's **Allowed user groups**, and to none of its **Denied user groups**. By
  default, only Super Users are allowed. See [How user groups are handled](user-groups.md#overlay).
* The user can use the **Custom…** action (it's enabled, and the user has its Access level), or the **AI Image** action
  (it's enabled, and the user has its Access level), or both. The Ask tab needs the former, the Image tab the latter.
* The user has not turned the AI Assistant off in their [AI Preferences](sidecar-preferences.md).

The Ask tab uses the settings of the **Custom…** writing tool (model, maximum completion tokens, temperature, top_p)
which you can find in the [Writing Tools](plugin-params.md#params-writing-tools) tab of the plugin options, and the
**Tone of Voice** of the Plugin tab as its default tone of voice. The Image tab uses the settings of the
[Images](plugin-params.md#params-imagegen) tab.

## <a id="button"></a>The AI Assistant button

AITiny adds an **AI Assistant** button with the AITiny logo to the header of backend pages, in the `status` module
position. That's the row of items at the top right of the Atum administrator template, next to the user menu. Click it
to open the AI Assistant; click it again to close it.

You can hide this button for everyone with the **Show the AI button** plugin option. Each user can override this in
their [AI Preferences](sidecar-preferences.md). The keyboard shortcut works whether the button is shown or not.

> [!NOTE]
> The button is rendered as a module in the `status` position of the administrator template. If you use a third-party
> administrator template which has no `status` position, you will not see the button. The AI Assistant and its keyboard
> shortcut still work.

## <a id="using"></a>Opening and closing the AI Assistant

You can open and close the AI Assistant by:

* clicking the **AI Assistant** button in the page header;
* pressing the **Open / close the AI Assistant** keyboard shortcut, `ALT-SHIFT-I` by default.

You can close the AI Assistant by pressing `Escape` while you are inside it, or by clicking the close button (×) at its
top.

The panel does not cover the page; you can keep working on the page while it is open. The AI Assistant remembers which
tab you used last, in your browser's storage, and opens on that tab the next time. You can move between the tabs with
the mouse, the arrow keys on the tab buttons, or the keyboard shortcuts below.

### <a id="selection"></a>Sending what you have selected on the page

If you have selected something on the page when you open the AI Assistant, AITiny hands it over to the panel:

* Selected text is put into the message box of the Ask tab. AITiny converts it to Markdown where possible, keeping
  headings, lists, links and emphasis; otherwise, it uses the plain text.
* Selected images are attached to your next message in the Ask tab (up to 10 images), if your AI service can receive
  images.
* The first selected image becomes the image to edit in the Image tab, if your image service can edit images.

This also works with text and images selected inside a TinyMCE or JCE editor, as long as you open the AI Assistant with
the **AI Assistant** button. Click the button; the selection is captured before the editor loses the focus.

## <a id="shortcuts"></a>Keyboard shortcuts

The AI Assistant has the following keyboard shortcuts. You can change them, or disable any of them, in the [AI
Assistant](plugin-params.md#params-sidecar) tab of the plugin options.

| Shortcut | Default | What it does |
| --- | --- | --- |
| Open / close the AI Assistant | `ALT-SHIFT-I` | Opens the AI Assistant if it's closed, closes it if it's open. Works on any backend page. |
| Ask tab | `CTRL-SHIFT-1` | Shows the Ask tab. |
| Image tab | `CTRL-SHIFT-2` | Shows the Image tab. |
| Conversations tab | `CTRL-SHIFT-3` | Shows the Conversations tab. |
| New | `ALT-SHIFT-N` | Clicks the **New** button of the active tab. |
| Delete | `CTRL-SHIFT-BACKSPACE` | Clicks the **Delete** button of the active tab. |
| Options | `CTRL-SHIFT-,` | Clicks the **Options** button of the active tab. |

All shortcuts except **Open / close the AI Assistant** only work while the AI Assistant is open. **New**, **Delete** and
**Options** only work while the keyboard focus is inside the panel, e.g. while you are typing in the Ask tab's message
box; this way they never act on the panel by accident while you are working on the page. They do nothing when the
active tab has no such button, or when the button is disabled.

The syntax of these shortcuts is explained in [Keyboard shortcuts](shortcuts.md#overlay).

> [!IMPORTANT]
> **The keyboard shortcuts do not work while you are typing in a WYSIWYG editor** such as TinyMCE or JCE. These editors
> run inside their own frame and receive the key presses themselves; the page never sees them. This is a limitation of
> how these editors work, not something AITiny can work around. The same can happen with page builders, code editors,
> and other extensions which handle the keyboard themselves.
>
> In these cases, click the **AI Assistant** button in the page header instead. You can also click anywhere on the page
> outside the editor, then use the shortcut.

## <a id="options-overview"></a>What else can be configured

* Which features each user group can use: [How user groups are handled](user-groups.md#overlay).
* What each user can turn on and off for themselves: [AI Preferences](sidecar-preferences.md).
* Whether conversations are saved, and for how long: [Saved conversations](sidecar-conversations.md).
* The memory file and Dream: [Memory and Dream](memory.md).
* Privacy, and what is stored in your database: [Security considerations](security-considerations.md#overlay-privacy).
