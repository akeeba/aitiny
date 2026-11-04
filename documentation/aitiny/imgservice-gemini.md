# Google Gemini

Google's Gemini models include image generation capabilities as part of their multimodal architecture. This means the
same model can understand and generate both text and images.

Good to know:

* **Company**: [Google](https://ai.google.dev)
* **Model Families**: Gemini
* **Free Tier**: Yes (with limits)

## Available models

**Nano Banana 2.1**

Google's latest image generation model, and the default.

**Nano Banana Pro (Gemini 3 Pro Image)**

Google's highest quality image generation model, at a higher cost.

**Nano Banana 2 Lite (Gemini 3.1 Flash Lite Image)**

The fastest and most cost-effective Nano Banana model. It is not optimised for editing with multiple images.

> [!NOTE]
> Gemini models do not support size selection.
>
> Google shut down its Imagen models in August 2026. AITiny 2.2.0 and later no longer offer the Google Imagen image
> service; updating AITiny switches sites using it to Gemini with the Nano Banana 2.1 model. Your Google API key
> works with both.

## Capabilities

* Text to Image: Yes
* Reference Image: Yes
* Image to Image (editing): Yes
* Multi-Image input: Yes

## Setup

1. Go to [Google AI Studio](https://aistudio.google.com) and create an API key.
1. Edit the **System - AITiny** plugin.
1. Go to the **Image generation** tab.
1. Under **Image Service** select `Gemini`.
1. Enter your API key.
1. Select your preferred **Model**.
1. Click on **Save & Close**.

> [!NOTE]
> You can use the same Google API key for both the text AI service (Google) and the Gemini image generation service.
