# Perplexity

This allows you to use AITiny with the API of Perplexity, an American AI company.

Good to know:

* **Company**: [Perplexity](https://www.perplexity.ai/)
* **Model Families**: Sonar, Sonar Pro, Sonar Reasoning, Sonar Reasoning Pro, Sonar Deep Research.
* **Free Tier**: No. API usage requires you buying API credits.

To use AITiny with Perplexity follow these steps:

1. Log into your Perplexity account and go to the [API keys](https://www.perplexity.ai/account/api/keys) page.
1. Click on **Generate API Key** to create a new API key.
1. Click on the Copy icon under Actions to copy it.
1. Edit the **System - AITiny** plugin.
1. Under **AI Service** select `Perplexity`.
1. Enter your API key in the **API Key / Token** area.
1. Click on **Save**.
1. When the page reloads, select your **Model**.

## Notes and Caveats

The list of available Perplexity models is hard-coded into the plugin's code. Perplexity does not provide an API method
to list the available models.

Perplexity is geared towards research. This makes it a good candidate for generating new content, albeit it will be a
fairly more expensive method for reworking existing text. Since it grounds its replies on search results, it makes an
excellent choice for the "Custom..." tool which lets you have a short conversation with the AI assistant.

Perplexity responses include references to the search results it used to generate the response. They look like this:
`[1]`. The actual search results and information about them is not included in the text itself; it is provided as
metadata. AITiny does NOT make use or display this metadata. As a result, you may want to add an instruction similar to
"Do not include references to the search results you used to respond." in the System Prompt of the AITiny plugin if you
are using Perplexity. Otherwise you will have to go through the text very carefully, removing these references.
