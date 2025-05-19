/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

window.tinymce.PluginManager.add(
    "aitiny",
    editor =>
    {
        /*! sprintf-js v1.1.3 | Copyright (c) 2007-present, Alexandru Mărășteanu <hello@alexei.ro> | BSD-3-Clause */
        !function ()
        {
            "use strict";
            var g = {
                not_string:    /[^s]/,
                not_bool:      /[^t]/,
                not_type:      /[^T]/,
                not_primitive: /[^v]/,
                number:        /[diefg]/,
                numeric_arg:   /[bcdiefguxX]/,
                json:          /[j]/,
                not_json:      /[^j]/,
                text:          /^[^\x25]+/,
                modulo:        /^\x25{2}/,
                placeholder:   /^\x25(?:([1-9]\d*)\$|\(([^)]+)\))?(\+)?(0|'[^$])?(-)?(\d+)?(?:\.(\d+))?([b-gijostTuvxX])/,
                key:           /^([a-z_][a-z_\d]*)/i,
                key_access:    /^\.([a-z_][a-z_\d]*)/i,
                index_access:  /^\[(\d+)\]/,
                sign:          /^[+-]/
            };

            function y(e)
            {
                return function (e, t)
                {
                    var r, n, i, s, a, o, p, c, l, u = 1, f = e.length, d = "";
                    for (n = 0; n < f; n++)
                    {
                        if ("string" == typeof e[n])
                        {
                            d += e[n];
                        }
                        else if ("object" == typeof e[n])
                        {
                            if ((s = e[n]).keys)
                            {
                                for (r = t[u], i = 0; i < s.keys.length; i++)
                                {
                                    if (null == r)
                                    {
                                        throw new Error(
                                            y(
                                                "[sprintf] Cannot access property \"%s\" of undefined value \"%s\"",
                                                s.keys[i],
                                                s.keys[i - 1]
                                            ));
                                    }
                                    r = r[s.keys[i]]
                                }
                            }
                            else
                            {
                                r = s.param_no ? t[s.param_no] : t[u++];
                            }
                            if (g.not_type.test(s.type) && g.not_primitive.test(s.type) && r instanceof Function && (r =
                                r()), g.numeric_arg.test(s.type) && "number" != typeof r && isNaN(r))
                            {
                                throw new TypeError(
                                    y("[sprintf] expecting number but found %T", r));
                            }
                            switch (g.number.test(s.type) && (c = 0 <= r), s.type)
                            {
                                case"b":
                                    r = parseInt(r, 10).toString(2);
                                    break;
                                case"c":
                                    r = String.fromCharCode(parseInt(r, 10));
                                    break;
                                case"d":
                                case"i":
                                    r = parseInt(r, 10);
                                    break;
                                case"j":
                                    r = JSON.stringify(r, null, s.width ? parseInt(s.width) : 0);
                                    break;
                                case"e":
                                    r =
                                        s.precision ? parseFloat(r).toExponential(s.precision) : parseFloat(r)
                                            .toExponential();
                                    break;
                                case"f":
                                    r = s.precision ? parseFloat(r).toFixed(s.precision) : parseFloat(r);
                                    break;
                                case"g":
                                    r = s.precision ? String(Number(r.toPrecision(s.precision))) : parseFloat(r);
                                    break;
                                case"o":
                                    r = (parseInt(r, 10) >>> 0).toString(8);
                                    break;
                                case"s":
                                    r = String(r), r = s.precision ? r.substring(0, s.precision) : r;
                                    break;
                                case"t":
                                    r = String(!!r), r = s.precision ? r.substring(0, s.precision) : r;
                                    break;
                                case"T":
                                    r = Object.prototype.toString.call(r).slice(8, -1).toLowerCase(), r =
                                        s.precision ? r.substring(0, s.precision) : r;
                                    break;
                                case"u":
                                    r = parseInt(r, 10) >>> 0;
                                    break;
                                case"v":
                                    r = r.valueOf(), r = s.precision ? r.substring(0, s.precision) : r;
                                    break;
                                case"x":
                                    r = (parseInt(r, 10) >>> 0).toString(16);
                                    break;
                                case"X":
                                    r = (parseInt(r, 10) >>> 0).toString(16).toUpperCase()
                            }
                            g.json.test(s.type) ? d += r : (!g.number.test(s.type) || c && !s.sign ? l = "" : (l =
                                c ? "+" : "-", r = r.toString().replace(g.sign, "")), o =
                                s.pad_char ? "0" === s.pad_char ? "0" : s.pad_char.charAt(1) : " ", p =
                                s.width - (l + r).length, a = s.width && 0 < p ? o.repeat(p) : "", d +=
                                s.align ? l + r + a : "0" === o ? l + a + r : a + l + r)
                        }
                    }
                    return d
                }(function (e)
                {
                    if (p[e])
                    {
                        return p[e];
                    }
                    var t, r = e, n = [], i = 0;
                    for (; r;)
                    {
                        if (null !== (t = g.text.exec(r)))
                        {
                            n.push(t[0]);
                        }
                        else if (null !== (t =
                            g.modulo.exec(r)))
                        {
                            n.push("%");
                        }
                        else
                        {
                            if (null === (t = g.placeholder.exec(r)))
                            {
                                throw new SyntaxError(
                                    "[sprintf] unexpected placeholder");
                            }
                            if (t[2])
                            {
                                i |= 1;
                                var s = [], a = t[2], o = [];
                                if (null === (o = g.key.exec(a)))
                                {
                                    throw new SyntaxError(
                                        "[sprintf] failed to parse named argument key");
                                }
                                for (s.push(o[1]); "" !== (a = a.substring(o[0].length));)
                                {
                                    if (null !== (o =
                                        g.key_access.exec(a)))
                                    {
                                        s.push(o[1]);
                                    }
                                    else
                                    {
                                        if (null === (o = g.index_access.exec(a)))
                                        {
                                            throw new SyntaxError(
                                                "[sprintf] failed to parse named argument key");
                                        }
                                        s.push(o[1])
                                    }
                                }
                                t[2] = s
                            }
                            else
                            {
                                i |= 2;
                            }
                            if (3 === i)
                            {
                                throw new Error(
                                    "[sprintf] mixing positional and named placeholders is not (yet) supported");
                            }
                            n.push({
                                placeholder: t[0],
                                param_no:    t[1],
                                keys:        t[2],
                                sign:        t[3],
                                pad_char:    t[4],
                                align:       t[5],
                                width:       t[6],
                                precision:   t[7],
                                type:        t[8]
                            })
                        }
                        r = r.substring(t[0].length)
                    }
                    return p[e] = n
                }(e), arguments)
            }

            function e(e, t)
            {
                return y.apply(null, [e].concat(t || []))
            }

            var p = Object.create(null);
            "undefined" != typeof exports && (exports.sprintf = y, exports.vsprintf =
                e), "undefined" != typeof window && (window.sprintf = y, window.vsprintf =
                e, "function" == typeof define && define.amd && define(function ()
            {
                return {sprintf: y, vsprintf: e}
            }))
        }();

        let modalAbortSignal = false;

        let modal = null;

        /**
         * Cleans and processes a given piece of text.
         *
         * This function performs the following operations on the input text:
         * 1. Converts Markdown-formatted text to HTML using a Markdown parser.
         * 2. Removes specified stop tokens that signify the end of sentences or content from the text.
         * 3. Attempts to unwrap the body of HTML content for cleaner text formatting.
         *
         * @param {string} text - The input text to be cleaned and processed.
         * @returns {string} The cleaned and processed text, with Markdown converted, stop tokens removed, and body
         *     unwrapped if applicable.
         * @since   1.0.0
         */
        const cleanText = (text) =>
        {
            const END_TOKENS = [
                "<|end|>",
                "<end_of_turn>",
                "<|end_of_text|>",
                "<|eot_id|>",
                "<|eom_id|>",
                "<|endoftext|>",
                "<|im_end|>",
                "<|END_OF_TURN_TOKEN|>",
                "<| end▁of▁sentence |>",
                "<|im_sep|>",
            ]

            const unmarkdown = (text) =>
            {
                return new showdown.Converter().makeHtml(text);
            }

            const removeStopToken = (text) =>
            {
                END_TOKENS.forEach(token =>
                {
                    const tokenLength = token.length;

                    if (text.endsWith(token))
                    {
                        return text.slice(0, -tokenLength);
                    }
                })

                return text;
            }

            const unwrapBody = (content) =>
            {
                let myHtml = null;

                try
                {
                    myHtml = new DOMParser().parseFromString(content, "text/html");
                }
                catch (e)
                {
                    return content;
                }

                let ret = myHtml.body.innerHTML || null;

                if (ret === "")
                {
                    return content;
                }

                return ret;
            }

            text = unmarkdown(text);
            text = removeStopToken(text);
            text = unwrapBody(text);

            return text;
        }

        /**
         * Checks if a specific type of web storage is available and functional.
         *
         * @param {string} type - The type of web storage to check, one of "localStorage" or "sessionStorage".
         * @returns {boolean} - Whether the specified storage type is available and functional.
         * @see https://developer.mozilla.org/en-US/docs/Web/API/Web_Storage_API/Using_the_Web_Storage_API
         */
        const isStorageAvailable = (type) =>
        {
            let storage;

            try
            {
                storage = window[type];
                const x = "__storage_test__";

                storage.setItem(x, x);
                storage.removeItem(x);

                return true;
            }
            catch (e)
            {
                return (
                    e instanceof DOMException &&
                    e.name === "QuotaExceededError" &&
                    storage &&
                    storage.length !== 0
                );
            }
        }

        /**
         * Registers a set of Font Awesome icons to the specified editor instance.
         *
         * @param  {Object} editor - The instance of the editor to register the Font Awesome icons with.
         * @since  1.0.0
         */
        const registerFontAwesome = editor =>
        {
            const options        = Joomla.getOptions("plg_system_aitiny");
            var fontAwesomeIcons = [];

            if (typeof (options.useCase ?? null) !== "object")
            {
                return;
            }

            Object.keys(options.useCase).forEach(key =>
            {
                if (!options.useCase.hasOwnProperty(key))
                {
                    return;
                }

                const useCase = options.useCase[key];

                if (typeof useCase.icon !== "string")
                {
                    return;
                }

                const cssClass = useCase.icon.trim();

                if (cssClass.length === 0 || !cssClass.startsWith("fa-") || cssClass.indexOf(" ") > -1)
                {
                    return;
                }

                fontAwesomeIcons.push(cssClass);
            })

            if (fontAwesomeIcons.indexOf("fa-code") === -1)
            {
                fontAwesomeIcons.push("fa-code");
            }

            // noinspection CssNoGenericFontName
            fontAwesomeIcons.forEach(
                icon => editor.ui.registry.addIcon(
                    icon,
                    `<span class="fas ${icon}" aria-hidden="true" style="font-family: Font Awesome\\ 6 Free"></span>`
                )
            );
        };

        /**
         * Registers custom icons for they TinyMCE editor instance.
         *
         * @function
         * @param {object} editor - The TinyMCE editor instance to which the icons will be registered.
         *
         * The icons are defined with unique identifiers and SVG images sourced from system paths.
         * Icons registered include:
         * - `aitiny-black`: A black logo icon.
         * - `aitiny-rainbow`: A rainbow logo icon.
         *
         * @since   1.0.0
         */
        const registerIcons = editor =>
        {
            const systemPaths = Joomla.getOptions("system.paths");
            editor.ui.registry.addIcon(
                "aitiny-black",
                `<img src="${systemPaths.rootFull}media/plg_system_aitiny/icon/logo_black.svg" width="32" height="32" style="height: 32px; width: 32px" alt="" />`
            )
            editor.ui.registry.addIcon(
                "aitiny-rainbow",
                `<img src="${systemPaths.rootFull}media/plg_system_aitiny/icon/logo_rainbow.svg" width="32" height="32" style="height: 32px; width: 32px" alt="" />`
            )
        };

        /**
         * Retrieves the current selection content from the editor.
         *
         * This function returns the content currently selected by the user in the editor.
         * If no content is selected, it retrieves the text content from the current node
         * where the cursor is positioned.
         *
         * @function
         * @returns {string} The selected content or the text content of the current node.
         * @since   1.0.0
         */
        const getSelection = () =>
        {
            let selectedContent = editor.selection.getContent();

            if (!selectedContent)
            {
                const currentNode = editor.selection.getNode();
                selectedContent   = currentNode.textContent || currentNode.innerText;
            }

            return selectedContent;
        };

        /**
         * Replaces the current selection in the editor with the provided text.
         *
         * @param  {string} text - The text to replace the current selection in the editor.
         * @since  1.0.0
         */
        const replaceSelectionInEditorWith = text =>
        {
            if (!editor.selection.getContent())
            {
                editor.selection.select(editor.selection.getNode(), true);
            }

            editor.selection.setContent(text);
        }

        /**
         * Generates a promise for fetching data from an AI service using the provided use case and prompt.
         *
         * ARCHITECTURE REMINDER:
         * - Presents: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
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
        const fetchFromBackend = async (useCase, prompt) =>
        {
            const options = Joomla.getOptions("plg_system_aitiny");

            // CASE 1: PROXIED – The request is routed through Joomla's com_ajax.
            if (options.connection === "proxy")
            {
                const formData = new FormData();
                formData.append("useCase", useCase);
                formData.append("prompt", prompt);
                formData.append(Joomla.getOptions("csrf.token"), 1);

                return await fetch(
                    options.endpoint,
                    {
                        method: "POST",
                        cache:  "no-cache",
                        body:   formData
                    }
                )
            }

            // CASE 2: DIRECT – Directly querying the service
            if (options.try_start && options.service.toLowerCase() === "custom")
            {
                const useCaseOptions = options.useCase[useCase] ?? {};
                const payload        = {
                    model: useCaseOptions.model ?? options.model
                }

                await fetch(
                    options.endpoint + "models/start",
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

            switch (options.service.toLowerCase())
            {
                // Case 2a. OpenAI-compatible service
                case "custom":
                case "cohere":
                case "deepseek":
                case "google":
                case "grok":
                case "martian":
                case "mistral":
                case "openai":
                case "openrouter":
                case "scaleway":
                    const useCaseOptions = options.useCase[useCase] ?? {};

                    // Set up the prompts to send to the LLM. First, the system prompt.
                    let messages = [
                        {role: "system", content: options.systemPrompt},
                    ];

                    // Then the instruction prompt (used when asking the LLM to rewrite content).
                    if (useCaseOptions.systemPrompt)
                    {
                        messages.push({role: "user", content: useCaseOptions.systemPrompt});
                    }

                    // Finally, add the operator input string(s) as a user prompt.
                    if (Array.isArray(prompt))
                    {
                        prompt.forEach(p => messages.push({role: "user", content: p}));
                    }
                    else
                    {
                        messages.push({role: "user", content: prompt});
                    }

                    // Construct the payload
                    const payload = {
                        model:       useCaseOptions.model ?? options.model,
                        messages,
                        n:           1,
                        stream:      options.stream,
                        temperature: useCaseOptions.temperature ?? 0.7,
                        top_p:       useCaseOptions.top_p ?? 0.95
                    }

                    const max_completion_tokens = useCaseOptions.max_completion_tokens ?? options.max_completion_tokens;

                    if (max_completion_tokens > 0)
                    {
                        payload.max_completion_tokens = max_completion_tokens;
                    }

                    // Filter out unsupported parameters
                    if (!options.supportedParams.model)
                    {
                        delete payload.model;
                    }

                    if (!options.supportedParams.n)
                    {
                        delete payload.n;
                    }

                    if (!options.supportedParams.temperature)
                    {
                        delete payload.temperature;
                    }

                    if (!options.supportedParams.top_p)
                    {
                        delete payload.top_p;
                    }

                    if (!options.supportedParams.max_completion_tokens)
                    {
                        delete payload.max_completion_tokens;
                    }

                    let headers  = {
                        "Content-Type": "application/json"
                    };
                    const apiKey = options.apiKey ?? "";

                    if (typeof apiKey === "string" && apiKey.length > 0)
                    {
                        headers["Authorization"] = `Bearer ${apiKey}`;
                    }

                    return await fetch(
                        options.endpoint + "chat/completions",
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
                    editor.notificationManager.open({
                        text: sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), options.service),
                        type: "error"
                    });

                    if (modal ?? null)
                    {
                        modal.close();
                    }

                    break;
            }
        }

        /**
         * Processes a streaming response from an AI service and updates the response modal accordingly.
         *
         * ARCHITECTURE REMINDER:
         * - Presents: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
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
         * @throws {Error} Throws an error if the service specified in the options is unknown or unsupported.
         * @since 1.0.0
         */
        const processStreamingResponse = async (response) =>
        {
            const options       = Joomla.getOptions("plg_system_aitiny");
            let responseLiteral = "";
            modalAbortSignal    = false;

            switch (options.service.toLowerCase())
            {
                case "custom":
                case "cohere":
                case "deepseek":
                case "google":
                case "grok":
                case "martian":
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
                        if (modalAbortSignal)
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
                                modalAbortSignal = true;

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

                            modal.setResponse(responseLiteral, true, true);
                        });
                    }
                    break;

                default:
                    // “Unknown AI service foobar”
                    throw new Error(
                        sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), options.service));
            }

            modal.setResponse(responseLiteral, true, false);
        }

        /**
         * Processes a NON-streaming response from an AI service.
         *
         * ARCHITECTURE REMINDER:
         * - Presents: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
         * - Custom Prompt: showCustomAIDialog --> sendCallback --> fetchFromBackend --> process[Non]StreamingResponse
         *
         * By default, this method will update TinyMCE directly. If a callback function is provided, that function will
         * be called instead, with the cleaned-up AI response being its sole parameter.
         *
         * @async
         * @function
         * @param {Response} response - The HTTP response object containing the data from the AI service.
         * @param callback - Optional function to call upon receiving the response.
         * @throws {Error} Throws an error if the service specified in the options is unknown or unsupported.
         * @since 1.0.0
         */
        const processNonStreamingResponse = async (response, callback = null) =>
        {
            const options  = Joomla.getOptions("plg_system_aitiny");
            let insertText = "";

            const replyBack = () =>
            {
                if (callback)
                {
                    callback(insertText);
                }
                else
                {
                    replaceSelectionInEditorWith(insertText);
                }
            };

            // Proxy mode
            if (options.connection === "proxy")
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

                replyBack();

                return;
            }

            // Direct mode. Processing depends by service type.
            switch (options.service.toLowerCase())
            {
                case "custom":
                case "cohere":
                case "deepseek":
                case "google":
                case "grok":
                case "martian":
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
                        sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), options.service));
            }

            replyBack();
        }

        /**
         * Asynchronously processes and retrieves an AI-generated response based on the given use case and prompt.
         *
         * ARCHITECTURE REMINDER:
         * - Presents: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
         * - Custom Prompt: showCustomAIDialog --> sendCallback --> fetchFromBackend --> process[Non]StreamingResponse
         *
         * The function supports both streaming and non-streaming responses, depending on the configuration provided
         * in the Joomla plugin options.
         *
         * @param {string} useCase - The specified use case for the AI response, describing the context or purpose.
         * @param {string} prompt - The input text or question for the AI to generate a response.
         * @returns {Promise<void>} - A promise that resolves after processing the AI response and updating
         *                            the editor content.
         * @throws {Error} - Throws an error when there is a selection issue, network error, invalid AI response,
         *                   or unsupported AI service.
         * @since  1.0.0
         */
        const generateAndInsert = async (useCase, prompt) =>
        {
            const options     = Joomla.getOptions("plg_system_aitiny");
            const isStreaming = options.stream && options.connection === "direct";

            try
            {
                editor.setProgressState(true);

                // Make sure we have a selection
                let selectedContent = getSelection();

                if (!selectedContent)
                {
                    // “You must select some text, or put the cursor inside some text, to get an AI response.”
                    // noinspection ExceptionCaughtLocallyJS
                    throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT"));
                }

                const response = await fetchFromBackend(useCase, prompt);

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
                        sprintf(
                            Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, errMessage));
                }

                // Non-streaming response; insert results
                if (!isStreaming)
                {
                    await processNonStreamingResponse(response);

                    return;
                }

                // Streaming response; open modal and process
                modal = new window.plgSystemAitiny.Modal({
                    showPrompt:       false,
                    showContent:      false,
                    showResponse:     true,
                    stopCallback:     () => modalAbortSignal = true,
                    responseCallback: insertText => replaceSelectionInEditorWith(insertText),
                });

                await processStreamingResponse(response);
            }
            catch (error)
            {
                editor.notificationManager.open({
                    text: Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message,
                    type: "error"
                });

                if (modal ?? null)
                {
                    modal.close();
                }
            }
            finally
            {
                editor.setProgressState(false);
            }
        }

        /**
         * Displays a dialog allowing the user to run a custom prompt against the AI service.
         *
         * Edge Cases:
         * - If the user has no content selected, the function proceeds with the prompt alone.
         * - If session storage is unavailable, prompts are not stored persistently across executions.
         *
         * @since 1.0.0
         */
        const showCustomAIDialog = () =>
        {
            try
            {
                let selectedContent             = getSelection();
                const options                   = Joomla.getOptions("plg_system_aitiny");
                const isStreaming               = options.stream && options.connection === "direct";
                const isSessionStorageAvailable = isStorageAvailable("sessionStorage");
                const prompt                    = (isSessionStorageAvailable ? sessionStorage.getItem(
                    "plg_system_aitiny.prompt") ?? null : null);
                const sendCallback              = async (prompt) =>
                {
                    if (isSessionStorageAvailable)
                    {
                        sessionStorage.setItem("plg_system_aitiny.prompt", prompt);
                    }

                    let messages   = selectedContent ? [prompt, selectedContent] : prompt;
                    const response = await fetchFromBackend("custom", messages);

                    modal.showResponse();

                    // Non-streaming response; insert results
                    if (!isStreaming)
                    {
                        await processNonStreamingResponse(
                            response,
                            insertText => modal.setResponse(insertText, true, false)
                        );

                        return;
                    }

                    // Streaming response; use the already open modal to process
                    await processStreamingResponse(response);
                };

                modal = new window.plgSystemAitiny.Modal({
                    showPrompt:       true,
                    prompt:           prompt,
                    content:          selectedContent,
                    showContent:      !!selectedContent,
                    showResponse:     false,
                    stopCallback:     () => modalAbortSignal = true,
                    sendCallback:     sendCallback,
                    responseCallback: insertText => replaceSelectionInEditorWith(insertText)
                })
            }
            catch (error)
            {
                editor.notificationManager.open({
                    text: Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message,
                    type: "error"
                });

                if (modal ?? null)
                {
                    modal.close();
                }
            }
        }

        /**
         * Adds a custom menu button to the TinyMCE editor for AI-based actions.
         *
         * @since  1.0.0
         */
        const addAIRewriteButton = () =>
        {
            const options     = Joomla.getOptions("plg_system_aitiny");
            var items         = [];
            var numTopActions = 0;

            if (typeof (options.useCase ?? null) !== "object")
            {
                options.useCase = {};
            }

            if (options.useCase.gen.show ?? true)
            {
                numTopActions++;

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.gen.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"),
                    onAction: async (_) => generateAndInsert("gen", getSelection())
                });

                let shortcut = (options.useCase.gen.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"),
                        async () => generateAndInsert("gen", getSelection()),
                    );
                }

                if (Object.keys(options.useCase).length > 1)
                {
                    items.push({
                        type: "separator",
                    });
                }
            }

            if (options.useCase.proofread.show ?? true)
            {
                numTopActions++

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.proofread.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD"),
                    onAction: async (_) => generateAndInsert("proofread", getSelection())
                });

                let shortcut = (options.useCase.proofread.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD"),
                        async () => generateAndInsert("proofread", getSelection()),
                    );
                }

                if (Object.keys(options.useCase).length > 2)
                {
                    items.push({
                        type: "separator",
                    });
                }
            }

            var numPresetActions = 0;

            if (options.useCase.friendly.show ?? true)
            {
                numPresetActions++

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.friendly.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY"),
                    onAction: async (_) => generateAndInsert("friendly", getSelection())
                });

                let shortcut = (options.useCase.friendly.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY"),
                        async () => generateAndInsert("friendly", getSelection()),
                    );
                }
            }

            if (options.useCase.professional.show ?? true)
            {
                numPresetActions++

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.professional.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL"),
                    onAction: async (_) => generateAndInsert("professional", getSelection())
                });

                let shortcut = (options.useCase.professional.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL"),
                        async () => generateAndInsert("professional", getSelection()),
                    );
                }
            }

            if (options.useCase.concise.show ?? true)
            {
                numPresetActions++

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.concise.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE"),
                    onAction: async (_) => generateAndInsert("concise", getSelection())
                });

                let shortcut = (options.useCase.concise.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE"),
                        async () => generateAndInsert("concise", getSelection()),
                    );
                }
            }

            if (numPresetActions > 0 && Object.keys(options.useCase).length > (numTopActions + numPresetActions))
            {
                items.push({
                    type: "separator",
                });
            }

            if (options.useCase.custom.show ?? true)
            {
                numPresetActions++

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase.custom.icon ?? "fa-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM"),
                    onAction: async (_) => showCustomAIDialog()
                });

                let shortcut = (options.useCase.custom.shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM"),
                        async () => showCustomAIDialog,
                    );
                }
            }

            if (numPresetActions > 0 && Object.keys(options.useCase).length > (numTopActions + numPresetActions))
            {
                items.push({
                    type: "separator",
                });
            }

            // User-defined actions
            Object.keys(options.useCase).forEach(actionKey =>
            {
                if (!options.useCase.hasOwnProperty(actionKey))
                {
                    return;
                }

                if (!actionKey.startsWith("customaction"))
                {
                    return;
                }

                items.push({
                    type:     "menuitem",
                    icon:     options.useCase[actionKey].icon ?? "fa-code",
                    text:     options.useCase[actionKey].label,
                    onAction: async (_) => generateAndInsert(actionKey, getSelection()),
                });

                let shortcut = (options.useCase[actionKey].shortcut ?? "").trim();

                if (shortcut)
                {
                    editor.addShortcut(
                        shortcut,
                        options.useCase[actionKey].label,
                        async () => generateAndInsert(actionKey, getSelection()),
                    );
                }
            })

            if (items.length === 0)
            {
                return;
            }

            editor.ui.registry.addMenuButton("aitiny", {
                icon:    "aitiny-rainbow",
                tooltip: "AI Rewrite",
                fetch:   (callback) =>
                         {
                             callback(items);
                         }
            })
        };

        /**
         * Registers keyboard shortcuts for the editor.
         *
         * @since  1.0.0
         */
        const registerKeyboardShortcuts = () =>
        {
            editor.addShortcut(
                "ctrl+shift+13",
                Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"),
                () => generateAndInsert("gen", getSelection(), true),
            );
            editor.addShortcut(
                "ctrl+alt+13",
                Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"),
                () => showCustomAIDialog(),
            );
        }

        // Initialisation
        registerFontAwesome(editor);
        registerIcons(editor);
        addAIRewriteButton();
        registerKeyboardShortcuts();
    }
);
