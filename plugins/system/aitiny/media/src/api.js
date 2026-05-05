/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {sprintf} from "sprintf-js";
import {cleanText} from "./cleanText";

export class AITinyAPI
{
    /**
     * Indicates whether the generative AI operation should be aborted.
     *
     * @type  {boolean}
     */
    #abortFlag = false;

    /**
     * Optional function to call upon receiving a non-streaming response from the AI service.
     *
     * @type {Function|null}
     */
    #nonStreamingResponse = null;

    /**
     * Optional function to call upon receiving a partial, streaming response from the AI service.
     *
     * @type {Function|null}
     */
    #streamingResponse = null;

    /**
     * Optional function to call upon receiving the final streaming response from the AI service.
     *
     * @type {Function|null}
     */
    #finishedStreaming = null;

    /**
     * The AITiny Joomla plugin configuration options.
     *
     * @type {Object|null}
     */
    #options = null;

    #cleanText = true;

    /**
     * The AbortController for the Fetch API.
     *
     * @param {AbortController}
     */
    #controller

    constructor(options = null, callbacks = null)
    {
        // Set the options. If none are provided, use the default options.
        this.#options = options ?? Joomla.getOptions("plg_system_aitiny");

        // Make sure the callbacks are specified in an object.
        if (typeof callbacks !== "object")
        {
            callbacks = {};
        }

        // Set the callbacks
        this.#nonStreamingResponse = callbacks?.nonStreamingResponse ?? null;
        this.#streamingResponse    = callbacks?.streamingResponse ?? null;
        this.#finishedStreaming    = callbacks?.finishedStreaming ?? null;

        // Normalize the callbacks
        this.#nonStreamingResponse =
            typeof this.#nonStreamingResponse === "function" ? this.#nonStreamingResponse : null;
        this.#streamingResponse    = typeof this.#streamingResponse === "function" ? this.#streamingResponse : null;
        this.#finishedStreaming    = typeof this.#finishedStreaming === "function" ? this.#finishedStreaming : null;

        this.#controller = new AbortController();
    }

    setCleanText(cleanText)
    {
        this.#cleanText = cleanText;
    }

    getCleanText()
    {
        return this.#cleanText;
    }

    /**
     * Aborts the current AI service operation or process.
     *
     * @return {void}
     */
    abort()
    {
        this.#abortFlag = true;
    }

    /**
     * Generates an ALT attribute for an image.
     *
     * @param   prompt
     * @returns {Promise<void>}
     */
    async generateAltAttribute(prompt)
    {
        const response = await this.#fetchAltGenFromBackend(prompt);

        await this.#checkIfResponseIsOkay(response);
        await this.#processNonStreamingResponse(response);
    }

    /**
     * Creates an image generation prompt based on an article's (or article excerpt's) content.
     *
     * @param {String} article - The content of the article to use
     *
     * @returns {Promise<void>}
     */
    async generateImagePrompt( article, title)
    {
        title = typeof title === "undefined" ? "" : title
        const response = await this.#fetchImagePromptGenFromBackend(article, title);

        await this.#checkIfResponseIsOkay(response);
        await this.#processNonStreamingResponse(response);
    }

    /**
     * Generates meta description and keywords for an article.
     *
     * @param   prompt
     * @returns {Promise<void>}
     */
    async generateMeta(prompt)
    {
        const response = await this.#fetchMetagenFromBackend(prompt);

        await this.#checkIfResponseIsOkay(response);
        await this.#processNonStreamingResponse(response);
    }

    /**
     * Generates a response based on the provided use case and prompt.
     *
     * @param {string} useCase - The specific use case for which to generate the response.
     * @param {string} prompt - The input prompt used to generate the response.
     * @param {array} context - The conversation so far
     * @param {string} tone - Tone of Voice
     * @param {File[]} attachments - Optional file attachments to send with the request
     */
    async generate(useCase, prompt, context, tone, attachments = [])
    {
        const isStreaming = this.#options.stream;
        const response    = await this.#fetchFromBackend(useCase, prompt, context, tone, attachments);

        await this.#checkIfResponseIsOkay(response);

        // Non-streaming response; insert results
        if (!isStreaming)
        {
            await this.#processNonStreamingResponse(response);

            return;
        }

        await this.#processStreamingResponse(response);
    }

