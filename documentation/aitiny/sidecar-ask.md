# The Ask tab

The Ask tab of the [AI overlay](sidecar.md) is where you have a conversation with the AI. It is the default tab of the
overlay.

The Ask tab is only available to users who can use the **Custom…** writing tool: **Show “Custom…“ action** must be set
to Yes, and the user must have the Access level set in the **Custom…** options in the [Writing
Tools](plugin-params.md#params-writing-tools) tab of the plugin options. The Ask tab also uses that tool's settings: its
model, maximum completion tokens, temperature, top_p, additional system prompt and tone of voice. The **Streaming**
option of the [Plugin](plugin-params.md#params-plugin) tab applies too.

## The toolbar

**New**

Starts a new conversation. The current one stays in the [Conversations](sidecar-conversations.md) tab, if your site
saves conversations.

**Export**

Downloads the conversation as a Markdown file named after the conversation's title. It has the title as a level 1
heading, and each message under a level 2 heading reading “You” or “AI”, followed by the date and time of the message.
The names of any attached files are listed, but not their contents.

**Delete**

When conversations are saved, this deletes the conversation from the database, and starts a new one. There is no
confirmation; it's what the button is for.

When conversations are not saved, this clears the conversation from the page, and starts a new one.

If [Dream](memory.md#dream) (experimental) had already read some of the messages of the conversation you deleted, a
message tells you that what the AI learned from it stays in your memory file, with a link to review your memory file.
Deleting a conversation never changes your memory file.

**Options**

Shows or hides the conversation's options:

* **AI model**. The AI model used for this conversation. **Default** is the model set up for the **Custom…** writing
  tool. The list shows the models of your AI service; choose **Other…** to type the name of a model which is not in the
  list.
* **Tone of voice**. The [tone of voice](find-your-voice.md) the AI uses in this conversation. **Default** is the tone
  of voice set up for the **Custom…** writing tool.

When conversations are saved, these options are saved with the conversation, and used again when you continue it.

## The title

New conversations are called “New conversation”. After the AI sends its first reply, AITiny asks the AI, in the
background, to come up with a short title for the conversation, using the same AI service and model. If that fails, the
title stays as it is.

You can change the title at any time by clicking the pencil button next to it.

## Writing a message

The cursor moves to the message box when you open the Ask tab.

Press `Enter` to send your message, or `Shift`+`Enter` to start a new line. While the AI is writing its reply, the
**Send** button becomes a **Stop** button you can use to stop it.

You can attach files to your message with the paperclip button, as long as your AI service accepts them. All AI services
which can read images accept images; Anthropic also accepts PDF files. You can attach up to 10 images to a message.

If you had selected text or images on the page when you opened the overlay, they are already in the message box, or
attached to your message. See [Sending what you have selected on the page](sidecar.md#selection).

> [!WARNING]
> Before you send the first message of a conversation, a warning reminds you not to include passwords, API keys or other
> secrets, or any personal or sensitive information, in your messages. Everything you send, including attachments, goes
> to your AI service.
>
> When your site saves conversations, the warning also tells you that conversations are saved unencrypted in your site's
> database, and that anyone who has or gains access to the database –on your site's server, or in a backup– can read
> them.
>
> The warning goes away once you send the first message. A short version, “Don't send secrets, or personal / sensitive
> information.”, is always visible under the message box.

## The AI's replies

The AI's replies are formatted Markdown: headings, lists, tables, code, links and so on. AITiny cleans up the HTML of
each reply before showing it, so a reply cannot run any code on your page.

Images in a reply are only shown when they are embedded in the reply itself (data URIs), or hosted on your own site.
Images hosted anywhere else are shown as links instead; click one to open it. This protects you from a kind of prompt
injection attack: text the AI reads –for example, a web page or a document you pasted– could trick it into writing an
image whose address contains your data, and simply displaying that image would send your data to someone else's server.

Each reply has a copy button with four options:

* **Plain text**. The reply's text, without any formatting. Images are left out.
* **Markdown**. The reply as Markdown. Images are left out.
* **HTML**. The HTML source of the formatted reply. Images are left out.
* **Rich text**. The formatted reply, including any images, which you can paste into an editor, a word processor or an
  email. If your browser does not support copying rich text, you get the HTML source instead.

## What is sent to the AI

Every time you send a message, AITiny sends your AI service:

* the system prompt of the [Plugin](plugin-params.md#params-plugin) tab, and the additional system prompt and tone of
  voice of the **Custom…** writing tool, or the tone of voice you chose in the conversation's options;
* your [memory file](memory.md), if Memory is enabled for you, and the Joomla, database and PHP versions of your site,
  if you have not turned that off in your [AI Preferences](sidecar-preferences.md);
* the whole conversation so far, and your new message with its attachments.

This is how every AI chat works: the AI does not remember anything between two messages, so it has to be sent the whole
conversation every time. The longer a conversation gets, the more each new message costs. Start a new conversation when
you change the subject.

## Saved and unsaved conversations

By default, AITiny saves conversations in your site's database, so you can continue them later, from any backend page,
and find them in the [Conversations](sidecar-conversations.md) tab. The conversation you are having is remembered in
your Joomla session: it is still there when you open the overlay on another page.

If saving conversations is turned off –by the site owner, for your user group, or by yourself in your [AI
Preferences](sidecar-preferences.md)– a conversation only exists on the page you are on. It's gone when you reload the
page, or go to another page. Nothing is written to the database.
