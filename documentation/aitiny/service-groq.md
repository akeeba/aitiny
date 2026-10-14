# Groq

This allows you to use AITiny with the API of Groq, an American company providing inference (AI model execution)
services.

> [!NOTE]
> This integration has **ABSOLUTELY NOTHING** to do with the Grok AI model developed by xAI.

Good to know:

* **Company**: [Groq, Inc](https://groq.com)
* **Model Families**: various open weight models such as Llama, DeepSeek, Qwen, Mistral, Gemma, …
* **Free Tier**: Yes

To use AITiny with Groq follow these steps:

1. [Log into](https://console.groq.com) your Groq Cloud dashboard.
1. Go to the [API Keys](https://console.groq.com/keys) page.
1. Click on **Create API Key**.
1. Follow the on-screen prompts to create a new API key, and note it down.
1. Edit the **System - AITiny** plugin.
1. Under **AI Service** select `Groq`.
1. Enter your API key in the **API Key / Token** area.
1. Click on **Save**.
1. When the page reloads, select your **Model**.
1. Click on **Save & Close**.

## Notes and Caveats

Please note that very few models support vision (required for use in the alt text generation feature). As of August
2025, we found that `meta-llama/llama-4-maverick-17b-128e-instruct` works fairly well for this use case.
