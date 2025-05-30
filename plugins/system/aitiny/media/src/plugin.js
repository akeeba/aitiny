/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyModal} from "./modal";
import {AITinySessionStorage} from "./session_storage.js";
import {registerFontAwesome, registerIcons} from "./icons.js";
import {AITinyAPI} from "./api";

export const AITinyPlugin = (editor) =>
{
    let abortFlag = false;

    let modal = null;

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

            modal = new AITinyModal({
                autoOpen:         false,
                showPrompt:       false,
                showContent:      false,
                showResponse:     true,
                stopCallback:     () => abortFlag = true,
                responseCallback: insertText => replaceSelectionInEditorWith(insertText),
            });

            const api = new AITinyAPI(options, {
                nonStreamingResponse: text => replaceSelectionInEditorWith(text),
                streamingResponse:    text => {
                    modal.open()
                    modal.showResponse()
                    modal.setResponse(text, true, true)
                },
                finishedStreaming:    text => modal.setResponse(text, true, false),
            })

            await api.generate(useCase, prompt);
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
     * Displays a dialogue allowing the user to run a custom prompt against the AI service.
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
            let selectedContent = getSelection();
            const options       = Joomla.getOptions("plg_system_aitiny");
            const storage       = new AITinySessionStorage();
            const prompt        = storage.get("plg_system_aitiny.prompt", null);
            const sendCallback  = async (prompt) =>
            {
                storage.set("plg_system_aitiny.prompt", prompt);
                const api = new AITinyAPI(options, {
                    nonStreamingResponse: text => replaceSelectionInEditorWith(text),
                    streamingResponse:    text => modal.setResponse(text, true, true),
                    finishedStreaming:    text => modal.setResponse(text, true, false),
                })

                modal.open()
                modal.showResponse()

                await api.generate(
                    "custom",
                    selectedContent ? [prompt, selectedContent] : prompt
                );
            };

            modal = new AITinyModal({
                showPrompt:       true,
                prompt:           prompt,
                content:          selectedContent,
                showContent:      !!selectedContent,
                showResponse:     false,
                stopCallback:     () => abortFlag = true,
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

    // Initialisation
    registerFontAwesome(editor);
    registerIcons(editor);
    addAIRewriteButton();
}