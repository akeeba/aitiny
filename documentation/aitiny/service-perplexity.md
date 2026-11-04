# Perplexity

This allows you to use AITiny with the API of Perplexity, an American AI company.

Good to know:

* **Company**: [Perplexity](https://www.perplexity.ai/)
* **Models**: the Agent API effort levels Fast, Low, Medium, High, and Extra high.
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

AITiny uses Perplexity's Agent API. Instead of a model, you choose an effort level; Perplexity picks the model, the web
search, and the number of research steps for it. The higher the effort, the more thorough – and expensive – the reply.

| Effort     | Replaces                       |
|------------|--------------------------------|
| Fast       | Sonar, Sonar Pro               |
| Low        | Sonar Reasoning Pro            |
| Medium     |                                |
| High       | Sonar Deep Research            |
| Extra high | (new; in-depth research)       |

Perplexity retired its Sonar models when it ended Sonar Chat Completions on September 27th, 2026. Updating to AITiny
2.2.0 or later replaces any Sonar model you had selected with the effort level in the table above.

The list of effort levels is hard-coded into the plugin's code. Perplexity does not provide an API method to list them.

Perplexity is geared towards research. This makes it a good candidate for generating new content, albeit it will be a
fairly more expensive method for reworking existing text. Since it grounds its replies on search results, it makes an
excellent choice for the "Custom..." tool which lets you have a short conversation with the AI assistant.

Perplexity responses include references to the search results it used to generate the response. They look like this:
`[1]` with the Fast effort level, or `[web:1]` with the others. The actual search results and information about them is not included in the text itself; it is provided as
metadata. AITiny does NOT make use or display this metadata. As a result, you may want to add an instruction similar to
"Do not include references to the search results you used to respond." in the System Prompt of the AITiny plugin if you
are using Perplexity. Otherwise you will have to go through the text very carefully, removing these references.
