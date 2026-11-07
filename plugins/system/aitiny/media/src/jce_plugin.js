/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyModal} from "./modal";
import {AITinyImageModal} from "./imagemodal";
import {AITinyAPI} from "./api";
import {AITinyImageAPI} from "./imageapi";
import {AITinySessionStorage} from "./session_storage";
import {registerFontAwesome} from "./icons.js";
import {registerImageAltContextMenu} from "./alt.js";
import {registerImageEditContextMenu} from "./edit.js";

/**
 * For documentation:
 *
 * - https://github.com/widgetfactory/jce-custom/blob/master/plugins/jce/editor-custom/editor_plugin.js
 * -
 * https://web.archive.org/web/20091201004136/http://tinymce.moxiecode.com/js/tinymce/docs/api/index.html#class_tinymce.html
 */
export class AITinyJCEPlugin
{
    #editor;

    #items;

    constructor(editor)
    {
        this.#editor = editor;
    }

    init(editor, url)
    {
        this.#editor = editor;
        registerFontAwesome(this.#editor, "jce");
        this.#addAIRewriteButton();
        registerImageAltContextMenu(editor, "jce");
        registerImageEditContextMenu(editor, "jce");
    }

    createControl(name, controlManager)
    {
        if (name !== "aitiny_generate")
        {
            return null;
        }

        if (this.#items.length < 1)
        {
            return null;
        }

        const systemPaths = Joomla.getOptions("system.paths");
        const control     = controlManager.createSplitButton(
            "aitiny_generate",
            {
                title: "AITiny",
                image: `${systemPaths.rootFull}media/plg_system_aitiny/icon/logo_rainbow.svg`,
            }
        )

        control.onRenderMenu.add((control, menu) =>
        {
            this.#items.forEach((item) =>
            {
                menu.add(item);
            });
        });

        this.#editor.onRemove.add(() => control.destroy())

        return control;
    }

    /**
     * Displays an editor error notification and logs the error to the browser's console.
     *
     * @param {string}  reportedError  The error to report
     * @since 2.0.0
     */
    #reportError(reportedError)
    {
        const errorMessage = Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + reportedError;

        console.error(errorMessage);

        Joomla.renderMessages({
            error: [errorMessage]
        });
    }

    /**
     * Adds a custom menu button to the JCE editor for AI-based actions.
     *
     * @since  1.0.0
     */
    #addAIRewriteButton()
    {
        const options     = Joomla.getOptions("plg_system_aitiny");
        var numTopActions = 0;

        this.#items = [];

        if (typeof (options.useCase ?? null) !== "object")
        {
            options.useCase = {};
        }

        const numUseCasesListed = Object.keys(options.useCase).length;

        if (this.#addPresetAction(this.#items, "gen", "PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE"))
        {
            numTopActions++;

            if (numUseCasesListed > numTopActions)
            {
                this.#items.push({type: "menuitem", separator: "after"});
            }
        }

        if (this.#addPresetAction(this.#items, "proofread", "PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD"))
        {
            if (numUseCasesListed > numTopActions)
            {
                this.#items.push({type: "menuitem", separator: "after"});
            }
        }

        var numPresetActions = 0;

        numPresetActions +=
            this.#addPresetAction(this.#items, "friendly", "PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY") ? 1 : 0;
        numPresetActions +=
            this.#addPresetAction(this.#items, "professional", "PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL") ? 1 : 0;
        numPresetActions +=
            this.#addPresetAction(this.#items, "concise", "PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE") ? 1 : 0;

        if (numPresetActions > 0 && numUseCasesListed > (numTopActions + numPresetActions))
        {
            this.#items.push({type: "menuitem", separator: "after"});
        }

        numPresetActions +=
            this.#addPresetAction(
                this.#items, "custom", "PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM",
                async (_) => this.#showCustomAIDialog()
            ) ? 1 : 0;

        if (numPresetActions > 0 && numUseCasesListed > (numTopActions + numPresetActions))
        {
            this.#items.push({type: "menuitem", separator: "after"});
        }

        // User-defined actions
        Object.keys(options.useCase).forEach(actionKey =>
        {
            if (!options.useCase.hasOwnProperty(actionKey) || !actionKey.startsWith("customaction"))
            {
                return;
            }

            this.#addPresetAction(this.#items, actionKey);
        })

        // Generate image
        if (options.image.show)
        {
            if (this.#items.length !== 0)
            {
                this.#items.push({type: "menuitem", separator: "after"});
            }

            this.#items.push({
                title:   Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_IMAGE"),
                icon:    options.image.icon,
                onclick: () => this.#generateAndInsertImage(this.#getSelection())
            });

            let shortcut = (options.image.shortcut ?? "").trim();

            this.#addShortcutKey(
                shortcut,
                Joomla.Text._("PLG_SYSTEM_AITINY_FE_BTN_AI_IMAGE"),
                () => generateAndInsertImage(this.#getSelection())
            )
        }

        // Plugin edit button
        if (options.edit_plugin_url ?? null)
        {
            if (this.#items.length !== 0)
            {
                this.#items.push({type: "menuitem", separator: "after"});
            }

            this.#items.push({
                title:   Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_EDIT_PLUGIN"),
                icon:    "fa-plug",
                onclick: () =>
                         {
                             window.open(options.edit_plugin_url, "_blank");
                         }

            });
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
    #addPresetAction(items, useCase, langKey = null, presetAction = null)
    {
        const options     = Joomla.getOptions("plg_system_aitiny");
        const caseOptions = options.useCase[useCase];

        if (typeof caseOptions === "undefined" || !(caseOptions.show ?? true))
        {
            return false;
        }

        if (!presetAction)
        {
            presetAction = async (_) => this.#generateAndInsert(useCase, this.#getSelection());
        }

        const textLabel = (langKey === null) ? caseOptions.label : Joomla.Text._(langKey);

        items.push({
            //id:      this.#editor.dom.uniqueId(),
            title:   textLabel,
            icon:    caseOptions.icon ?? "fa-code",
            onclick: presetAction
        });

        let shortcut = (caseOptions.shortcut ?? "").trim();

        this.#addShortcutKey(shortcut, textLabel, presetAction);

        return true;
    }

    /**
     * Adds a shortcut key to the JDE editor with a given description and callback function.
     *
     * Converts certain key codes to their corresponding key names to ensure compatibility.
     *
     * @param {string} shortcut - The keyboard shortcut to bind, e.g., "Ctrl+S" or "Alt+13".
     * @param {string} description - A short description or label for the shortcut's functionality.
     * @param {Function} callback - The function to execute when the shortcut key is triggered.
     * @return {void} - Does not return a value.
     *
     * @since  2.0.0
     */
    #addShortcutKey(shortcut, description, callback)
    {
        if (!shortcut)
        {
            return;
        }

        // Convert two-digit keycodes to key names since TinyMCE 3 works like that.
        if (shortcut.match(/\+\d{2,3}$/))
        {
            const matches = shortcut.match(/\+(\d{2,3})$/);
            const keyCode = parseInt(matches[1]);
            const keyMap  = {
                13:  "ENTER",
                27:  "ESCAPE",
                32:  "SPACE",
                37:  "LEFT",
                38:  "UP",
                39:  "RIGHT",
                40:  "DOWN",
                46:  "DELETE",
                19:  "PAUSE",
                20:  "CAPSLOCK",
                33:  "PAGEUP",
                34:  "PAGEDOWN",
                35:  "END",
                36:  "HOME",
                45:  "INSERT",
                96:  "NUM0",
                97:  "NUM1",
                98:  "NUM2",
                99:  "NUM3",
                100: "NUM4",
                101: "NUM5",
                102: "NUM6",
                103: "NUM7",
                104: "NUM8",
                105: "NUM9"
            };

            if (keyMap[keyCode])
            {
                shortcut = shortcut.slice(0, -matches[1].length) + keyMap[keyCode];
            }
        }

        this.#editor.addShortcut(shortcut.toLowerCase(), description, function ()
        {
            console.log("AITiny custom shortcut triggered: " + shortcut.toLowerCase());
            callback();
        });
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
    async #generateAndInsert(useCase, prompt)
    {
        const options = Joomla.getOptions("plg_system_aitiny");
        let modal;

        try
        {
            this.#editor.setProgressState(true);

            // Make sure we have a selection
            let selectedContent = this.#getSelection();

            if (!selectedContent)
            {
                // “You must select some text, or put the cursor inside some text, to get an AI response.”
                // noinspection ExceptionCaughtLocallyJS
                throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT"));
            }

            const storage = new AITinySessionStorage();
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


            const sendCallback = async (additionalPrompt, context, tone, files) =>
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
                    this.#reportError(error.message)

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
                responseCallback: insertText => this.#replaceSelectionInEditorWith(insertText),
                sendCallback:     sendCallback,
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
            this.#reportError(error.message)

            if (modal ?? null)
            {
                modal.close();
            }
        }
        finally
        {
            this.#editor.setProgressState(false);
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
    #showCustomAIDialog()
    {
        let modal;

        try
        {
            let selectedContent = this.#getSelection();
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
                    this.#reportError(error.message)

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
                responseCallback: insertText => this.#replaceSelectionInEditorWith(insertText),
                attachments:      attachmentsConfig,
            })
        }
        catch (error)
        {
            this.#reportError(error.message)

            if (modal ?? null)
            {
                modal.close();
            }
        }
    }

    /**
     * Generates an image based on the provided prompt and inserts it into the editor.
     *
     * @async
     * @param  {string}  prompt - The textual description or input used to generate the image.
     * @since  2.0.0
     */
    #generateAndInsertImage(prompt)
    {
        const options = Joomla.getOptions("plg_system_aitiny");
        let modal;

        try
        {
            modal = new AITinyImageModal({
                autoOpen:              true,
                prompt:                prompt,
                img2img:               options?.image?.img2img === true,
                stopCallback:          () => imageAPI.abort(),
                responseCallback:      (imageUrl, imageMediaUri, imageAttribs, imageMediaFieldUri) => this.#replaceSelectionInEditorWith(
                    `<img src="${imageUrl}" loading="lazy" data-path="${imageMediaUri}"${
                        Object.entries(imageAttribs ?? {})
                              .map(([key, value]) => ` ${key}="${value}"`)
                              .join("")
                    }>`,
                ),
                sendCallback:          async (prompt, style, size, aspectRatio, referenceImage) =>
                                       {
                                           try
                                           {
                                               await imageAPI.generateImage(
                                                   prompt, style, size, aspectRatio, referenceImage
                                               )
                                           }
                                           catch (error)
                                           {
                                               this.#reportError(error.message)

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
                                               this.#reportError(error.message)

                                               if (modal ?? null)
                                               {
                                                   modal.close();
                                               }
                                           }
                                       },
                errorHandler:          error =>
                                       {
                                           this.#reportError(error.message)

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
                                      modal.setResponse(
                                          data[0]?.url ?? "", data[0]?.media ?? "", data[0]?.attribs ?? {},
                                          data[0]?.mediaFieldUri ?? null
                                      )
                                  },
            })
        }
        catch (error)
        {
            this.#reportError(error.message)

            if (modal ?? null)
            {
                modal.close();
            }
        }
    }

    #getSelection()
    {
        let selectedContent = this.#editor.selection.getContent();

        if (!selectedContent)
        {
            selectedContent = this.#editor.getContent();
        }

        return selectedContent;
    }

    /**
     * Replaces the current selection in the editor with the provided text.
     *
     * @param  {string} text - The text to replace the current selection in the editor.
     * @since  1.0.0
     */
    #replaceSelectionInEditorWith(text)
    {
        if (!this.#editor.selection.getContent())
        {
            this.#editor.setContent(text);
            return;
        }

        this.#editor.selection.setContent(text);
    }
}