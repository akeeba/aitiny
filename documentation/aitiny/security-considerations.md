# Security considerations

AITiny is a powerful content-generation and image-editing tool. A user with access to its features can prompt the
configured AI service to fetch a remote URL — for example when submitting a reference image for image editing — and to
include any content the AI returns in the editor or in saved Joomla articles. The same is true of any Joomla extension
that lets editors embed externally-hosted images, including the Media Manager's filesystem providers and the `media`
form field.

For these reasons the guidance in [How user groups are handled](user-groups.md) is doubly important: access to AITiny
features should be limited to a small number of **trusted** users, and you should monitor the use of your AI service
closely with sensible spending limits applied.

## Trust the AI service

Configuring an AI service — including a third-party [Custom](ai-service-reference.md#service-custom) endpoint — requires
`core.edit` on `com_plugins`. This is the same privilege that lets an administrator see and rotate the API key, so it
should be granted only to people you would also trust with the key itself.

> [!IMPORTANT]
> AITiny cannot defend against a _hostile_ AI service. Once you have given an untrusted provider the endpoint URL and
> the API key, that provider can return any content it likes — including crafted content designed to take advantage of
> editor-side rendering bugs in AITiny or in third-party extensions, or content designed to manipulate editors into
> publishing misinformation on your behalf.
>
> Only point AITiny at AI service providers you would be willing to hand your article contents and your API key to. Free
> or unknown providers, public proxies, and any endpoint you cannot identify the operator of should be treated as
> hostile.

## <a id="reference-image-urls"></a>Reference image URLs

When you submit a reference image URL for image generation or editing, AITiny has to fetch that URL server-side in order
to send the bytes to the AI service. If the URL points at the site itself the file is read directly from the filesystem;
otherwise it is fetched over HTTP(S). In every branch the response is validated as a supported image (PNG, JPEG, WebP,
GIF, BMP), capped at 50 MB, and never echoed back to the editor.

This validation is what makes legitimate workflows — third party CDNs, placeholder services, and externally-hosted
AI-generated images — work safely. It does not, however, eliminate the residual _blind_ server-side request capability:
a sufficiently motivated attacker with access to AITiny features could still point the fetch at an internal host whose
response happens to be a valid image. The same caveat applies to any Joomla extension that lets editors embed images
hosted on third party domains, including the Media Manager's filesystem providers and the `media` form field.

## <a id="overlay-privacy"></a>Privacy and the AI Assistant

The [AI Assistant](sidecar.md) is more personal than the editor features: it can keep users' conversations, and a
[memory file](memory.md) about each user. This section tells you what is stored, where, and how it can be exported and
deleted.

### What is stored, and where

AITiny stores the following in your site's database, in tables named after AITiny (`#__aitiny_conversations`,
`#__aitiny_messages`, `#__aitiny_memory` and `#__aitiny_dream_state`):

* **Saved conversations**, unless saving them is turned off: each conversation's title, its model and tone of voice, the
  date and time it was created and of its last message, and every message, user and AI, in full. For attachments, only
  the file name and its type are stored, never the file itself.
* **Memory files**, unless Memory is turned off: the current memory file of each user, and up to 9 earlier versions,
  with their date and how each one was made.
* **Dream's bookkeeping** (Dream is experimental): when Dream last ran for each user, and which message of each
  conversation it read last.

> [!WARNING]
> **None of this is encrypted.** Anyone who can read your site's database can read all users' conversations and memory
> files. This includes anyone who can access the database on your site's server, anyone who gains such access by
> hacking your site, and anyone who has a **backup** of your site, wherever it's stored.
>
> The Ask tab warns users about this before their first message, and always shows a short reminder not to send secrets,
> or personal / sensitive information.

Images generated in the [Image tab](sidecar-image.md) are kept in a folder named `aitiny_sidecar` inside Joomla's
temporary directory until the user saves them. Unsaved images of all users are deleted once they are 24 hours old, and
a user's unsaved images are deleted right away when the user is deleted or a privacy removal request for them is
completed. Saved images go to the Media Manager, like any other image, and AITiny never deletes them.

Your AI service receives everything users send in the Ask tab, including attachments, together with their memory file,
and, unless they turn it off, the Joomla, database and PHP versions of your site. With Dream enabled, it also receives
the new messages of users' saved conversations. What the AI service does with them is governed by your agreement with
it.

### Privacy notices

AITiny integrates with Joomla's Privacy component (**Users**, **Privacy**). Its **Capabilities** page lists, under
AITiny:

* a notice about saved conversations, when **Save conversations** is enabled;
* a notice about the memory file, when **Enable memory** is enabled. It says that the user's name, preferred language
  and preferences, and optionally the site's Joomla, database and PHP versions, are sent to the AI service with every
  question in the AI Assistant;
* a notice about Dream, when **Enable Dream** is enabled as well. It says that saved conversations are sent to an AI
  service, which may be different from the main one, to update the memory files.

No notices are listed when the AI Assistant is disabled. Use these notices to update your site's privacy policy.

### Export and removal requests

When you complete a Privacy **export** request, the export includes the user's AITiny data in two sections:

* `aitiny_conversations`: one item per message, with the conversation's id, title, options and dates, and the message's
  role (user or AI), content, attachment names and date. A conversation without messages is exported as one item.
* `aitiny_memory`: one item per stored version of the memory file, with its content, date, and how it was made.

When you complete a Privacy **removal** request, AITiny deletes all of the user's conversations and their messages,
their memory file and its history, Dream's bookkeeping about them, and the images they generated in the Image tab but
did not save. AITiny never refuses a removal request.

Export and removal work on whatever data the user has, even if they are no longer allowed to use the AI Assistant, or
the features are now disabled: a user who lost access can still have stored data, and they're entitled to it.

### Deleting data

* **Users** can delete their own conversations in the Ask and Conversations tabs, and their memory file in their [AI
  Preferences](sidecar-preferences.md). Setting **Save conversations** or **Memory** to No in their AI Preferences
  deletes all their conversations, or their memory file and its history, when they save their profile. Only the users
  themselves see these preferences; other administrators, Super Users included, can't change them on their behalf.
* **Deleting a user account** deletes all their conversations, their memory file and its history, Dream's bookkeeping
  about them, and their unsaved images.
* **Super Users** can delete everyone's data at once: setting **Save conversations** to No in the plugin options deletes
  all saved conversations; setting **Enable memory** to No deletes all memory files. Both happen as soon as the plugin
  options are saved. Disabling the AI Assistant, or Dream, deletes nothing.
* **Old conversations** are deleted automatically according to the limits in the
  [Conversations](plugin-params.md#params-conversations) tab of the plugin options.

Deleting a conversation does not remove what Dream had already learned from it from the memory file. See [Deleting
conversations](memory.md#deleting).

Remember that deleting data from your site does not delete it from your existing backups, or from your AI service.

### Changing AI providers

If you change the AI service –the main one, or Dream's– everything sent from then on goes to the new provider, including
memory files built from past conversations, and the history of past conversations users continue. Whether that is
acceptable is a policy matter for Super Users. See [Changing AI providers](memory.md#providers).

## Reporting security issues

Please report security issues in AITiny to <security@akeeba.com> rather than disclosing them publicly, so we can
coordinate a fix and an advisory.
