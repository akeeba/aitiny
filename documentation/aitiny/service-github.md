# GitHub Models

This allows you to use AITiny with the API of GitHub, a subsidiary of Microsoft, a USA-based company.

Good to know:

* **Company**: [GitHub](https://github.com/features/models)
* **Model Families**: Several supported, including models from OpenAI, Microsoft, Meta, Cohere, xAI, Mistral, etc.
* **Free Tier**: Depending on the model

To use AITiny with GitHub follow these steps:

1. [Log into](https://github.com/login) your GitHub account.

1. Go to GitHub's [Personal Access Tokens](https://github.com/settings/personal-access-tokens) page.

1. Generate a new Personal Access Token and note it down.

   > [!IMPORTANT]
   > Under **Permissions** you need to select `Models`.

1. Edit the **System - AITiny** plugin.

1. Under **AI Service** select `GitHub`.

1. Enter your Personal Access Token in the **API Key / Token** area.

1. Click on **Save**.

1. When the page reloads, select your **Model**.

   > [!NOTE]
   > If you do not have billing information in your account you will only be able to use the models with a free tier.
   > You can check the available models and their free tiers, if any, on [GitHub's Models catalog
   > page](https://github.com/marketplace?type=models).

1. Click on **Save & Close**.

## Notes and Caveats

GitHub provides different free usage tiers depending on the model you choose, and they are fairly low. Some models do
not have a free tier at all. There is no guarantee that free tiers will continue existing at all in the future.
