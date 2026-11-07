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
     * Optional function to call with the notices about extension-specific information which was not sent to the AI.
     *
     * @type {Function|null}
     */
    #notices = null;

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

    /**
     * @param {Object|null} options    The configuration. Default: the `plg_system_aitiny` script options. Keys used:
     *                                 `endpoint` (the URL generate() posts to), `service`, `stream`, and the optional
     *                                 `extraFields` (additional form fields generate() sends: arrays are sent as
     *                                 `name[]`, booleans as 1 / 0; null and undefined values are left out).
     * @param {Object|null} callbacks  `nonStreamingResponse`, `streamingResponse`, `finishedStreaming`.
     */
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
        this.#notices              = callbacks?.notices ?? null;

        // Normalize the callbacks
        this.#nonStreamingResponse =
            typeof this.#nonStreamingResponse === "function" ? this.#nonStreamingResponse : null;
        this.#streamingResponse    = typeof this.#streamingResponse === "function" ? this.#streamingResponse : null;
        this.#finishedStreaming    = typeof this.#finishedStreaming === "function" ? this.#finishedStreaming : null;
        this.#notices              = typeof this.#notices === "function" ? this.#notices : null;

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
     * @param {File[]} attachments - File attachments to send to the AI service
     * @param {boolean} includeExtras - Send the extension-specific information on the page, if any
     */
    async generate(useCase, prompt, context = [], tone = '', attachments = [], includeExtras = false)
    {
        const isStreaming = this.#options.stream;
        const response    = await this.#fetchFromBackend(useCase, prompt, context, tone, attachments, includeExtras);

        await this.#checkIfResponseIsOkay(response);

        this.#reportNotices(response);

        // Non-streaming response; insert results
        if (!isStreaming)
        {
            await this.#processNonStreamingResponse(response);

            return;
        }

        await this.#processStreamingResponse(response);
    }

    /**
     * Returns the extension-specific information third-party extensions put on the page, if any.
     *
     * @returns {Object|null} NULL when there is none.
     * @since   3.0.0
     */
    static getExtras()
    {
        const extras = Joomla.getOptions("plg_system_aitiny_extras", null);

        if (typeof extras !== "object" || extras === null || Array.isArray(extras) || !Object.keys(extras).length)
        {
            return null;
        }

        return extras;
    }

    /**
     * Is there any extension-specific information on the page?
     *
     * @returns {boolean}
     * @since   3.0.0
     */
    static hasExtras()
    {
        return AITinyAPI.getExtras() !== null;
    }

    /**
     * Passes the server's notices about extension-specific information which was not sent to the AI to the callback.
     *
     * The server sends them in the X-AITiny-Notices header, as base64-encoded JSON.
     *
     * @param {Response} response - The HTTP response.
     * @since 3.0.0
     */
    #reportNotices(response)
    {
        const header = response.headers.get("X-AITiny-Notices");

        if (!header || !this.#notices)
        {
            return;
        }

        let notices = [];

        try
        {
            const bytes = Uint8Array.from(atob(header), c => c.charCodeAt(0));

            notices = JSON.parse(new TextDecoder().decode(bytes));
        }
        catch (e)
        {
            console.error("Cannot decode the AITiny notices", e);

            return;
        }

        if (!Array.isArray(notices))
        {
            return;
        }

        notices = notices.filter(notice => typeof notice === "string");

        if (notices.length)
        {
            this.#notices(notices);
        }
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
     * @param {File[]} attachments - File attachments to send to the AI service
     * @param {boolean} includeExtras - Send the extension-specific information on the page, if any
     * @returns {Promise<Response>} A promise resolving to the response from the fetch call.
     *
     * @throws {Error} Throws an error if the service type is unknown or unsupported.
     * @since  1.0.0
     */
    async #fetchFromBackend(useCase, prompt, context, tone, attachments = [], includeExtras = false)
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

        attachments = Array.isArray(attachments) ? attachments : [];
        attachments.forEach(file =>
        {
            if (file instanceof File)
            {
                formData.append("attachments[]", file, file.name);
            }
        });

        this.#appendExtraFields(formData);

        const extras = includeExtras ? AITinyAPI.getExtras() : null;

        if (extras !== null)
        {
            formData.append("includeExtras", "1");
            formData.append("extras", JSON.stringify(extras));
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

    /**
     * Appends the optional `extraFields` of the options to a request's form data.
     *
     * @param   {FormData} formData
     * @returns {void}
     * @since   3.0.0
     */
    #appendExtraFields(formData)
    {
        const extraFields = this.#options?.extraFields;

        if (!extraFields || typeof extraFields !== "object")
        {
            return;
        }

        const toString = value => typeof value === "boolean" ? (value ? "1" : "0") : String(value);

        for (const [name, value] of Object.entries(extraFields))
        {
            if (value === null || value === undefined)
            {
                continue;
            }

            if (Array.isArray(value))
            {
                value
                    .filter(item => item !== null && item !== undefined)
                    .forEach(item => formData.append(name + "[]", toString(item)));

                continue;
            }

            formData.append(name, toString(value));
        }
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

        let parseDataLine;

        switch (this.#options.service.toLowerCase())
        {
            case "anthropic":
                parseDataLine = message => this.#parseAnthropicDataLine(message);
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
            case "scaleway":
                parseDataLine = message => this.#parseOpenAICompatDataLine(message);
                break;

            case "perplexity":
                parseDataLine = message => this.#parsePerplexityAgentDataLine(message);
                break;

            default:
                // “Unknown AI service foobar”
                throw new Error(
                    sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), this.#options.service));
        }

        /**
         * Anything we received which is not a Server-Sent Event.
         *
         * This is typically an error response from the AI service (e.g. out of credits), sent as plain JSON instead
         * of an SSE stream. That JSON is often pretty-printed, therefore spread over multiple lines, and possibly
         * over multiple network chunks. We need to accumulate it before we can decode it.
         */
        let nonStreamText = "";

        // Incomplete line left over from the previous network chunk.
        let pendingLine = "";

        const processLine = line =>
        {
            line = line.endsWith("\r") ? line.slice(0, -1) : line;

            // Ignore empty lines, event names, and SSE comments (e.g. OpenRouter's keep-alive messages).
            if (line.trim() === "" || line.startsWith("event:") || line.startsWith(":"))
            {
                return;
            }

            if (!line.startsWith("data:"))
            {
                nonStreamText += line + "\n";

                // Is it a JSON error response?
                const errorMessage = this.#decodeServiceError(nonStreamText);

                if (errorMessage)
                {
                    throw new Error(errorMessage);
                }

                return;
            }

            const delta = parseDataLine(line.substring(5).trim());

            // The AI service told us the response is complete.
            if (delta === null)
            {
                this.#abortFlag = true;

                return;
            }

            if (delta === "")
            {
                return;
            }

            responseLiteral += delta;

            if (this.#streamingResponse)
            {
                this.#streamingResponse(responseLiteral);
            }
        };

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

                processLine(pendingLine);

                break;
            }

            const lines = (pendingLine + value).split("\n");

            pendingLine = lines.pop();

            for (const line of lines)
            {
                processLine(line);
            }
        }

        // We got something, but it was neither an AI response, nor an error we could decode.
        if (responseLiteral === "" && nonStreamText.trim() !== "")
        {
            console.error("Unexpected response from the AI service", nonStreamText);

            // “The AI failed to respond.”
            throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        if (this.#finishedStreaming)
        {
            this.#finishedStreaming(responseLiteral);
        }
    }

    /**
     * Parses the payload of an Anthropic streaming response `data:` line.
     *
     * @param   {string} message  The payload, i.e. everything after the `data:` prefix.
     * @returns {string|null} The text delta, empty string if there is none, NULL when the response is complete.
     * @throws  {Error} When the AI service reports an error.
     * @since   2.1.0
     */
    #parseAnthropicDataLine(message)
    {
        let json;

        try
        {
            json = JSON.parse(message);
        }
        catch (e)
        {
            console.error("Streaming AI response is not valid JSON", e);

            return "";
        }

        const type = json?.type ?? "";

        if (type === "error")
        {
            const errorMessage = json?.error?.message ?? null;

            console.error("Error in streaming response: ", errorMessage ?? json);

            throw new Error(errorMessage ?? message);
        }

        if (type === "message_stop")
        {
            console.debug("Streaming AI response done (message_stop received)");

            return null;
        }

        if (type !== "content_block_delta")
        {
            console.debug("Ignoring message type: ", type);

            return "";
        }

        if (json?.delta?.type !== "text_delta" || typeof json.delta.text !== "string")
        {
            console.debug("Streaming AI response does not contain a text delta string literal");

            return "";
        }

        return json.delta.text;
    }

    /**
     * Parses the payload of a Perplexity Agent API streaming response `data:` line.
     *
     * The text arrives in `response.output_text.delta` events. Search, tool and reasoning events carry no text.
     *
     * @param   {string} message  The payload, i.e. everything after the `data:` prefix.
     * @returns {string|null} The text delta, empty string if there is none, NULL when the response is complete.
     * @throws  {Error} When the AI service reports an error.
     * @since   3.0.0
     * @link    https://docs.perplexity.ai/api-reference/agent-post
     */
    #parsePerplexityAgentDataLine(message)
    {
        if (message === "[DONE]")
        {
            console.debug("Streaming AI response done ([DONE] message received)");

            return null;
        }

        let json;

        try
        {
            json = JSON.parse(message);
        }
        catch (e)
        {
            console.error("Streaming AI response is not valid JSON", e);

            return "";
        }

        const type = json?.type ?? "";

        if (type === "response.failed" || type === "error")
        {
            const errorMessage = json?.response?.error?.message ?? json?.error?.message ?? json?.message ?? null;

            console.error("Error in streaming response: ", errorMessage ?? json);

            // “The AI failed to respond.”
            throw new Error(errorMessage ?? Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        if (type === "response.completed")
        {
            console.debug("Streaming AI response done (response.completed received)");

            return null;
        }

        // Some services report errors in the middle of the stream.
        const errorMessage = this.#decodeServiceError(json);

        if (errorMessage)
        {
            throw new Error(errorMessage);
        }

        if (type !== "response.output_text.delta" || typeof json.delta !== "string")
        {
            console.debug("Ignoring message type: ", type);

            return "";
        }

        return json.delta;
    }

    /**
     * Parses the payload of an OpenAI-compatible streaming response `data:` line.
     *
     * @param   {string} message  The payload, i.e. everything after the `data:` prefix.
     * @returns {string|null} The text delta, empty string if there is none, NULL when the response is complete.
     * @throws  {Error} When the AI service reports an error.
     * @since   2.1.0
     */
    #parseOpenAICompatDataLine(message)
    {
        if (message === "[DONE]")
        {
            console.debug("Streaming AI response done ([DONE] message received)");

            return null;
        }

        let json;

        try
        {
            json = JSON.parse(message);
        }
        catch (e)
        {
            console.error("Streaming AI response is not valid JSON", e);

            return "";
        }

        // Some services report errors in the middle of the stream.
        const errorMessage = this.#decodeServiceError(json);

        if (errorMessage)
        {
            throw new Error(errorMessage);
        }

        if (!(json?.choices ?? []).length)
        {
            console.error("Streaming AI response does not contain the choices element");

            return "";
        }

        return json.choices.map(choice => choice.delta?.content ?? "").join("");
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
        if (typeof data === "object" && data !== null && data.error?.message)
        {
            return data.error?.message;
        }

        if (typeof data === "object" && data !== null && data.success === false && data.message)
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

        if (typeof json === "object" && json !== null && json.error?.message)
        {
            return json.error?.message;
        }

        if (typeof json === "object" && json !== null && json.success === false && json.message)
        {
            return json.message;
        }

        return null;
    }
}