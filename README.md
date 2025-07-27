# AITiny

AI service integration for Joomla's built-in TinyMCE editor, and the JCE Editor.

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

## Requirements and compatibility

* Joomla 5.1 or later
* PHP 8.1 or later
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
- Alt–text generation for inline images.

## To-do

* [ ] Stretch goal: MathJax support, see https://docs.mathjax.org/en/latest/basic/mathjax.html

## Go live checklist

* [ ] Publish DocImport category "AITiny"
* [ ] Upload new download page
* [ ] Install new Compatibility component version
* [ ] Publish article "AITiny"
* [ ] Publish menu item "AITiny"
* [ ] Publish module "Announcement - AITiny"