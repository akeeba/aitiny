# Mistral

This allows you to use AITiny with the API of Mistral, a French AI company.

Good to know:

* **Company**: [Mistral](https://mistral.ai)
* **Model Families**: Mistral, Mixtral, Codestral, Ministral
* **Free Tier**: Yes (with rate and usage limits)

Unsupported configuration parameters:

* **Maximum Completion Tokens**

To use AITiny with Mistral follow these steps:

1. [Log into](https://admin.mistral.ai) your Mistral account.

1. Go to the [API keys](https://admin.mistral.ai/organization/api-keys) page under La Plateforme.

1. Click on **Create New Key** to create a new API key, and note it down.

1. Wait for 2 to 5 minutes.

   > [!IMPORTANT]
   > You **MUST** wait for a few minutes after creating a new API key before trying to use it. New API keys are not
   > activated immediately. If you try to use a new API key before it's fully activated on Mistral's side you will
   > experience a broken interface, no models being listed, and possibly other artifacts.

1. Edit the **System - AITiny** plugin.

1. Under **AI Service** select `Mistral`.

1. Enter your API key in the **API Key / Token** area.

1. Click on **Save**.

1. When the page reloads, select your **Model**.

   > [!NOTE]
   > Do not use anything in the Pixtral family of models. Pixtral is a _multi-modal_ model designed to process text _and
   > images_. There is no support for image processing in AITiny. It'll cost you more, it will be slower, and you will
   > see no benefit.

1. Click on **Save & Close**.

## Notes and Caveats

Alt text generation requires vision capabilities. As of August 2025, that's only provided by the Pixtral models. Using
any other model will return a confusing error claiming the service is unavailable.

Text rewriting tasks –especially proofreading when no changes to the text take place– may return HTML source code
instead of text in the editor _despite the model being explicitly told not to do that_.
