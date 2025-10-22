# Using with a live service

To use AI Tiny you need to connect it with an AI service. The easiest and best-performing option for that is using a third-party service.

In this video, we will demonstrate how to connect with three different services.

## OpenAI

OpenAI is the most well-known generative AI provider. The model they are best known for is, of course, ChatGPT.

To connect AI Tiny with OpenAI you need to first go to OpenAI's [API Keys](https://platform.openai.com/api-keys) page.

Click on the "Create new secret key" button at the top right of the page.

In the "Owned by" field select "You".

Under "Name" enter "AI Tiny", or the name of your site.

Under "Permissions" select "Restricted".

You need to give the "Read" permission on "Models", and the "Write" permission on "Model capabilities".

Click on the "Create secret key" button.

Click on the "Copy" button to copy the secret key to your clipboard. Please remember that you will not be able to see this key again. If you lose this key, you will have to create a new one.

Log into your site and go to the System, Manage, Plugins page.

Find the AI Tiny plugin and click on it.

Click on the "AI Service" drop-down and select the OpenAI option.

Right below it there is the "API Key slash Token" field. Click inside it and paste your token.

Click on the Save button in the toolbar to apply your changes.

You can now select which Model to use. At the time of this writing, the "GPT-5" model provides good quality without costing too much.

# Anthropic

Anthropic is yet another major generative AI provider. The model they are best known for is Claude.

To connect AI Tiny with Anthropic you need to first go to Anthropic's [API Keys](https://console.anthropic.com/settings/keys) page.

Click on the "Create Key" button at the top right of the page.

Enter a name for your key. A good choice here would be "AI Tiny", or the name of your site.

Click on the "Add" button.

Click on the "Copy Key" link to copy the secret key to your clipboard. Please remember that you will not be able to see this key again. If you lose this key, you will have to create a new one.

Log into your site and go to the System, Manage, Plugins page.

Find the AI Tiny plugin and click on it.

Click on the "AI Service" drop-down and select the Anthropic option.

Right below it there is the "API Key slash Token" field. Click inside it and paste your token.

Click on the Save button in the toolbar to apply your changes.

You can now select which Model to use. At the time of this writing, the "Claude 3.5 Haiku" model provides good balance between cost and quality.

## GitHub Models

GitHub has its own AI service, called GitHub Models. This gives you access to a number of models from companies like OpenAI, Anthropic, Cohere, DeepSeek, Mistral, Microsoft, and others. They are a good option if you want to try out a few models to find out which one works best for you.

To connect AI Tiny with GitHub you need to first go to your GitHub [Personal Access Tokens page](https://github.com/settings/personal-access-tokens) and create a new Personal Access Token.

Enter a token name. A good choice would be "AI Tiny", or the name of your site.

Scroll down to find the Expiration. By default, GitHub creates a short-lived token which expires in one calendar month. Click on the Expiration field and select "No expiration" to create a token which does not expire. 

Scroll all the way down to the Permissions header.

Click on the "Add Permissions" button. In the search box, type "Models". Then, check the Models checkbox which appears below.

Now click on the "Generate Token" button. You will see a prompt to confirm your action. Click on the "Generate Token" button there as well.

Click on the button next to your token to copy it to your clipboard. Please remember that you will not be able to see this token again. If you lose this token, you will have to create a new one.

Log into your site and go to the System, Manage, Plugins page.

Find the AI Tiny plugin and click on it.

Click on the "AI Service" drop-down and select the GitHub Models option.

Right below it there is the "API Key slash Token" field. Click inside it and paste your token.

Click on the Save button in the toolbar to apply your changes.

You can now select which Model to use.

## Conclusion

That's all the configuration you need to get started with AI Tiny. Edit some content on your site with the Joomla built-in TinyMCE editor, or the JCE editor, and you will see a prominent AI button in your toolbar. Click on it to access the AI Tiny features.

Thank you for watching!