    /**
     * Checks if a fetch response has errors, throwing an Error exception if something's wrong.
     *
     * @param   response
     * @returns {Promise<void>}
     */
    async #checkIfResponseIsOkay(response)
    {
        if (response.ok)
        {
            return;
        }

        let errMessage = "";

        try
        {
            const messages = await response.json();

            errMessage = messages.message ?? response.statusText;
        }
        catch (e)
        {
            errMessage = response.statusText
        }

        var parsedJson = null;

        try
        {
            parsedJson = JSON.parse(errMessage);
        }
        catch (e)
        {
        }

        if (parsedJson?.error?.message)
        {
            throw new Error(
                sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, parsedJson?.error?.message));
        }

        // “Network error. HTTP 500: Some error description, blah blah.”
        throw new Error(
            sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, errMessage)
        );
    }

    /**
     * Generates a promise for fetching data from an AI service using the provided use case and prompt.
     *
     * ARCHITECTURE REMINDER:
     * - Presets: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
     * - Custom Prompt: showCustomAIDialog --> sendCallback --> fetchFromBackend --> process[Non]StreamingResponse
     *
     * This function handles two connection methods:
     * 1. **Proxied**: Routes the request through Joomla's `com_ajax` system.
     * 2. **Direct**: Queries the AI service endpoint directly (e.g., OpenAI-compatible or custom services).
     *
     * The connection details, service type, and other configurations are derived from the Joomla plugin options.
     *
     * @async
     * @function
     * @param {string} useCase - A specific use case used as part of the request configuration.
     * @param {string|Array} prompt - The user input to be used in the AI service query. Can either be a single
     *     string or an array of input strings.
     * @param {array} context - The conversation history
     * @param {string} tone - Tone of voice
     * @param {File[]} attachments - Optional file attachments
     * @returns {Promise<Response>} A promise resolving to the response from the fetch call.
     *
     * @throws {Error} Throws an error if the service type is unknown or unsupported.
     * @since  1.0.0
     */
    async #fetchFromBackend(useCase, prompt, context, tone, attachments = [])
    {
        prompt = Array.isArray(prompt) ? prompt : [prompt];

        // Filter the context
        context = Array.isArray(context) ? context : [];
        context = context.filter(item =>
            typeof item === "object"
            && item !== null
            && ["user", "assistant"].includes(item.role)
            && typeof item.message === "string"
            && item.message.length > 0
        );

        const formData = new FormData();
        formData.append("useCase", useCase);

        prompt.forEach(p => formData.append("prompt[]", p));

        context.forEach((item, index) =>
        {
            formData.append(`context[${index}][role]`, item.role);
            formData.append(`context[${index}][message]`, item.message);
        });

        if (typeof tone === "string" && tone !== "")
        {
            formData.append("tone", tone);
        }

        if (Array.isArray(attachments))
        {
            attachments.forEach(file => formData.append('attachments[]', file));
        }

        formData.append(Joomla.getOptions("csrf.token"), 1);

        return await fetch(
            this.#options.endpoint,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
                signal: this.#controller.signal,
            }
        )
    }

    async #fetchAltGenFromBackend(prompt)
    {
        prompt = Array.isArray(prompt) ? prompt : [prompt];

        const formData = new FormData();

        prompt.forEach(p => formData.append("prompt[]", p));

        formData.append(Joomla.getOptions("csrf.token"), 1);

        return await fetch(
            this.#options.altgenendpoint,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
                signal: this.#controller.signal,
            }
        )
    }

    async #fetchMetagenFromBackend(prompt)
    {
        prompt = Array.isArray(prompt) ? prompt : [prompt];

        const formData = new FormData();

        prompt.forEach(p => formData.append("prompt[]", p));

        formData.append(Joomla.getOptions("csrf.token"), 1);

        return await fetch(
            this.#options.metagenendpoint,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
                signal: this.#controller.signal,
            }
        )
    }

    async #fetchImagePromptGenFromBackend(article, title)
    {
        const formData = new FormData();

        formData.append('article', article);
        formData.append('title', typeof title === "undefined" ? "" : title);
        formData.append(Joomla.getOptions("csrf.token"), 1);

        return await fetch(
            this.#options.imagepromptendpoint,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
                signal: this.#controller.signal,
            }
        )
    }

    /**
     * Processes a streaming response from an AI service and updates the response modal accordingly.
     *
     * ARCHITECTURE REMINDER:
     * - Presets: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
     * - Custom Prompt: showCustomAIDialog --> sendCallback --> fetchFromBackend --> process[Non]StreamingResponse
     *
     * This function handles streamed responses from supported services (e.g., OpenAI, custom services).
     * It reads the streamed content, ensures proper formatting, parses the data, and updates the
     * modal with the response content dynamically as it is received.
     *
     * If the response specifies completion or if an abort signal is detected, the function halts further
     * processing.
     *
     * @async
     * @function
     * @param {Response} response - The HTTP response object containing the streamed data from the AI service.
     * @returns {Promise<void>} A promise resolving to void.
     *
     * @throws {Error} Throws an error if the service specified in the options is unknown or unsupported.
     * @since 1.0.0
     */
    async #processStreamingResponse(response)
    {
        let responseLiteral = "";
        this.#abortFlag     = false;
        const reader        = response.body?.pipeThrough(new TextDecoderStream()).getReader();

        if (!reader)
        {
            console.error("Streaming response body is not readable");

            return;
        }

        if (!reader)
        {
            console.error("Streaming response body is not readable");

            return;
        }

        switch (this.#options.service.toLowerCase())
        {
            case "anthropic":
                while (true)
                {
                    if (this.#abortFlag)
                    {
                        console.info("User aborted streaming AI response");

                        reader.cancel();
                        this.#controller.abort();
                        this.#controller = new AbortController();

                        break;
                    }

                    const {value, done} = await reader.read();

                    if (done)
                    {
                        console.debug("Streaming AI response done (no more data)");

                        break;
                    }

                    value.split("\n").forEach((data) =>
                    {
                        // Ignore empty lines, and lines starting with "event:".
                        if (data === "" || data.startsWith("event:"))
                        {
                            return;
                        }

                        // Abort if it does not start with the string literal "data:"
                        if (!data.startsWith("data:"))
                        {
                            // Is it a JSON error response?
                            let errorMessage = this.#decodeServiceError(data);

                            if (errorMessage)
                            {
                                throw new Error(errorMessage);
                            }

                            console.error("Streaming AI response does not start with \"data:\"", data);

                            return;
                        }

                        // Get the payload message
                        const actualMessage = data.substring(5).trim();

                        // Am I already done?
                        if (actualMessage === "data: {\"type\":\"message_stop\"}")
                        {
                            console.debug("Streaming AI response done (message_stop received)");

                            this.#abortFlag = true;

                            return;
                        }

                        let json;

                        try
                        {
                            json = JSON.parse(actualMessage);
                        }
                        catch (e)
                        {
                            console.error("Streaming AI response is not valid JSON", e);

                            return;
                        }

                        const type = json?.type ?? "";

                        if (type === "message_stop")
                        {
                            console.debug("Streaming AI response done (message_stop received)");

                            this.#abortFlag = true;

                            return;
                        }

                        if (type !== "content_block_delta")
                        {
                            console.debug("Ignoring message type: ", type);

                            return;
                        }

                        if (type === "error")
                        {
                            const errorMessage = json?.error?.message ?? null;

                            console.error("Error in streaming response: ", errorMessage ?? json);

                            throw new Error(errorMessage ?? data);
                        }

                        if (typeof json?.delta !== "object")
                        {
                            console.debug("Streaming AI response does not contain a delta object");

                            return;
                        }

                        if (json?.delta?.type !== "text_delta")
                        {
                            console.debug("Streaming AI response does not contain a text delta");

                            return;
                        }

                        if (typeof json.delta.text !== "string")
                        {
                            console.debug("Streaming AI response does not contain a text delta string literal");
                        }

                        responseLiteral += json.delta.text;

                        if (this.#streamingResponse)
                        {
                            this.#streamingResponse(responseLiteral);
                        }
                    });
                }
                break;

            case "custom":
            case "cohere":
            case "deepseek":
            case "github":
            case "google":
            case "groq":
            case "mistral":
            case "openai":
            case "openrouter":
            case "perplexity":
            case "scaleway":
                while (true)
                {
                    if (this.#abortFlag)
                    {
                        console.info("User aborted streaming AI response");

                        reader.cancel();
                        this.#controller.abort();
                        this.#controller = new AbortController();

                        break;
                    }

                    const {value, done} = await reader.read();

                    if (done)
                    {
                        console.debug("Streaming AI response done (no more data)");

                        break;
                    }

                    value.split("\n").forEach((data) =>
                    {
                        // Abort if it does not start with the string literal "data:"
                        if (!data.startsWith("data:"))
                        {
                            // Is it a JSON error response?
                            let errorMessage = this.#decodeServiceError(data);

                            if (errorMessage)
                            {
                                throw new Error(errorMessage);
                            }

                            console.error("Streaming AI response does not start with \"data:\"", data);

                            return;
                        }

                        // Get the payload message
                        const actualMessage = data.substring(5).trim();

                        // Am I already done?
                        if (actualMessage === "[DONE]")
                        {
                            console.debug("Streaming AI response done ([DONE] message received)");

                            this.#abortFlag = true;

                            return;
                        }

                        let json;

                        try
                        {
                            json = JSON.parse(actualMessage);
                        }
                        catch (e)
                        {
                            console.error("Streaming AI response is not valid JSON", e);

                            return;
                        }

                        if (!(json?.choices ?? []).length)
                        {
                            console.error("Streaming AI response does not contain the choices element");

                            return;
                        }

                        json.choices.forEach(choice =>
                        {
                            responseLiteral += choice.delta?.content ?? "";
                        });

                        if (this.#streamingResponse)
                        {
                            this.#streamingResponse(responseLiteral);
                        }
                    });
                }
                break;

            default:
                // “Unknown AI service foobar”
                throw new Error(
                    sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), this.#options.service));
        }

        if (this.#finishedStreaming)
        {
            this.#finishedStreaming(responseLiteral);
        }
    }

    /**
     * Processes a NON-streaming response from an AI service.
     *
     * ARCHITECTURE REMINDER:
     * - Presets: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
     * - Custom Prompt: showCustomAIDialog --> sendCallback --> fetchFromBackend --> process[Non]StreamingResponse
     *
     * By default, this method will update TinyMCE directly. If a callback function is provided, that function will
     * be called instead, with the cleaned-up AI response being its sole parameter.
     *
     * @async
     * @function
     * @param {Response} response - The HTTP response object containing the data from the AI service.
     * @throws {Error} Throws an error if the service specified in the options is unknown or unsupported.
     * @since 1.0.0
     */
    async #processNonStreamingResponse(response)
    {
        let insertText    = "";
        const comAjaxData = await response.json();

        if ((comAjaxData.success ?? null) === null || (comAjaxData.success && !(comAjaxData.data ?? false)))
        {
            // “The AI failed to respond.”
            throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        // An exception was reported
        if (!comAjaxData.success)
        {
            throw new Error(comAjaxData.message ?? Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        const rawData = comAjaxData.data;

        if (!this.#cleanText)
        {
            if (this.#nonStreamingResponse)
            {
                this.#nonStreamingResponse(rawData);
            }

            return;
        }

        if (Array.isArray(rawData))
        {
            insertText = "";

            rawData.forEach(data =>
                {
                    if (this.#cleanText)
                    {
                        insertText += cleanText(data) + "\n\n";

                        return;
                    }

                    data = typeof data === "string" ? data : "";

                    insertText += data + "\n\n";
                }
            )
        }
        else
        {
            insertText = this.#cleanText ? cleanText(rawData) : rawData;
        }


        if (this.#nonStreamingResponse)
        {
            this.#nonStreamingResponse(insertText);
        }
    }

    /**
     * Try to decode an input object or string as an AI service error response.
     *
     * @param  {*} data  The data to decode
     * @returns {string|null} The error message. NULL if none is found.
     * @since 1.0.0
     */
    #decodeServiceError(data)
    {
        if (typeof data === "object" && data.error?.message)
        {
            return data.error?.message;
        }

        if (typeof data === "object" && data.success === false && data.message)
        {
            return data.message;
        }

        if (typeof data !== "string")
        {
            return null;
        }

        let json = null;

        try
        {
            json = JSON.parse(data);
        }
        catch (e)
        {
            return null;
        }

        if (typeof json === "object" && json.error?.message)
        {
            return json.error?.message;
        }

        if (typeof json === "object" && json.success === false && json.message)
        {
            return json.message;
        }

        return null;
    }
}