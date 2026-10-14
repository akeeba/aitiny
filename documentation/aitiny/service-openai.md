# OpenAI (“ChatGPT”)

This allows you to use AITiny with the API of OpenAI, an American AI company.

Good to know:

* **Company**: [OpenAI](https://openai.com)
* **Model Families**: ChatGPT, o1, o2, o3, …
* **Free Tier**: No

To use AITiny with OpenAI follow these steps:

1. [Log into](https://platform.openai.com/login) your OpenAI account.
1. Go to the [API keys](https://platform.openai.com/api-keys) page.
1. Click on **Create New Secret Key** to create a new API key, and note it down.
1. Edit the **System - AITiny** plugin.
1. Under **AI Service** select `OpenAI`.
1. Enter your API key in the **API Key / Token** area.
1. Click on **Save**.
1. When the page reloads, select your **Model**.
1. Click on **Save & Close**.

## Notes and Caveats

Keep in mind that some models such as DALL•E, Whisper, etc as well as models with Audio or Transcribe in their name are
not applicable for text generation and cannot be used with AITiny.

The o family of models (o1, o2, …) are reasoning models which can answer more complex questions but cost a lot more. The
more generic GPT models are fine for most AITiny use cases.

You will need to use a model with Image listed under Input in its model card for the alt text generation feature. Please
refer to [OpenAI's Models page](https://platform.openai.com/docs/models) and click through each model to find out if it
supports image input, and how much it costs.
