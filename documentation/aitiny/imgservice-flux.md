# Black Forest Labs Flux

Flux is a family of image generation models by Black Forest Labs, known for producing high quality images with excellent
prompt adherence.

Good to know:

* **Company**: [Black Forest Labs](https://blackforestlabs.ai)
* **Model Families**: FLUX 3, FLUX.2, FLUX.1, FLUX Kontext
* **Free Tier**: No

## Available models

**FLUX 3 Image**

Black Forest Labs' latest image generation and editing model, and the default.

**FLUX 3 Image Klein**

A smaller, faster, and more cost-effective FLUX 3 model.

**FLUX.2 \[max\]**

The highest quality FLUX.2 model.

**FLUX.2 \[pro\]**

The standard FLUX.2 model, balancing quality and cost.

**FLUX.2 \[flex\]**

A flexible FLUX.2 model with a good balance of speed and quality.

**FLUX.2 \[klein\] (4b / 9b)**

Smaller, more cost-effective FLUX.2 models available in 4 billion and 9 billion parameter variants.

**FLUX Kontext \[pro\] / \[max\]**

Models specialised for context-aware image editing and generation. Do not support size selection.

**FLUX1.1 \[pro\] Ultra / FLUX1.1 \[Pro\]**

Previous generation models. The Ultra variant does not support size selection.

**FLUX.1 \[Dev\]**

First generation Flux model.

> [!NOTE]
> Black Forest Labs retired FLUX.1 \[Pro\] in October 2025. Updating to AITiny 2.2.0 or later switches sites using it to
> FLUX1.1 \[Pro\].

## Capabilities

* Text to Image: Yes
* Reference Image: Yes
* Image to Image (editing): Yes
* Multi-Image input: No

## Setup

1. Create an account at [Black Forest Labs](https://blackforestlabs.ai) and obtain an API key.
1. Edit the **System - AITiny** plugin.
1. Go to the **Image generation** tab.
1. Under **Image Service** select `Flux`.
1. Select the **Flux Endpoint** closest to your server's location (Global, EU, EU1, US, or US1).
1. Enter your API key.
1. Select your preferred **Model**.
1. Click on **Save & Close**.
