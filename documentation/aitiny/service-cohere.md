# Cohere

This allows you to use AITiny with the API of Cohere, a Canadian AI company.

Good to know:

* **Company**: [Cohere](https://cohere.com)
* **Model Families**: Command A, Command R, Aya
* **Free Tier**: Yes (with API rate and usage limits)

Unsupported configuration parameters:

* **Maximum Completion Tokens**

To use AITiny with Cohere follow these steps:

1. [Log into](https://dashboard.cohere.com/welcome/login) your Cohere account.
1. Go to the [API keys](https://dashboard.cohere.com/api-keys) page.
1. Generate a production (paid, lax API rate) or trial (free of charge, lower API rate, usage limits apply) API key and
   note it down.
1. Edit the **System - AITiny** plugin.
1. Under **AI Service** select `Cohere`.
1. Enter your API key in the **API Key / Token** area.
1. Click on **Save**.
1. When the page reloads, select your **Model**. We recommend Command A for general use in English, or Aya Expanse for
   content in one of [the 23 languages supported by this model](https://docs.cohere.com/v2/docs/aya-expanse). If you are
   going to do AI translations we recommend Aya Expanse; it produced some of the best results we have seen across all
   models we have tried.
1. Click on **Save & Close**.

## Notes and Caveats

Only the Command A Vision model can be used for alt text generation. The Aya Vision model DOES NOT support structured
text (JSON) output which is required for this use case.

Cohere's models seem very resistant to following prompt instructions. Vision models may not return alt text in the
content's language despite being explicitly instructed to do so. Proof-reading always rewrites the source text, even
though the model is instructed not to.
