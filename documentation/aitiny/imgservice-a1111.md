# Automatic1111 (Stable Diffusion)

Automatic1111 (A1111) is a popular web UI for running Stable Diffusion locally. This option allows you to use a
self-hosted Stable Diffusion instance for image generation, giving you full control over the models and generation
process without any per-image costs.

Good to know:

* **Software**: [Automatic1111 Stable Diffusion Web UI](https://github.com/AUTOMATIC1111/stable-diffusion-webui)
* **Self-Hosted**: Yes (runs on your own hardware)
* **Cost**: Free (you provide the hardware)

## Capabilities

* Text to Image: Yes
* Reference Image: No
* Image to Image (editing): No
* Multi-Image input: No

## Setup

1. Install and run the Automatic1111 Stable Diffusion Web UI on your machine or server. Make sure its API is enabled
   (start with the `--api` flag).
1. Edit the **System - AITiny** plugin.
1. Go to the **Image generation** tab.
1. Under **Image Service** select `Automatic1111`.
1. Enter the **Endpoint** URL of your A1111 instance (e.g. `http://localhost:7860`).
1. Configure the **Sampler**, **Steps**, and **CFG Scale** options as needed.
1. Click on **Save & Close**.

> [!WARNING]
> If your A1111 instance is running on your local machine or internal network, your web server will not be able to
> connect to it directly. You will need to expose it to the Internet or use a proxy service. Refer to the [Using a
> locally hosted AI service](local-ai.md) section for guidance.

> [!NOTE]
> Automatic1111 does not require an API key. The model used for generation is whichever model is currently loaded in
> your A1111 instance.
