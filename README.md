# AITiny

AI service integration for Joomla's built-in TinyMCE editor, and the JCE Editor.

AITiny is free software, licensed under the [GNU GPL v3 or later](LICENSE.txt). Download the latest release from the
[Releases page](https://github.com/akeeba/aitiny/releases) and install it on your site as a regular Joomla extension.
[Read the documentation](https://www.akeeba.com/documentation/aitiny.html) to get started.

## What does it do?

AITiny integrates generative AI into Joomla. The AI features are added to the TinyMCE and JCE editors, as well as the article edit pages. You can use these features to create context-specific alt text for images, generate new content, and to rewrite, refine, or process existing content.

### Our philosophy

LLMs (generative text AI) is a tool. Focused and wise use of it can improve productivity, freeing your time for those parts of your content editing tasks which genuinely require human judgement and ingenuity.  

### Indicative use cases

* Context-specific alt text for images – not just image descriptions.
* Expanding sparse content provided by the client.
* Distilling long content into shorter text appropriate for use on the web.
* Creating abstracts.
* Extracting key points and keywords.
* Changing the tone of voice.
* Correcting spelling, grammar, and text quality errors.
* Machine translation.
* AI-assisted image editing (image-to-image transformation).
* Asking the AI questions, and creating images, on any backend page – no editor needed – with the AI Assistant.

### The AI Assistant

An **AI Assistant** button in the header of the Joomla backend, and a keyboard shortcut, open a panel on the right of any backend page. It has three tabs: **Ask**, to have a conversation with the AI; **Image**, to create or edit an image and save it to the Media Manager; and **Conversations**, to find, continue, and delete past conversations.

Each user can have a short **memory file** –their name, language, and preferences– which is sent with every conversation, so the AI's answers fit them better. The experimental **Dream** feature can keep it up-to-date by reading the user's past conversations. Site owners decide which user groups can use each feature, and each user can opt out of them in their **AI Preferences**.

### AI Image Editing

AITiny supports AI-assisted image editing (image-to-image transformation). You can use this feature to modify existing images using a text prompt.

**Common use cases and example prompts:**
* **Remove background**: "Remove the background and make it transparent" or "Replace the background with a solid white color".
* **Change style**: "Transform this photo into a comic book style illustration" or "Make this look like a van Gogh painting".
* **Add elements**: "Add a pair of sunglasses to the person in the image".
* **Change lighting**: "Change the lighting to a sunset golden hour effect".

Note: This feature requires an AI image service that supports image-to-image editing, such as Google Gemini, OpenAI (GPT Image), or Black Forest Labs Flux.

## Requirements and compatibility

* Joomla 5.4 to 6.2 inclusive
* PHP 8.1 to 8.6 inclusive
* An AI service, SaaS or locally hosted.

First-party supported AI services are:
* [Anthropic](https://www.anthropic.com) 🇺🇸
* [Cohere](https://cohere.com) 🇨🇦
* [DeepSeek](https://www.deepseek.com/en) 🇨🇳
* [Groq](https://groq.com) 🇺🇸
* [Mistral](mistral.ai) 🇫🇷
* [OpenAI](https://openai.com) 🇺🇸 (ChatGPT)
* [Scaleway](https://www.scaleway.com/en/docs/generative-apis/) 🇫🇷
* [Google](https://ai.google.dev) 🇺🇸 (Gemini)

Supported AI service routers:
* [OpenRouter](https://openrouter.ai) 🇺🇸

Or bring your own online, or local AI service such as:
* [LM Studio](https://lmstudio.ai) using its [OpenAI Compatibility API](https://lmstudio.ai/docs/app/api/endpoints/openai)
* [Cortex](https://cortex.so)
* [GPT4All](https://www.nomic.ai/gpt4all)
* [Jan](https://jan.ai)
* [Llamafile](https://github.com/Mozilla-Ocho/llamafile)
* [Ollama](https://ollama.com) using the OpenAI-comaptible API available in post–February 2025 versions
* Any third-party service compatible with the OpenAI API!

## TinyMCE limitations

You cannot currently place the AITiny icon wherever you want. It will always be placed right next to the `joomla` icon, i.e. the drop-down of `editor-xtd` button plugins. If this button is not present, it will be added at the very end of the toolbar (i.e. the last toolbar row). This may cause layout artefacts if the last toolbar row is crowded.

## JCE limitations

JCE support is still considered **experimental**. The major hurdle is that JCE is using a customised TinyMCE fork of TinyMCE 3 without any public documentation or source code.

You cannot currently place the AITiny icon wherever you want. It will always be placed right next to the `joomla` icon, i.e. the drop-down of `editor-xtd` button plugins. If this button is not present, it will be added at the very end of the first toolbar row. This may cause layout artefacts if the first toolbar row is crowded.

The following features do not work under JCE:

- Keyboard shortcuts for generative AI features cannot use special keys.

## Building from source

You can build the installable package yourself. You need a Linux or macOS environment (WSL2 on Windows is fine), with PHP CLI 8.1+, [Composer](https://getcomposer.org), [Phing](https://www.phing.info), and the [sass](https://sass-lang.com/install/) CLI in your `$PATH`.

The build uses shared Phing infrastructure from [akeeba/buildfiles-public](https://github.com/akeeba/buildfiles-public), which must be checked out as a sibling directory **named `buildfiles`**:

```bash
git clone https://github.com/akeeba/buildfiles-public.git buildfiles
git clone https://github.com/akeeba/aitiny.git
cd buildfiles
composer install
cd aitiny
composer install
phing git
```

The installable package is created in the `release` directory. Note that:

- `composer install` is required before building; the packager only assembles files already on disk and does not resolve dependencies.
- `phing git` recompiles the SCSS stylesheets, which is why the `sass` CLI is required even though the compiled CSS is included in the repository.
- The unit tests run with a plain `phpunit` (PHPUnit 11, installed globally). The Docker-based end-to-end suite under `tests/integration` is only available to Akeeba staff as it requires an internal version of `buildfiles` which contains the common code for these tests.
- Targets which upload releases or documentation to our servers only work with our internal buildfiles and credentials.