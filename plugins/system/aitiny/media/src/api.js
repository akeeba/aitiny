/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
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
     * Generates a response based on the provided use case and prompt.
     *
     * @param {string} useCase - The specific use case for which to generate the response.
     * @param {string} prompt - The input prompt used to generate the response.
     */
    async generate(useCase, prompt)
    {
        const isStreaming = this.#options.stream;
        const response    = await this.#fetchFromBackend(useCase, prompt);

        if (!response.ok)
        {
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

            // “Network error. HTTP 500: Some error description, blah blah.”
            throw new Error(
                sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, errMessage)
            );
        }

        // Non-streaming response; insert results
        if (!isStreaming)
        {
            await this.#processNonStreamingResponse(response);

            return;
        }

        await this.#processStreamingResponse(response);
    }

    /**
     * Convert a prompt string to a suitable chat completion message.
     *
     * Images are converted to image_url messages. Plain text is sent as a standard prompt.
     *
     * @param role  The role for the generated message, e.g. 'user'.
     * @param prompt  The contents of the prompt to encapsulate in a message.
     *
     * @returns {{role, content}|{role, content: {type: string, image_url: {url}}}}
     */
    #promptToMessage(role, prompt)
    {
        if (prompt.match(/^data:image\/.*;base64,[A-Za-z0-9+\/]{0,}(=){0,3}$/))
        {
            return {
                role:    role,
                content: {
                    type:      "image_url",
                    image_url: {
                        url: prompt
                    }
                }
            }
        }

        return {
            role:    role,
            content: prompt
        }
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
     * @param {string|string[]} prompt - The user input to be used in the AI service query. Can either be a single
     *     string or an array of input strings.
     * @returns {Promise<Response>} A promise resolving to the response from the fetch call.
     *
     * @throws {Error} Throws an error if the service type is unknown or unsupported.
     * @since  1.0.0
     */
    async #fetchFromBackend(useCase, prompt)
    {
        // CASE 1: PROXIED – The request is routed through Joomla's com_ajax.
        if (this.#options.connection === "proxy")
        {
            const formData = new FormData();
            formData.append("useCase", useCase);
            formData.append("prompt", prompt);
            formData.append(Joomla.getOptions("csrf.token"), 1);

            return await fetch(
                this.#options.endpoint,
                {
                    method: "POST",
                    cache:  "no-cache",
                    body:   formData
                }
            )
        }

        // CASE 2: DIRECT – Directly querying the service
        if (this.#options.try_start && this.#options.service.toLowerCase() === "custom")
        {
            const useCaseOptions = this.#options.useCase[useCase] ?? {};
            const payload        = {
                model: useCaseOptions.model ?? this.#options.model
            }

            await fetch(
                this.#options.endpoint + "models/start",
                {
                    method:  "POST",
                    mode:    "cors",
                    cache:   "no-cache",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    body:    JSON.stringify(payload)
                }
            );
        }

        switch (this.#options.service.toLowerCase())
        {
            // Case 2a. OpenAI-compatible service
            case "custom":
            case "anthropic":
            case "cohere":
            case "deepseek":
            case "google":
            case "grok":
            case "mistral":
            case "openai":
            case "openrouter":
            case "scaleway":
                const useCaseOptions = this.#options.useCase[useCase] ?? {};

                // Set up the prompts to send to the LLM. First, the system prompt.
                let messages = [
                    {role: "system", content: this.#options.systemPrompt},
                ];

                // Then the instruction prompt (used when asking the LLM to rewrite content).
                if (useCaseOptions.systemPrompt)
                {
                    messages.push({role: "user", content: useCaseOptions.systemPrompt});
                }

                // Finally, add the operator input string(s) as a user prompt.
                if (Array.isArray(prompt))
                {
                    prompt.forEach(p => messages.push(this.#promptToMessage('user', p)));
                }
                else
                {
                    messages.push(this.#promptToMessage('user', prompt));
                }

                // Construct the payload
                const payload = {
                    model:       useCaseOptions.model ?? this.#options.model,
                    messages,
                    n:           1,
                    stream:      this.#options.stream,
                    temperature: useCaseOptions.temperature ?? 0.7,
                    top_p:       useCaseOptions.top_p ?? 0.95
                }

                const max_completion_tokens = useCaseOptions.max_completion_tokens ?? this.#options.max_completion_tokens;

                if (max_completion_tokens > 0)
                {
                    payload.max_completion_tokens = max_completion_tokens;
                }

                // Filter out unsupported parameters
                if (!this.#options.supportedParams.model)
                {
                    delete payload.model;
                }

                if (!this.#options.supportedParams.n)
                {
                    delete payload.n;
                }

                if (!this.#options.supportedParams.temperature)
                {
                    delete payload.temperature;
                }

                if (!this.#options.supportedParams.top_p)
                {
                    delete payload.top_p;
                }

                if (!this.#options.supportedParams.max_completion_tokens)
                {
                    delete payload.max_completion_tokens;
                }

                let headers  = {
                    "Content-Type": "application/json"
                };
                const apiKey = this.#options.apiKey ?? "";

                if (typeof apiKey === "string" && apiKey.length > 0)
                {
                    headers["Authorization"] = `Bearer ${apiKey}`;
                }

                return await fetch(
                    this.#options.endpoint + "chat/completions",
                    {
                        method:  "POST",
                        mode:    "cors",
                        cache:   "no-cache",
                        headers: headers,
                        body:    JSON.stringify(payload)
                    }
                );

            // ERROR. Unknown AI service type.
            default:
                throw new Error(
                    sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), this.#options.service))
        }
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

        switch (this.#options.service.toLowerCase())
        {
            case "custom":
            case "anthropic":
            case "cohere":
            case "deepseek":
            case "google":
            case "grok":
            case "mistral":
            case "openai":
            case "openrouter":
            case "scaleway":
                const reader = response.body?.pipeThrough(new TextDecoderStream()).getReader();

                if (!reader)
                {
                    return;
                }

                while (true)
                {
                    if (this.#abortFlag)
                    {
                        reader.cancel();

                        break;
                    }

                    const {value, done} = await reader.read();

                    if (done)
                    {
                        break;
                    }

                    value.split("\n").forEach((data) =>
                    {
                        // Abort if it does not start with the string literal "data:"
                        if (!data.startsWith("data:"))
                        {
                            return;
                        }

                        // Get the payload message
                        const actualMessage = data.substring(5).trim();

                        // Am I already done?
                        if (actualMessage === "[DONE]")
                        {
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
                            return;
                        }

                        if (!(json?.choices ?? []).length)
                        {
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
        let insertText = "";

        // Proxy mode
        if (this.#options.connection === "proxy")
        {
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

            insertText = cleanText(Array.isArray(comAjaxData.data) ? comAjaxData.data[0] : comAjaxData.data);

            if (this.#nonStreamingResponse)
            {
                this.#nonStreamingResponse(insertText);
            }

            return;
        }

        // Direct mode. Processing depends by service type.
        switch (this.#options.service.toLowerCase())
        {
            case "custom":
            case "anthropic":
            case "cohere":
            case "deepseek":
            case "google":
            case "grok":
            case "mistral":
            case "openai":
            case "openrouter":
            case "scaleway":
                // Check whether we got any useful response.
                const data = await response.json();

                if (!data.choices || !Array.isArray(data.choices) || !data.choices.length)
                {
                    // “The AI failed to respond.”
                    throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
                }

                const firstChoice = data.choices.pop();

                if (typeof firstChoice !== "object" || !firstChoice.message || typeof firstChoice.message !== "object" || !firstChoice.message.content)
                {
                    // “The AI response contains no useful content.”
                    throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_EMPTY"));
                }

                // Insert the LLM reply into the insertion point.
                insertText = cleanText(firstChoice.message.content);
                break;

            default:
                // “Unknown AI service foobar”
                throw new Error(
                    sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), this.#options.service));
        }

        if (this.#nonStreamingResponse)
        {
            this.#nonStreamingResponse(insertText);
        }
    }
}