/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

window.tinymce.PluginManager.add(
    "aitiny",
    editor =>
    {
        /**
         * Cleans and processes a given piece of text.
         *
         * This function performs the following operations on the input text:
         * 1. Converts Markdown-formatted text to HTML using a Markdown parser.
         * 2. Removes specified stop tokens that signify the end of sentences or content from the text.
         * 3. Attempts to unwrap the body of HTML content for cleaner text formatting.
         *
         * @param {string} text - The input text to be cleaned and processed.
         * @returns {string} The cleaned and processed text, with Markdown converted, stop tokens removed, and body unwrapped if applicable.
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
         * Registers a set of Font Awesome icons to the specified editor instance.
         *
         * @param  {Object} editor - The instance of the editor to register the Font Awesome icons with.
         * @since  1.0.0
         */
        const registerFontAwesome = editor =>
        {
            const fontAwesomeIcons = [
                "laptop-code",
                "pen-nib",
                "check",
                "face-grin",
                "user-tie",
                "down-left-and-up-right-to-center",
                "keyboard",
            ];

            // noinspection CssNoGenericFontName
            fontAwesomeIcons.forEach(
                icon => editor.ui.registry.addIcon(
                    "fa-" + icon,
                    `<span class="fas fa-${icon}" aria-hidden="true" style="font-family: Font Awesome\\ 6 Free"></span>`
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
        const getResponsePromise = async (useCase, prompt) =>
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
                        method:  "POST",
                        headers: {
                            "Content-Type": "application/json"
                        },
                        cache:   "no-cache",
                        body:    formData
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
                case "openai":
                case "custom":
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

                    return await fetch(
                        options.endpoint + "chat/completions",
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

                // ERROR. Unknown AI service type.
                default:
                    editor.notificationManager.open({
                        text: sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE"), options.service),
                        type: "error"
                    });
                    break;
            }
        }

        /**
         * Asynchronously processes and retrieves an AI-generated response based on the given use case and prompt.
         *
         * The function supports both streaming and one-shot responses, depending on the configuration provided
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
        const getResponse = async (useCase, prompt) =>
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
                    throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT"));
                }

                // --- STREAMING RESPONSE ---
                if (isStreaming)
                {
                    const response      = await getResponsePromise(useCase, prompt);
                    const reader        = response.body?.pipeThrough(new TextDecoderStream()).getReader();
                    let abortSignal     = false;
                    let responseLiteral = "";

                    if (!reader)
                    {
                        return;
                    }

                    const modal = new window.plgSystemAitiny.Modal({
                        showPrompt:       false,
                        showContent:      false,
                        showResponse:     true,
                        stopCallback:     () =>
                                          {
                                              abortSignal = true;
                                          },
                        responseCallback: insertText => replaceSelectionInEditorWith(insertText),
                    });

                    // eslint-disable-next-line no-constant-condition
                    while (true)
                    {
                        if (abortSignal)
                        {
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
                                abortSignal = true;

                                return;
                            }

                            const json = JSON.parse(actualMessage);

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

                    modal.setResponse(responseLiteral, true, false);
                }
                // --- ONE-SHOT RESPONSE ---
                else
                {
                    const response = await getResponsePromise(useCase, prompt);

                    // Check the HTTP status
                    if (!response.ok)
                    {
                        // “Network error. HTTP 500: Some error description, blah blah.”
                        throw new Error(
                            sprintf(
                                Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, response.statusText));
                    }

                    let insertText = "";

                    switch (options.service.toLowerCase())
                    {
                        case "openai":
                        case "custom":
                            // TODO We need different handling for streaming results…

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

                    replaceSelectionInEditorWith(insertText);
                }
            }
            catch (error)
            {
                editor.notificationManager.open({
                    text: Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message,
                    type: "error"
                });
            }
            finally
            {
                editor.setProgressState(false);
            }
        }

        /**
         * Adds a custom menu button to the TinyMCE editor for AI-based actions.
         *
         * @since  1.0.0
         */
        const addAIRewriteButton = () =>
        {
            const useCases = {
                "gen":          "fa-laptop-code",
                "proofread":    "",
                "friendly":     "",
                "professional": "",
                "concise":      "",
            }
            var items      = [
                {
                    type:     "menuitem",
                    icon:     "fa-laptop-code",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"),
                    onAction: async (_) => getResponse("gen", getSelection())
                },
                {
                    type: "separator",
                },
                {
                    type:     "menuitem",
                    icon:     "fa-check",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD"),
                    onAction: async (_) => getResponse("proofread", getSelection())
                },
                {
                    type: "separator",
                },
                {
                    type:     "menuitem",
                    icon:     "fa-face-grin",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY"),
                    onAction: async (_) => getResponse("friendly", getSelection())
                },
                {
                    type:     "menuitem",
                    icon:     "fa-user-tie",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL"),
                    onAction: async (_) => getResponse("professional", getSelection())
                },
                {
                    type:     "menuitem",
                    icon:     "fa-down-left-and-up-right-to-center",
                    text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE"),
                    onAction: async (_) => getResponse("concise", getSelection())
                },
                {
                    type: "menuitem",
                    icon: "fa-keyboard",
                    text: Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM"),
                    // TODO
                    onAction: async (_) =>
                              {
                                  alert("TO-DO: Custom AI; not yet implemented.");
                              }
                },
            ];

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
                () => getResponse("gen", getSelection(), true),
            );
        }

        // Initialisation
        registerFontAwesome(editor);
        registerIcons(editor);
        addAIRewriteButton();
        registerKeyboardShortcuts();
    }
);
