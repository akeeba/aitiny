# AITiny

AI service integration for Joomla's built-in TinyMCE editor

## What does it do?

AITiny integrates generative AI into Joomla's TinyMCE editor to generate new content, and to rewrite or refine existing content. 

### Our philosophy

LLMs (generative text AI) do not _have_ to be evil instruments of destruction any more than a knife does. Just like you can use a knife to make yummy food, you can use generative AI to process your content to fit your purpose.

### Indicative use cases

* Expanding sparse content provided by the client.
* Distilling long content into shorter text appropriate for use on the web.
* Creating abstracts.
* Extracting key points.
* Filling in missing factual information.
* Changing the tone of voice.
* Correcting spelling, grammar, and text quality errors.
* Machine translation.

### Key features

You can limit the plugin, or specific features, to certain user groups. By default, only Super Users can use it. You can connect to the AI service directly (WARNING! This leaks your API keys!), or by proxying through your server. When using the direct connection, the plugin supports streaming replies (you see the LLMs answer as it is formulated) with the possibility to abort mid-generation.

You can use a different model –but always the same service– for each feature. You can fine-tune the system prompts and other parameters (such as temperature, top_k, and maximum tokens) used for each feature. 

You can use the Custom feature to run a custom prompt against your text, or even define your own features if you find yourself using the same custom prompt frequently. 

## Requirements and compatibility

* Joomla 5.1 or later
* PHP 8.1 or later
* An AI service, or local AI implementation.

First-party supported AI services are:
* [DeepSeek](https://www.deepseek.com/en) 🇨🇳
* [Grok](https://groq.com) 🇺🇸
* [Mistral](mistral.ai) 🇫🇷
* [OpenAI](https://openai.com) 🇺🇸 (ChatGPT)
* [Scaleway](https://www.scaleway.com/en/docs/generative-apis/) 🇫🇷
* [Google](https://ai.google.dev) 🇺🇸 (Gemini)
* [Cohere](https://cohere.com) 🇨🇦

Supported AI service routers:
* [Martian](https://withmartian.com) 🇺🇸
* [OpenRouter](https://openrouter.ai) 🇺🇸

Or bring your own online, or local AI service such as:
* [Cortex](https://cortex.so) 🍎 🪟 🐧
* [GPT4All](https://www.nomic.ai/gpt4all) 🪟 🐧
* [Jan](https://jan.ai) 🍎 🪟 🐧 — Developer recommended ⭐️
* [LM Studio](https://lmstudio.ai) 🍎 🪟 🐧 Use its [OpenAI Compatibility API](https://lmstudio.ai/docs/app/api/endpoints/openai)
* [Llamafile](https://github.com/Mozilla-Ocho/llamafile) 🍎 🪟 🐧
* [Ollama](https://ollama.com) 🍎 🪟 🐧
* Any third party service compatible with the OpenAI API!

## To-do

* [x] (OAI) Provider: [Scaleway](https://www.scaleway.com/en/docs/generative-apis/api-cli/using-chat-api/)
* [x] (OAI) Provider: [Deepseek](https://api-docs.deepseek.com)
* [x] (OAI) Provider: [Mistral](https://docs.mistral.ai/api/)
* [x] (OAI) Provider: [Grok](https://console.groq.com/docs/api-reference#chat-create)
* [x] (OAI) Provider: [Martian](https://docs.withmartian.com/martian-model-router/getting-started/quickstart-integrating-martian-into-your-codebase/openai-curl)
* [x] (OAI) Provider: [OpenRouter](https://openrouter.ai/docs/quickstart)
* [x] (OAI) Provider: [Google (Gemini)](https://ai.google.dev/gemini-api/docs/openai)
* [x] (OAI) Provider: [Cohere](https://docs.cohere.com/v2/docs/compatibility-api)
* [ ] Limit custom actions by user groups
* [ ] Side-by-side comparison (content vs response)
* [ ] Modal keyboard control (ESC to stop / close; ENTER to send query / accept result)
* [ ] Stretch goal: MathJax support, see https://docs.mathjax.org/en/latest/basic/mathjax.html
* [ ] Document how you can create a VirtualHost / NginX server definition which proxies to an online AI service, passing the API key header for privacy.