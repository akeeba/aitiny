# Image service reference

## <a id="imgservice-openai"></a>OpenAI

OpenAI offers image generation through the GPT Image model family.

Good to know:

* **Company**: [OpenAI](https://openai.com)
* **Model Families**: GPT Image
* **Free Tier**: No

## Available models

**GPT Image 2.6 Sunburst**

OpenAI's most capable image generation and editing model, and the default. Best where editing precision matters most.

**GPT Image 2.6 Flare**

A fast, high quality model for everyday image generation.

**GPT Image 2.5 Sunburst**

The previous generation's most capable model. Best where editing precision matters most.

**GPT Image 2.5 Flare**

The previous generation's fast, high quality model for everyday image generation.

**GPT Image 2**

The previous generation GPT Image model. OpenAI removes it on February 10th, 2027.

All GPT Image models support text-to-image, image-to-image editing, and multi-image input. They do not support size
selection; the image size follows the aspect ratio.

> [!NOTE]
> OpenAI shut down DALL-E 2, DALL-E 3, and GPT Image 1 in 2026, and removes GPT Image 1 Mini and GPT Image 1.5 on
> December 1st, 2026. Updating to AITiny 3.0.0 or later switches sites using any of them to GPT Image 2.5 Sunburst.

## Capabilities

* Text to Image: Yes
* Image to Image (editing): Yes
* Multi-Image input: Yes
* Reference Image: No

## Setup

1. Log into your [OpenAI account](https://platform.openai.com).
1. Go to the API Keys page and create a new API key.
1. Edit the **System - AITiny** plugin.
1. Go to the **Images** tab.
1. Under **Image Service** select `OpenAI`.
1. Enter your API key.
1. Select your preferred **Model**. We recommend GPT Image 2.6 Flare for everyday use, or GPT Image 2.6 Sunburst for
   highest quality.
1. Click on **Save & Close**.
