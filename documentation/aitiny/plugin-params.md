# The plugin parameters

You can edit the plugin parameters by going to your site's back-end, **System**, **Manage**, **Plugins**. Look for and
click on System - AITiny to edit the plugin's parameters.

## <a id="params-plugin"></a>Plugin

The parameters under this section control the overall behaviour of the plugin.

> [!IMPORTANT]
> The **Access** option in the sidebar of the plugin's options page must always be set to **Public**. Use the Access
> and user group options of each feature to control who can use AITiny. See
> [The plugin's own Access](user-groups.md#plugin-access) for the reasons.
>
> AITiny warns you when it's set to anything else: with a warning at the top of the plugin's options, and with a notice
> on backend pages for users who can use AITiny or edit plugins. Users who can edit plugins also see a **Set the Access
> to Public** button in that notice, which fixes it with one click.

> [!NOTE]
> Some of the following options may be hidden depending on the option selected in a different setting. For example, the
> **Endpoint URL** is only shown when the **AI Service** selected is `Custom`.
>
> Some model configuration options such as **Maximum Completion Tokens** may have no effect for some AI services; these
> are noted in the documentation pages describing each supported AI service.

**AI Service**

Choose which [AI service](ai-service-reference.md) you want to use.

**Endpoint URL**

Only shown when using the `Custom` setting for the **AI Service** option. Enter the full URL to the API endpoint of an
AI service compatible with the OpenAI API specification.

Local AI services –used with the Custom service provider– require additional considerations when used by a live site.
Please read the "[Using a locally hosted AI service](local-ai.md)" section.

**API Key / Token**

Enter the API Key or API Token provided by the AI service under your user account. Commercial AI services require it to
communicate with them. Locally hosted AI services used with the `Custom` setting usually don't need one; you can leave
it empty.

**Model**

Choose the generative AI model which will be used by default.

To show the list, select an **AI Service** and enter the **Endpoint URL** or **API Key / Token**, depending on which
service you chose. Then, click on **Save** in the toolbar. When the page reloads, the Model drop-down will be populated.
If it still tells you to save the configuration, please check your settings above.

If you find the list to be out of sync with your AI service close the plugin options page (important!), then go to
**System**, **Maintenance**, **Clear Cache**. On this page, select the `plg_system_aitiny` item and click on the
**Delete** button in the toolbar. Now go back to the plugin option's page. The list should be reloaded. If this still
does not work please look at [Problems communicating with AI services](ts-network-issues.md).

**Auto-Load Model**

Only shown when using the `Custom` setting for the **AI Service** option.

When using a commercial AI service set this to `No`.

When using a locally hosted AI server (Ollama, LM Studio, Cortex, Jan, etc) it depends on your service.

Most locally hosted AI servers (e.g. Ollama, LM Studio, ...) handle model loading and unloading automatically. When
using those servers you can set this to `No`.

Other locally hosted AI servers, mostly those based on Cortex.so such as Jan, require _explicit_ model loading. If you
are using one of these servers you need to set this option to `Yes`.

> [!TIP]
> If the API documentation for your locally hosted AI server has a `/models/start` endpoint you need to set this option
> to `Yes`. If no such endpoint is documented, you can leave this option set to `No`.

**Streaming**

When enabled, the AI service is instructed to return the chunks of the response as they are generated instead of waiting
to return the entire response as a big block when it's fully ready. In this case, AITiny will show you the response as
it's being received. That's how AI chat on your browsers works.

The downside of streaming replies is that they consume a lot more bandwidth. The overhead of the reply is typically _ten
to thirty times_ the size of the reply, as opposed to _under ten percent_ when using a non-streaming reply.

Default: No.

**System Prompt**

The System Prompt used for all features of this plugin. For the **AI Generate** feature this is the only system prompt
used. For all other features it's the first system prompt used, the secondary one defined in other options further below
or, in the case of the **Custom…** tool, being provided by the user.

You should customise the prompt to match the content type, tone of voice, and target audience of your site. Think of it
as giving the AI service instructions on how to “role-play” the ideal person who should be writing content for the site.

_To better understand the fundamental generative AI concepts please consult the section of this documentation titled [A
crash course in generative AI](crash-course-in-genai.md)._

**Tone of Voice**

Choose one of the Tone of Voice presets. These add an additional system prompt which instruct the AI how to express
itself when generating new content or rewriting existing content. You may want to take a look at the
[samples](tone-of-voice-sample.md) to understand how each tone of voice preset affects text generation.

If you'd rather handle the tone of voice in the system prompt, you can choose None.

**Maximum Completion Tokens**

The maximum number of tokens that can be generated by the generative AI service. This includes visible output tokens
(the text you receive) and the invisible reasoning tokens (for reasoning models). Some AI services may ignore this
setting.

Set to `0` (default) to ignore this setting.

Please note that the `0` setting does not imply a potentially infinite length of reply. The reply size will be
constrained by the default value of maximum completion tokens set up by the service and model you are using. This is
typically fairly long, but certainly not infinite!

Service specific notes on maximum completion tokens:

* When using Anthropic, this option actually sets the `max_tokens` parameter which only takes output into account.
  Anthropic **requires** setting this parameter; it can never be omitted. When you set this to 0, a default value of
  `8192` will be used. This may be inappropriate, and cause errors, or trigger a message about exceeding your rate
  limit.

_To better understand the fundamental generative AI concepts please consult the section of this documentation titled [A
crash course in generative AI](crash-course-in-genai.md)._

**Temperature**

Sets the Temperature parameter of the generative AI model. It is a decimal value between `0.0` and `1.0`, or `0.0` and
`2.0` depending on the AI provider and model.

This setting controls the predictability of the words used in the generated text. A low setting (`0.1` to `0.5`) gives
high reliability and accuracy. It is the recommended value for the Writing Tools and any similar custom actions you may
define yourself.

A medium setting (`0.5` to `1.0`) strikes a balance between creativity and predictability. It is the recommended value
for text generation.

A high setting (`1.0` to `2.0`) gets very creative, but suffers greatly from hallucination (fabrications and
falsehoods). It is recommended only for creative writing and fictional content generation, as long as you understand
that the result may contain a lot of hallucinations.

The default value is `0.7`.

If you want to NOT pass this parameter to the model, set it to `0`.

Service specific notes on temperature:

* When using Anthropic models, the allowed range is `0.0` to `1.0`. AITiny sends any higher value as `1.0`, which is
  the most creative Anthropic allows. You may want to scale the temperature of the predefined writing tools down, e.g.
  by half (when a temperature of `0.7` is there by default, set it to `0.35`), to keep the same balance between them.
* Anthropic does not accept a temperature and a Top_p in the same request. AITiny sends the temperature, and only sends
  the Top_p when the temperature is `0`.

_To better understand the fundamental generative AI concepts please consult the section of this documentation titled [A
crash course in generative AI](crash-course-in-genai.md)._

**Top_p**

Also known as “nucleus sampling”. This setting affects how many words the model considers. Some AI services may ignore
this setting; use the **Temperature** setting instead.

Lower values (e.g. `0.5`) make the model only consider the most likely words, giving predictable, ‘safe’ text.

Higher values (`0.9` to `1.0`) let the model consider less likely words too, giving more varied text.

The default value is `0.95`.

If you want to NOT pass this parameter to the model, set it to `0`.

_To better understand the fundamental generative AI concepts please consult the section of this documentation titled [A
crash course in generative AI](crash-course-in-genai.md)._

**Debug Log**

AITiny always writes errors to the `aitiny.php` log file, in the logs folder of your site (set in Joomla's Global
Configuration; by default `administrator/logs`). When this option is enabled, it also writes debug information which
helps troubleshoot problems. Debug information is also written when Debug System is enabled in Joomla's Global
Configuration.

Default: No.

### <a id="params-access"></a>Who can use each feature

There is no option in this tab which controls who can use AITiny. Instead, every feature of the editor and of the
article edit page –AI Generate, each writing tool, each custom action, the ALT generator, image generation and editing,
and Auto-fill Meta– has its own **Access** option, in its own tab. Only users who have that Joomla Access level can use
the feature. The [AI Assistant](#params-sidecar) and its features use allowed and denied user groups instead.

Every **Access** option defaults to Super Users. Its empty choice, **- Default (Super Users) -**, also means Super Users
only. See [How user groups are handled](user-groups.md#editor).

> [!WARNING]
> It is strongly advised that you only give access to AITiny's features to users you trust not to abuse the generative
> AI.
>
> Since – at least for now – AITiny does not integrate with any third party AI security service to put any guardrails on
> the input text, it is possible that a malicious user overrides the system prompt, thereby using the generative AI to
> generate responses to whichever question they want while you incur the usage fees (if any). This is true _even if you
> do not make the **Custom…** tool available to them_.

## <a id="params-generation"></a>Generation

This tab contains a set of options which apply to the **AI Generate** feature shown in the TinyMCE editor. The options
are:

**Show “AI Generate” action**

Should the **AI Generate** feature be shown in the TinyMCE interface under the AI button?

Default: Yes.

**Keyboard Shortcut**

You can enter a [keyboard shortcut](shortcuts.md) to access this feature directly, without having to click through the
icons in the interface.

Default: `CTRL+SHIFT+13` (reminder: this means holding `CTRL`, `SHIFT`, and `ENTER`)

**Icon Class**

The icon class used for this feature in the TinyMCE interface. This accepts any [FontAwesome 6
icon](http://fontawesome.com/v6/icons/) in the Free collection of the Solid and Brand icons. These icons are shipped
with Joomla itself. Leave empty to not use an icon.

Default: `fa-laptop-code`

**Model**

Which model should be used to run this feature? The “`- Use Default -`” option means that the model selected under the
Plugin tab will be used.

Default: `- Use Default -`

**Additional System Prompt**

An additional system prompt which will be sent to the AI Service together with the main System Prompt defined in the
Plugin tab to give it more specific instructions for the task at hand.

Default: (empty)

**Tone of Voice**

Override the tone of voice set up in the plugin just for this feature. “- Use Default -” uses the **Tone of Voice** of
the Plugin tab.

Default: - Use Default -

**Maximum Completion Tokens**

As per the same-named option under the Plugin tab.

A value of 0 means “use the Maximum Completion Tokens defined under the Plugin tab”. If the value under the Plugin tab
is also 0 then the default value defined by the AI service and model will be used.

Default: 0

**Temperature**

As per the same-named option under the Plugin tab.

Default: 0.7

**Top_p**

As per the same-named option under the Plugin tab.

Default: 0.95

**Include extension-specific information (if any)**

Some third-party extensions provide information about what you are editing — product data, reference text, files — for
the AI to use. When this option is enabled, this feature sends that information, and the files attached to it, to the AI
service along with your text. When there is no such information on the page, this option does nothing. See [Information
from other extensions](extras-for-developers.md) for what it does and how extension developers provide it.

This option is not available for the **Custom…** writing tool, which instead asks you with a checkbox every time.

Default: No.

**Access**

Only users who have this Joomla Access level can use this feature. See [Who can use each feature](#params-access).

Default: Super Users.

## <a id="params-writing-tools"></a>Writing Tools

This tab contains a set of options which apply to the writing tools feature shown in the TinyMCE editor. The writing
tools are the **Proofread**, **Friendly**, **Professional**, **Concise**, and **Custom…** items.

The options for each feature are the same as those under the Generation tab, including its own **Access** option.
The **Custom…** action has fewer options: it has no **Additional System Prompt**, **Tone of Voice**, or **Include
extension-specific information (if any)** options, since you type your instructions yourself, and you choose whether to
include the extension-specific information with a checkbox every time.

The settings of the **Custom…** action (its model, maximum completion tokens, temperature, top_p and Access) are also
used by the Ask tab of the [AI Assistant](sidecar.md).

> [!TIP]
> You can find the default settings, including the default system prompt, for each predefined tool in the file
> `plugins/system/aitiny/src/defaults.json`.
>
> Moreover, if you ever feel you have messed up your prompt big time, you can revert to the default. Delete the prompt
> and then click on the **Save** button **TWICE**. The first save will reset the visible prompt to the built-in default
> (as per the contents of the `defaults.json` file described above), the second save will actually save that default
> prompt you are seeing into the plugin's configuration.

## <a id="params-altgen"></a>ALT Generator

This feature allows you to generate ALT attributes for image elements. This feature is available for both inline images
in the TinyMCE content editor, as well as any Media field in any Joomla form (e.g. the intro and full text image fields
in Joomla's article editor).

> [!IMPORTANT]
> You MUST use a model which supports **image input**. Here are some examples (NOT an exhaustive list!) depending on
> your AI provider that we have successfully tried with real world content:
>
> * OpenAI: the latest GPT Mini model available to you
> * Anthropic (Claude): the latest version of Haiku available to you
> * Locally hosted (LM Studio): Gemma 3, Qwen 2.5 VL

The options are:

**Show ALT generator**

Show the **Alt Text** item in the editor's right-click menu, when you right-click an image, and the ALT text button of
Media fields.

Default: Yes.

**Model**, **Maximum Completion Tokens**, **Temperature**, **Top_p**

As per the same-named options under the Generation tab. The default temperature is `0.3`.

**Access**

Only users who have this Joomla Access level can generate ALT attributes. See [Who can use each
feature](#params-access).

Default: Super Users.

**Truncate article text (characters)**

The ALT generator sends the text of the article, as context, along with the image. This is the maximum number of
characters of that text sent to the AI. You may have to lower it for models with a small context length.

Default: 10000.

**Maximum image size (pixels)**

Images wider or taller than this are scaled down before they are sent to the AI. Between 512 and 1024 pixels usually
keeps enough detail for an accurate ALT text, without a slow request costing you too many tokens.

Default: 768.

## <a id="params-custom-actions"></a>Custom Actions

If you find yourself frequently using the same prompt in the **Custom…** feature you can set up a Custom Action.

The options you have for each custom action are the same as those under Writing Tools and Generation, plus the
following:

**Title**

The title of this feature in the TinyMCE interface.

**Override System Prompt**

When enabled the Additional System Prompt of this custom action overrides (replaces) the System Prompt provided in the
Plugin tab. When disabled (default) the Additional System Prompt is used in addition to the System Prompt provided in
the Plugin tab. Tip: Enable this option if you want to create a completely different “personality”.

**Access**

Only users who have this Joomla Access level can use this custom action. Like every other **Access** option, it
defaults to Super Users, and its empty choice, **- Default (Super Users) -**, also means Super Users only; it does not
fall back to any other option. See [Who can use each feature](#params-access).

Default: Super Users.

## <a id="params-imagegen"></a>Images

This tab configures the AI image generation feature. Image generation uses a separate AI service from the text
generation features, as image generation requires specialised models.

**Show “AI Image” action**

Enable or disable the image generation feature. When disabled, the image generation button will not appear in the media
manager.

**AI Service**

Select the AI image generation service to use. Available options are: Automatic1111 (self-hosted Stable Diffusion),
Google Gemini, Black Forest Labs Flux, Minimax, and OpenAI.

**Endpoint**

Only shown for the Automatic1111 service. Enter the URL of your Automatic1111 / Stable Diffusion Web UI API endpoint.

**Flux Endpoint**

Only shown for the Flux service. Select the regional API endpoint to use: Global, EU, EU1, US, or US1.

**API Key / Token**

The API key or token for your selected image generation service. Not required for Automatic1111 (self-hosted).

**Model**

Select the image generation model. The available models depend on the service you have selected. Refer to the [Image
service reference](image-service-reference.md) chapter for details on each service's models.

**Style**

The default image style preset. When a style is selected, its prompt is appended to your image generation prompt to
guide the visual style of the generated image. There are over 30 style presets available, ranging from photographic and
cinematic to pixel art, anime, and claymation. The user can override this in the image generation modal.

**Aspect Ratio**

The default aspect ratio for generated images. Available options include 1:1, 3:4, 4:3, 2:3, 3:2, 9:16, 16:9, and 21:9.
Not all aspect ratios are available for all models. The user can override this in the image generation modal.

**Image Size**

The default image size: small, medium, or large. Not all sizes are available for all models; some models only support a
fixed output size. The user can override this in the image generation modal.

**Sampler**

Only shown for the Automatic1111 service. The sampler algorithm to use for image generation. Options include DPM2, DPM++
2M, DPM++ SDE, DPM++ 2M SDE, DPM++ 3M SDE, and Euler (default).

**Steps**

Only shown for the Automatic1111 service. The number of diffusion steps (1–150, default 20). More steps generally
produce higher quality images but take longer.

**Distilled CFG Scale**

Only shown for the Automatic1111 service. The Classifier Free Guidance scale (0–30, default 7). Higher values make the
image follow the prompt more closely, while lower values give the model more creative freedom.

**Image Save Location**

The Joomla Media Manager adapter to save generated images to. Defaults to `local-images`.

**Image Save Subdirectory**

The subdirectory within the media adapter where generated images are saved. Defaults to `aitiny`.

**Image Format**

The output image format: PNG, JPG, or WebP. Defaults to PNG.

**Insert Responsive Image**

When enabled, AITiny automatically generates smaller variants of the image (at 512px, 256px, and 128px widths) and sets
the appropriate `srcset` attribute on the image element. This improves page load times on smaller screens.

**Keyboard Shortcut**

An optional keyboard shortcut for the image generation button in the media manager.

**AI Image Icon Class**

The Font Awesome icon class used for the image generation button. Defaults to `fa-paintbrush`.

**AI Edit Icon Class**

The Font Awesome icon class used for the AI image editing button in Joomla media fields. This button only appears when
the configured image service supports image-to-image editing. Defaults to `fa-image-portrait`.

**Access**

The Joomla Access level required to use image generation and editing, in media fields and in the Image tab of the [AI
Assistant](sidecar-image.md). See [Who can use each feature](#params-access).

Default: Super Users.

## <a id="params-metagen"></a>Meta Generator

This tab configures the automatic meta description and meta keywords generation feature. When enabled, an **Auto-fill
Meta** button appears in the Metadata section of the Joomla article editor. Clicking it sends the article's title, body
content, and any custom fields to the AI, which returns a meta description and meta keywords that are automatically
filled into the corresponding fields.

**Show “Auto-fill Meta” action**

Enable or disable the Auto-fill Meta button on article edit forms. When disabled, the button will not appear.

**Model**

Choose the AI model to use for meta generation. “- Use Default -” uses the model selected in the Plugin tab.

**Additional System Prompt**

An additional system prompt appended to the built-in one. You can use this to provide extra instructions, such as asking
the AI to focus on specific aspects of your content, or to always include certain keywords.

**Maximum Completion Tokens**

The maximum number of tokens to generate. As with the other features, 0 means “use the Maximum Completion Tokens of
the Plugin tab”. Since meta descriptions and keywords are short, the default of 0 is usually fine.

**Temperature**

Controls the randomness of the AI's output. Lower values produce more deterministic results. The default of 0.3 is
conservative, producing consistent and predictable meta text. Increase it if you want more creative meta descriptions.

**Top_p**

Nucleus sampling parameter. The default of 0.95 works well for most use cases.

**Access**

The Joomla Access level required to use the Auto-fill Meta feature. See [Who can use each feature](#params-access).

Default: Super Users.

**Truncate article text (characters)**

The maximum number of characters from the article content to send to the AI. The default of 10,000 characters is
sufficient for most articles. If you have very long articles, you can increase this value, but keep in mind that longer
text consumes more tokens and costs more. The text is truncated at a word boundary.

## <a id="params-sidecar"></a>AI Assistant

This tab configures the [AI Assistant](sidecar.md), a panel on the right of every backend page where you can ask the AI
questions and create images, without an editor. Its Ask tab uses the settings of the **Custom…** writing tool (see
[Writing Tools](#params-writing-tools)), and its Image tab the settings of the [Images](#params-imagegen) tab.

**Enable the AI Assistant**

Master switch for the AI Assistant. When disabled, nobody sees the AI Assistant, its button, or its keyboard shortcuts.
The AI Assistant also needs the **Custom…** action or the **AI Image** action to be enabled and available to the user.

Turning this off does not delete any saved conversations or memory files; the options of the Conversations and Memory
tabs do that.

Default: Yes.

**Show the AI button**

Show a button opening the AI Assistant in the header of backend pages. Each user can change this in their [AI
Preferences](sidecar-preferences.md). The keyboard shortcut works either way.

Default: Yes.

**Allowed user groups**

Members of these user groups can use the AI Assistant. Selecting a group also allows its child groups. If you select no
group at all, only Super Users are allowed. See [How user groups are handled](user-groups.md#overlay).

Default: Super Users.

**Denied user groups**

Members of these user groups can NOT use the AI Assistant, even if they also belong to an allowed group. Selecting a
group also denies its child groups.

Default: (none).

### Keyboard shortcuts

The following options set the [keyboard shortcuts](shortcuts.md#overlay) of the AI Assistant. Each one is a list of
modifier keys and a key, separated by dashes, e.g. `CTRL-SHIFT-1` or `ALT-SHIFT-I`. Leave an option empty to disable
that shortcut.

> [!NOTE]
> Keyboard shortcuts do not work while the cursor is inside an editor such as TinyMCE or JCE, or a page builder, because
> the editor receives the key presses instead of the page. Use the AI button in the page header instead.

**Open / close the AI Assistant**

Default: `ALT-SHIFT-I`

**Ask tab**

Default: `CTRL-SHIFT-1`

**Image tab**

Default: `CTRL-SHIFT-2`

**Conversations tab**

Default: `CTRL-SHIFT-3`

**New**

Clicks the New button of the active tab. Only works while the keyboard focus is inside the AI Assistant.

Default: `ALT-SHIFT-N`

**Delete**

Clicks the Delete button of the active tab. Only works while the keyboard focus is inside the AI Assistant.

Default: `CTRL-SHIFT-BACKSPACE`

**Options**

Clicks the Options button of the active tab. Only works while the keyboard focus is inside the AI Assistant.

Default: `CTRL-SHIFT-,` (comma)

## <a id="params-conversations"></a>Conversations

This tab controls whether the conversations of the AI Assistant's Ask tab are saved, so users can continue them later in
the [Conversations](sidecar-conversations.md) tab.

**Save conversations**

Save the AI Assistant's conversations in the database, unencrypted. When disabled, conversations only last until the
page is reloaded, the Conversations tab is hidden, and **all conversations already saved are deleted**, for all users,
as soon as you save the plugin options.

Default: Yes.

**Allowed user groups** / **Denied user groups**

Which user groups may have their conversations saved. They work like the same-named options of the [AI
Assistant](#params-sidecar) tab. Members of other groups can still use the AI Assistant, but their conversations are not
saved.

Default: Super Users / (none).

**Maximum conversations per user**

When a user starts a new conversation and has more than this many, their oldest conversations (the ones whose last
message is the oldest) are deleted. 0 means no limit.

Default: 100.

**Maximum conversations in total**

When a new conversation is started and the site has more than this many, the oldest conversations of any user are
deleted. 0 means no limit.

Default: 0.

## <a id="params-memory"></a>Memory

A short [memory file](memory.md) per user, sent to the AI service with every question asked in the AI Assistant, so the
AI knows the user's name, language, and preferences.

**Enable memory**

Send each user's memory file to the AI service with their questions. When disabled, **all memory files and their history
are deleted**, for all users, as soon as you save the plugin options.

Default: Yes.

**Allowed user groups** / **Denied user groups**

Which user groups get a memory file. They work like the same-named options of the [AI Assistant](#params-sidecar) tab.

Default: Super Users / (none).

## <a id="params-dream"></a>Dream (experimental)

[Dream](memory.md#dream) is an **experimental** feature. It reads users' saved conversations after they have gone
quiet, and updates their memory file with what it learns about them. It needs **Save conversations** and **Enable
memory** to be enabled, and it uses your AI service, which costs money. See [What does it cost?](memory.md#cost)

**Enable Dream**

Experimental. Update users' memory files from their saved conversations. Turning this off stops Dream; it does not
delete the memory files.

Default: No.

**Allowed user groups** / **Denied user groups**

Which user groups Dream works for. They work like the same-named options of the [AI Assistant](#params-sidecar) tab. A
user must also be allowed to save conversations and to have a memory file.

Default: Super Users / (none).

**Run Dream**

When Dream runs. See [When does Dream run?](memory.md#triggers) for the pros and cons of each choice.

* _When the AI Assistant opens_. Dream processes the user's own conversations in the background when they open the
  AI Assistant or start a new conversation, at most once every **Minutes between runs**.
* _With Scheduled Tasks only_. Dream only runs from a Scheduled Task of the type “AITiny - Dream (experimental)” or
  “AITiny - Dream, command line only (experimental)”.

Scheduled Tasks of these types run with either choice.

Default: When the AI Assistant opens.

**Minutes between runs**

Only shown when **Run Dream** is set to _When the AI Assistant opens_. The minimum time, in minutes, between two runs of
Dream for the same user when it runs from the AI Assistant.

Default: 15.

**Idle time**

How many minutes a conversation must have had no new messages before Dream reads it. See [The idle
rule](memory.md#idle).

Default: 60.

**Forget after (months)**

Dream removes from the memory file anything it wrote, or last confirmed, more than this many months ago. Lines without a
date tag, i.e. the ones written by the user, are never removed. See [Date tags and how memories
expire](memory.md#tags).

Default: 12.

### Dream AI service

Dream can use a different, cheaper, AI service or model than the rest of AITiny. Cheap models work fine for Dream; see
[Which AI model should Dream use?](memory.md#models)

**AI Service**

The AI service Dream uses. “- Same as the main AI service -” uses the **AI Service**, **Endpoint URL** and **API Key /
Token** of the [Plugin](#params-plugin) tab. A different service needs its own API key.

Default: - Same as the main AI service -

**Endpoint URL**

Only shown when the Dream **AI Service** is `Custom`. As per the same-named option of the Plugin tab.

**API Key / Token**

Only shown when the Dream **AI Service** is not “Same as the main AI service”. The API key for the AI service Dream
uses.

**Model**

The ID of the AI model Dream uses, e.g. `gpt-5-mini`. There is no drop-down list; type the model's ID exactly as your AI
service names it.

When the Dream **AI Service** is “Same as the main AI service”, leave this empty to use the model of the main AI
service. When you have chosen a different service, you MUST enter a model; Dream does not use the main service's model
with a different service.

Default: (empty)

Dream uses the **Temperature** and **Top_p** of the [Plugin](#params-plugin) tab.
