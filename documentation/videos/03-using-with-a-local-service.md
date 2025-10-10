# Using with a local service

To use AI Tiny you need to connect it with an AI service. If you are doing local development, or when you are not able or allowed to use a public AI service, you can use a local AI service. In this video we will see how you can connect AITiny to LM Studio, a popular local AI service provider.


Download and install LM Studio. Open it and follow its instructions to set it up and download your first model.

Then, go to the Developer tab.

Click on the Settings button.

Make sure the "Just-in-time Model Loading" and "Only Keep Last JIT Loaded Model" options are enabled.

Then, click on the toggle next to the Status label to enable LM Studio's AI server.

You should now see that the status is set to Running. Moreover, there is a "Reachable At" box showing a URL. Click on the copy icon next to it to copy it.


Log into your site and go to the System, Manage, Plugins page.

Find the AI Tiny plugin and click on it.

Click on the "AI Service" drop-down and select the Custom option.

Click inside the Endpoint URL text box below it and paste the URL you copied from LM Studio. Then, append slash v1 to it.

Click on the Save button in the toolbar to apply your changes.

You should now see your models.


Please remember that most locally hosted AI models do not support image processing. For alt text generation to work, you need at least one model which supports image processing. Go to the alt generator tab and select this model.

That's all there is to it! You are now ready to use AI Tiny without transmitting any information outside your own computer.

Thanks for watching!