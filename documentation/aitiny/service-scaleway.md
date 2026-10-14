# Scaleway

This allows you to use AITiny with the API of Scaleway, a French Platform as a Service (PaaS) company which also offers
a generative AI feature.

> [!NOTE]
> Scaleway offers generative AI with a small selection of open source / open weight models. They do not produce their
> own models, but inference (generative AI) runs on their own infrastructure, hosted in the European Union.

Good to know:

* **Company**: [Scaleway](https://www.scaleway.com)
* **Model Families**: GPT OSS, Qwen, Gemma, Mistral, Llama, DeepSeek, etc. For the full list, please consult the
  [Generative AI console page](https://console.scaleway.com/generative-api/models).
* **Free Tier**: No.

To use AITiny with Scaleway follow these steps:

1. [Log into](https://account.scaleway.com/) your Scaleway account

1. Follow [Scaleway's instructions to create an API key](https://www.scaleway.com/en/docs/iam/how-to/create-api-keys/).

   > [!WARNING]
   > You generate a key pair consisting of an Access Key ID and a Secret Key. It is the _Secret Key_ you need to use
   > with AITiny.

1. Edit the **System - AITiny** plugin.

1. Under **AI Service** select `Scaleway`.

1. Enter your _Secret Key_ in the **API Key / Token** area.

1. Click on **Save**.

1. When the page reloads, select your **Model**.
