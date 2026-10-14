# DeepSeek

This allows you to use AITiny with the API of DeepSeek, a Chinese AI company.

Good to know:

* **Company**: [DeepSeek](https://deepseek.com/en)
* **Model Families**: DeepSeek Chat, DeepSeek Reasoner
* **Free Tier**: No

To use AITiny with DeepSeek follow these steps:

1. [Log into](https://platform.deepseek.com/) your DeepSeek account.
1. Go to the [API keys](https://platform.deepseek.com/api_keys) page.
1. Generate a new API key and note it down.
1. Edit the **System - AITiny** plugin.
1. Under **AI Service** select `DeepSeek`.
1. Enter your API key in the **API Key / Token** area.
1. Click on **Save**.
1. When the page reloads, select your **Model**. We recommend DeepSeek Chat for most use cases.
1. Click on **Save & Close**.

## Notes and Caveats

DeepSeek does not support vision in its models. Therefore, you cannot use the alt text generator feature with it.
