# Google Imagen

Google Imagen is a dedicated image generation model family, separate from Gemini. Imagen models are specialised for
high-quality text-to-image generation.

Good to know:

* **Company**: [Google](https://ai.google.dev)
* **Model Families**: Imagen
* **Free Tier**: Yes (with limits)

## Available models

**Imagen 4**

The latest Imagen model with the best overall image quality.

**Imagen 4 Ultra**

A higher quality variant of Imagen 4, producing more detailed images at a higher cost.

**Imagen 4 Fast**

A faster, more cost-effective variant of Imagen 4.

**Imagen 3**

The previous generation Imagen model.

## Capabilities

* Text to Image: Yes
* Reference Image: No
* Image to Image (editing): No
* Multi-Image input: No

## Setup

The setup is identical to [Google Gemini](imgservice-gemini.md), except you select `Imagen` as the Image Service. You
can use the same Google API key.

> [!NOTE]
> Imagen models do not support the 2:3, 3:2, and 21:9 aspect ratios. They also do not support the "small" size option.
