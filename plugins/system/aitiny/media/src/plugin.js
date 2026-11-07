/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyModal} from "./modal";
import {AITinyImageModal} from "./imagemodal";
import {AITinySessionStorage} from "./session_storage.js";
import {registerFontAwesome, registerIcons} from "./icons.js";
import {AITinyAPI} from "./api.js";
import {registerImageAltContextMenu} from "./alt.js";
import {registerImageEditContextMenu} from "./edit.js";
import {AITinyImageAPI} from "./imageapi";

const AITinyPlugin = (editor) =>
{
    /**
     * Displays an editor error notification and logs the error to the browser's console.
     *
     * @param {string}  reportedError  The error to report
     * @since 2.0.0
     */
    const reportError = reportedError =>
    {
        const errorMessage = Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + reportedError;

        console.error(errorMessage);

        editor.notificationManager.open({
            text: errorMessage,
            type: "error"
        });
    }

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
            selectedContent = editor.getContent();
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
            editor.setContent(text);
            return;
        }

        editor.selection.setContent(text);
    }
    /**
     * Asynchronously processes and retrieves an AI-generated response based on the given use case and prompt.
     *
     * ARCHITECTURE REMINDER:
     * - Presets: generateAndInsert --> fetchFromBackend --> process[Non]StreamingResponse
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
    const generateAndInsert            = async (useCase, prompt) =>
    {
        const options = Joomla.getOptions("plg_system_aitiny");
        let modal;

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

            const storage       = new AITinySessionStorage();
            const isCustomAction = useCase.startsWith("customaction");
            const attachmentsConfig = isCustomAction && (options.attachments?.mimeTypes?.length > 0)
                ? {
                    enabled:   true,
                    maxFiles:  options.attachments.maxFiles,
                    maxBytes:  options.attachments.maxBytes,
                    mimeTypes: options.attachments.mimeTypes,
                }
                : null;

            // Should this action include the extension-specific information on the page? Set in the plugin options.

            const includeExtras = options.useCase?.[useCase]?.includeExtras === true;


            const sendCallback  = async (additionalPrompt, context, tone, files) =>
            {
                // Save the prompt to browser storage
                storage.set("plg_system_aitiny.prompt", additionalPrompt);

                // Filter the context
                context = Array.isArray(context) ? context : [];
                context = context.filter(item =>
                    typeof item === "object"
                    && item !== null
                    && ["user", "assistant"].includes(item.role)
                    && typeof item.message === "string"
                    && item.message.length > 0
                );

                modal.open()
                modal.showResponse()

                try
                {
                    await api.generate(
                        useCase,
                        selectedContent ? [additionalPrompt, selectedContent] : additionalPrompt,
                        context,
                        tone ?? "",
                        files ?? [],
                        includeExtras,
                    );
                }
                catch (error)
                {
                    reportError(error.message)

                    if (modal ?? null)
                    {
                        modal.close();
                    }
                }
            };

            modal = new AITinyModal({
                autoOpen:         false,
                showPrompt:       false,
                showContent:      true,
                showResponse:     true,
                showRetry:        true,
                showConverse:     true,
                content:          selectedContent,
                stopCallback:     () => api.abort(),
                sendCallback:     sendCallback,
                responseCallback: insertText => replaceSelectionInEditorWith(insertText),
                attachments:      attachmentsConfig,
            });

            const api = new AITinyAPI(options, {
                nonStreamingResponse: insertText =>
                                      {
                                          modal.open()
                                          modal.showResponse()
                                          modal.setResponse(insertText, true, false)
                                      },
                streamingResponse:    insertText =>
                                      {
                                          modal.open()
                                          modal.showResponse()
                                          modal.setResponse(insertText, true, true)
                                      },
                finishedStreaming:    insertText => modal.setResponse(insertText, true, false),
                notices:              notices =>
                                      {
                                          modal.open()
                                          modal.showResponse()
                                          modal.setNotices(notices)
                                      },
            })

            await api.generate(useCase, prompt, [], "", [], includeExtras);
        }
        catch (error)
        {
            reportError(error.message)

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
     * Generates an image based on the provided prompt and inserts it into the editor.
     *
     * @async
     * @param  {string}  prompt - The textual description or input used to generate the image.
     * @since  2.0.0
     */
    const generateAndInsertImage = async (prompt) =>
    {
        const options = Joomla.getOptions("plg_system_aitiny");
        const storage = new AITinySessionStorage();

        let modal;

        try
        {
            const style       = storage.get("plg_system_aitiny.image_style", options?.image?.style);
            const size        = storage.get("plg_system_aitiny.image_size", options?.image?.size);
            const aspectRatio = storage.get("plg_system_aitiny.aspectRatio", options?.image?.aspectratio);

            modal = new AITinyImageModal({
                autoOpen:         true,
                prompt:           prompt,
                style:            style,
                size:             size,
                aspectRatio:      aspectRatio,
                img2img:          options?.image?.img2img === true,
                stopCallback:     () => imageAPI.abort(),
                responseCallback: (imageUrl, imageMediaUri, imageAttribs, imageMediaFieldUri) => replaceSelectionInEditorWith(
                    `<img src="${imageUrl}" loading="lazy" data-path="${imageMediaUri}"${
                        Object.entries(imageAttribs ?? {})
                              .map(([key, value]) => ` ${key}="${value}"`)
                              .join("")
                    }>`,
                ),
                sendCallback:     async (prompt, style, size, aspectRatio, referenceImage) =>
                                  {
                                      storage.set("plg_system_aitiny.image_style", style)
                                      storage.set("plg_system_aitiny.image_size", size)
                                      storage.set("plg_system_aitiny.aspectRatio", aspectRatio)

                                      try
                                      {
                                          await imageAPI.generateImage(prompt, style, size, aspectRatio, referenceImage)
                                      }
                                      catch (error)
                                      {
                                          reportError(error.message)

                                          if (modal ?? null)
                                          {
                                              modal.close();
                                          }
                                      }
                                  },
                promptGenSendCallback: async (article) =>
                                       {
                                           try
                                           {
                                               await textAPI.generateImagePrompt(article)
                                           }
                                           catch (error)
                                           {
                                               reportError(error.message)

                                               if (modal ?? null)
                                               {
                                                   modal.close();
                                               }
                                           }
                                       },
                errorHandler:     error =>
                                  {
                                      reportError(error.message)

                                      if (modal ?? null)
                                      {
                                          modal.close();
                                      }
                                  }
            });

            const textAPI = new AITinyAPI(options, {
                nonStreamingResponse: suggestedPrompt =>
                                      {
                                          modal.open()
                                          modal.setAndShowPrompt(suggestedPrompt)
                                      },
            })

            const imageAPI = new AITinyImageAPI(options, {
                responseCallback: (data) =>
                                  {
                                      modal.open()
                                      modal.setResponse(data[0]?.url ?? "", data[0]?.media ?? "", data[0]?.attribs ?? {}, data[0]?.mediaFieldUri ?? null)
                                  },
            })
        }
        catch (error)
        {
            reportError(error.message)

            if (modal ?? null)
            {
                modal.close();
            }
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
        let modal;

        try
        {
            let selectedContent = getSelection();
            const options       = Joomla.getOptions("plg_system_aitiny");
            const storage       = new AITinySessionStorage();
            const prompt        = storage.get("plg_system_aitiny.prompt", null);
            const attachmentsConfig = (options.attachments?.mimeTypes?.length > 0)
                ? {
                    enabled:   true,
                    maxFiles:  options.attachments.maxFiles,
                    maxBytes:  options.attachments.maxBytes,
                    mimeTypes: options.attachments.mimeTypes,
                }
                : null;
            const sendCallback  = async (prompt, context, tone, files, includeExtras) =>
            {
                // Save the prompt to browser storage
                storage.set("plg_system_aitiny.prompt", prompt);

                // Filter the context
                context = Array.isArray(context) ? context : [];
                context = context.filter(item =>
                    typeof item === "object"
                    && item !== null
                    && ["user", "assistant"].includes(item.role)
                    && typeof item.message === "string"
                    && item.message.length > 0
                );

                modal.open()
                modal.showResponse()

                try
                {
                    await api.generate(
                        "custom",
                        selectedContent ? [prompt, selectedContent] : prompt,
                        context,
                        tone ?? "",
                        files ?? [],
                        includeExtras === true,
                    );
                }
                catch (error)
                {
                    reportError(error.message)

                    if (modal ?? null)
                    {
                        modal.close();
                    }
                }
            };
            const api           = new AITinyAPI(options, {
                nonStreamingResponse: text => modal.setResponse(text, true, false),
                streamingResponse:    text => modal.setResponse(text, true, true),
                finishedStreaming:    text => modal.setResponse(text, true, false),
                notices:              notices => modal.setNotices(notices),
            })
            modal               = new AITinyModal({
                showPrompt:       true,
                prompt:           prompt,
                content:          selectedContent,
                showContent:      !!selectedContent,
                showResponse:     false,
                showExtrasOption: AITinyAPI.hasExtras(),
                stopCallback:     () => api.abort(),
                sendCallback:     sendCallback,
                responseCallback: insertText => replaceSelectionInEditorWith(insertText),
                attachments:      attachmentsConfig,
            })
        }
        catch (error)
        {
            reportError(error.message)

            if (modal ?? null)
            {
                modal.close();
            }
        }
    }

    /**
     * Adds an AITiny preset action.
     *
     * @param {Array} items - The array of menu items to which the preset action will be added.
     * @param {string} useCase - The use case identifier for which the preset action is applicable.
     * @param {string|null} langKey - Optional. The language key for the label text. If null, defaults to the label
     *     from options.
     * @param {function|null} presetAction - Optional. The action function to be executed when the menu item is
     *     selected. If null, defaults to a function that generates and inserts content based on the use case.
     *
     * @returns {boolean} Returns true if the preset action was successfully added, otherwise false.
     */
    const addPresetAction = (items, useCase, langKey = null, presetAction = null) =>
    {
        const options     = Joomla.getOptions("plg_system_aitiny");
        const caseOptions = options.useCase[useCase];

        if (typeof caseOptions === "undefined" || !(caseOptions.show ?? true))
        {
            return false;
        }

        if (!presetAction)
        {
            presetAction = async (_) => generateAndInsert(useCase, getSelection());
        }

        const textLabel = (langKey === null) ? caseOptions.label : Joomla.Text._(langKey);

        items.push({
            type:     "menuitem",
            icon:     caseOptions.icon ?? "fa-code",
            text:     textLabel,
            onAction: presetAction
        });

        let shortcut = (caseOptions.shortcut ?? "").trim();

        if (shortcut)
        {
            editor.addShortcut(shortcut, Joomla.Text._(langKey), presetAction);
        }

        return true;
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

        const numUseCasesListed = Object.keys(options.useCase).length;

        if (addPresetAction(items, "gen", "PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"))
        {
            numTopActions++;

            if (numUseCasesListed > numTopActions)
            {
                items.push({type: "separator"});
            }
        }

        if (addPresetAction(items, "proofread", "PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD"))
        {
            if (numUseCasesListed > numTopActions)
            {
                items.push({type: "separator"});
            }
        }

        var numPresetActions = 0;

        numPresetActions += addPresetAction(items, "friendly", "PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY") ? 1 : 0;
        numPresetActions += addPresetAction(items, "professional", "PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL") ? 1 : 0;
        numPresetActions += addPresetAction(items, "concise", "PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE") ? 1 : 0;

        if (numPresetActions > 0 && numUseCasesListed > (numTopActions + numPresetActions))
        {
            items.push({type: "separator"});
        }

        numPresetActions +=
            addPresetAction(
                items, "custom", "PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM",
                async (_) => showCustomAIDialog()
            ) ? 1 : 0;

        if (numPresetActions > 0 && numUseCasesListed > (numTopActions + numPresetActions))
        {
            items.push({type: "separator"});
        }

        // User-defined actions
        Object.keys(options.useCase).forEach(actionKey =>
        {
            if (!options.useCase.hasOwnProperty(actionKey) || !actionKey.startsWith("customaction"))
            {
                return;
            }

            addPresetAction(items, actionKey);
        })

        // Generate image
        if (options.image.show)
        {
            if (items.length !== 0)
            {
                items.push({type: "separator"});
            }

            items.push({
                type:     "menuitem",
                icon:     options.image.icon,
                text:     Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_IMAGE"),
                onAction: () => generateAndInsertImage(getSelection())
            });

            let shortcut = (options.image.shortcut ?? "").trim();

            if (shortcut)
            {
                editor.addShortcut(
                    shortcut, Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_IMAGE"),
                    () => generateAndInsertImage(getSelection())
                );
            }
        }

        // Plugin edit button
        if (options.edit_plugin_url ?? null)
        {
            if (items.length !== 0)
            {
                items.push({type: "separator"});
            }

            items.push({
                type:     "menuitem",
                icon:     "fa-plug",
                text:     Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_EDIT_PLUGIN"),
                onAction: () =>
                          {
                              window.open(options.edit_plugin_url, "_blank");
                          }
            });
        }

        editor.ui.registry.addMenuButton("aitiny", {
            icon:    "aitiny-rainbow",
            tooltip: "AITiny",
            fetch:   callback => callback(items)
        })
    };

    // Initialisation
    registerFontAwesome(editor);
    registerIcons(editor);
    registerImageAltContextMenu(editor);
    registerImageEditContextMenu(editor);
    addAIRewriteButton();
}
export default AITinyPlugin