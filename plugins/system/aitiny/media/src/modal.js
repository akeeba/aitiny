/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {cleanText} from "./cleanText";

/**
 * A class representing a modal dialog for interacting with an AI service.
 *
 * The modal can be configured to automatically open upon instantiation, display or hide various sections
 * such as the prompt and content areas, and handle user interactions like sending prompts, stopping processes,
 * and accepting responses. The response area is also customizable through callbacks that can be set during
 * configuration.
 */
export class AITinyModal
{
    /**
     * Indicates whether the modal is currently open or active.
     *
     * @type {boolean}
     */
    #isOpen = false;

    /**
     * Indicates whether to open the modal immediately upon object instantiation.
     *
     * @type {boolean}
     */
    #autoOpen = true;

    /**
     * Indicates whether to display the prompt area.
     *
     * @type {boolean}
     */
    #showPrompt = true;

    /**
     * Indicates whether to display the Tone Of Voice dropdown.
     *
     * Default: same as #showPrompt.
     *
     * @type {boolean|null}
     */
    #showToneOfVoice = null;

    /**
     * Indicates whether to display the Retry button after generating a response.
     *
     * Default: same as #showPrompt.
     *
     * @type {boolean|null}
     */
    #showRetry = null;

    /**
     * Indicates whether to display the Continue Conversation button after generating a response.
     *
     * Default: same as #showPrompt.
     *
     * @type {boolean|null}
     */
    #showConverse = null;

    /**
     * A string variable that holds the current gen AI prompt.
     *
     * @type {string}
     */
    #prompt = "";

    /**
     * Indicates whether the current content area should be displayed.
     *
     * @type {boolean}
     */
    #showContent = false;

    /**
     * Represents the current content. This will become part of the prompt to the AI service.
     *
     * @type {string}
     */
    #content = "";

    /**
     * Represents the parsed and sanitised AI service response.
     *
     * @type {string}
     */
    #response = "";

    /**
     * Indicates whether the response area should be displayed.
     *
     * @type {boolean}
     */
    #shouldShowResponse = false;

    /**
     * A callback function to handle the AI service response.
     *
     * @type {Function|null}
     */
    #responseCallback = null;

    /**
     * A callback function to run when the "Stop" button is pressed.
     *
     * @type {Function|null}
     */
    #stopCallback = null;

    /**
     * A callback function to run when the "Send" button is pressed.
     *
     * @type {Function|null}
     */
    #sendCallback = null;

    /**
     * The chat history. This is sent as context when the "Send" button is pressed.
     *
     * @type {string[]}
     */
    #history = [];

    /**
     * A reference to the key-down event handler used to close the modal with ESC.
     *
     * @type {Function|null}
     */
    #onKeyDownHandler = null;

    /**
     * The resolved modal configuration options (includes attachment settings).
     *
     * @type {Object}
     */
    #options = {};

    /**
     * Tracks the current number of attachment inputs added by the user.
     *
     * @type {number}
     */
    #attachmentCount = 0;

    /**
     * Constructor.
     *
     * Note: This is a separate method solely for my sanity.
     *
     * @param {Object} config
     * @since    1.0.0
     */
    constructor(config)
    {
        // Set the modal configuration.
        if (typeof config === "object")
        {
            this.#autoOpen           = config.autoOpen ?? true;
            this.#showPrompt         = config.showPrompt ?? true;
            this.#showToneOfVoice    = config.showToneOfVoice ?? this.#showPrompt;
            this.#showRetry          = config.showRetry ?? this.#showPrompt;
            this.#showConverse       = config.showConverse ?? this.#showPrompt;
            this.#prompt             = config.prompt ?? "";
            this.#showContent        = config.showContent ?? false;
            this.#content            = config.content ?? "";
            this.#shouldShowResponse = config.showResponse ?? false;
            this.#responseCallback   = config.responseCallback ?? null;
            this.#stopCallback       = config.stopCallback ?? null;
            this.#sendCallback       = config.sendCallback ?? null;

            // Attachment options
            this.#options = {
                showAttachments:    config.showAttachments ?? false,
                maxAttachmentBytes: config.maxAttachmentBytes ?? 0,
                maxAttachmentFiles: config.maxAttachmentFiles ?? 10,
                attachmentAccept:   config.attachmentAccept ?? '',
            };
        }

        // Make sure the callbacks are functions.
        this.#responseCallback = typeof this.#responseCallback === "function" ? this.#responseCallback : null;
        this.#stopCallback     = typeof this.#stopCallback === "function" ? this.#stopCallback : null;
        this.#sendCallback     = typeof this.#sendCallback === "function" ? this.#sendCallback : null;

        // Open the modal if autoOpen is true.
        if (this.#autoOpen)
        {
            this.open();
        }
    }

    /**
     * Displays the modal dialog.
     *
     * @since  1.0.0
     */
    open()
    {
        // Only try to open if the modal isn't already open.
        if (this.#isOpen)
        {
            return;
        }

        this.#isOpen = true;

        // Reset the history
        this.#history = [];

        // region Element references
        // -- Modal container
        const elModalContainer   = document.getElementById("plg_system_aitiny_modal");
        // -- Header
        const btnClose           = document.getElementById("plg_system_aitiny_close");
        // -- Conversation area
        const elConversationCard = document.getElementById("plg_system_aitiny_card_conversation");
        const elConversation     = document.getElementById("plg_system_aitiny_conversation");
        // -- Prompt area
        const elPromptCard       = document.getElementById("plg_system_aitiny_card_prompt");
        const elPrompt           = document.getElementById("plg_system_aitiny_prompt");
        const btnSend            = document.getElementById("plg_system_aitiny_send");
        // -- Tone of Voice area
        const elToneOfVoiceCard  = document.getElementById("plg_system_aitiny_card_tone");
        const elToneOfVoice  = document.getElementById("plg_system_aitiny_tone");
        // -- Content area
        const elContentCard      = document.getElementById("plg_system_aitiny_card_content");
        const elContent          = document.getElementById("plg_system_aitiny_content");
        // -- Response area
        const elResponseCard     = document.getElementById("plg_system_aitiny_response_card");
        const elResponse         = document.getElementById("plg_system_aitiny_response");
        const btnAccept          = document.getElementById("plg_system_aitiny_accept");
        const btnCopy            = document.getElementById("plg_system_aitiny_copy");
        const btnStop            = document.getElementById("plg_system_aitiny_stop");
        const btnRetry           = document.getElementById("plg_system_aitiny_retry");
        const btnConverse        = document.getElementById("plg_system_aitiny_converse");
        // endregion

        // region Wire events
        btnClose.addEventListener("click", this.close.bind(this));
        btnAccept.addEventListener("click", this.onUseResponse.bind(this));
        btnCopy.addEventListener("click", this.onCopy.bind(this));
        btnStop.addEventListener("click", this.onStop.bind(this));
        btnSend.addEventListener("click", this.onSend.bind(this));
        btnRetry.addEventListener("click", this.onRetry.bind(this));
        btnConverse.addEventListener("click", this.onConverse.bind(this));

        const btnAddAttachment = document.getElementById("plg_system_aitiny_add_attachment");
        if (btnAddAttachment)
        {
            btnAddAttachment.addEventListener("click", this.#onAddAttachment.bind(this));
        }
        // endregion

        // region Modal configuration
        // -- Conversation area
        elConversationCard.style.display = this.#history.length > 0 ? "block" : "none";
        elConversation.innerHTML         = "";
        // -- Prompt area
        elPromptCard.style.display       = this.#showPrompt ? "block" : "none";
        elPrompt.value                   = this.#prompt;
        elPrompt.disabled                = false;
        btnSend.style.display            = this.hasSend() ? "block" : "none";
        // -- Tone of Voice area
        elToneOfVoiceCard.style.display  = this.#showToneOfVoice ? "block" : "none";
        elToneOfVoice.disabled            = false;
        // -- Content area
        elContentCard.style.display      = this.#showContent ? "block" : "none";
        elContent.innerHTML              = this.#content;
        // -- Response area
        elResponseCard.style.display     = this.#shouldShowResponse ? "block" : "none";
        elResponse.innerHTML             = "";
        btnStop.style.display            = "none";
        btnAccept.style.display          = "none";
        btnCopy.style.display            = "none";
        btnRetry.style.display           = "none";
        btnConverse.style.display        = "none";

        this.#resetResponseBox();
        // endregion

        // region Attachments
        const elAttachments    = document.getElementById("plg_system_aitiny_attachments");
        const elAttachmentList = document.getElementById("plg_system_aitiny_attachment_list");

        if (elAttachments)
        {
            elAttachments.style.display = this.#options.showAttachments ? "block" : "none";
        }

        if (elAttachmentList)
        {
            elAttachmentList.innerHTML = "";
        }

        this.#attachmentCount = 0;
        // endregion

        // Show the modal
        elModalContainer.style.display = "flex";

        // Register the ESC key handler
        this.#setupEscClose();

        // region Focus elements
        btnClose.focus();

        if (this.#showPrompt)
        {
            elPrompt.focus();
        }
        else if (this.#shouldShowResponse)
        {
            btnAccept.focus();

            if (this.hasStop())
            {
                btnStop.focus();
            }
        }
        // endregion
    }

    /**
     * Hides the modal dialog.
     *
     * @since   1.0.0
     */
    close()
    {
        if (!this.#isOpen)
        {
            return;
        }

        // Reset the history
        this.#history = [];

        const elModalContainer = document.getElementById("plg_system_aitiny_modal");
        const btnClose         = document.getElementById("plg_system_aitiny_close");
        const btnAccept        = document.getElementById("plg_system_aitiny_accept");
        const btnCopy          = document.getElementById("plg_system_aitiny_copy");
        const btnStop          = document.getElementById("plg_system_aitiny_stop");
        const btnSend          = document.getElementById("plg_system_aitiny_send");
        const btnRetry         = document.getElementById("plg_system_aitiny_retry");
        const btnConverse      = document.getElementById("plg_system_aitiny_converse");

        // Hide the modal
        elModalContainer.style.display = "none";

        // This weird trick reconstructs the element in the DOM, removing all of its event handlers.
        btnClose.outerHTML    = btnClose.outerHTML;
        btnAccept.outerHTML   = btnAccept.outerHTML;
        btnCopy.outerHTML     = btnCopy.outerHTML;
        btnStop.outerHTML     = btnStop.outerHTML;
        btnSend.outerHTML     = btnSend.outerHTML;
        btnRetry.outerHTML    = btnRetry.outerHTML;
        btnConverse.outerHTML = btnConverse.outerHTML;

        const btnAddAttachment = document.getElementById("plg_system_aitiny_add_attachment");
        if (btnAddAttachment)
        {
            btnAddAttachment.outerHTML = btnAddAttachment.outerHTML;
        }

        const elAttachmentList = document.getElementById("plg_system_aitiny_attachment_list");
        if (elAttachmentList)
        {
            elAttachmentList.innerHTML = "";
        }

        this.#attachmentCount = 0;

        // Remove the ESC key handler
        if (this.#onKeyDownHandler)
        {
            document.removeEventListener("keydown", this.#onKeyDownHandler);

            this.#onKeyDownHandler = null;
        }

        // Mark the modal closed.
        this.#isOpen = false;
    }

    #renderHistory()
    {
        const elConversationCard = document.getElementById("plg_system_aitiny_card_conversation");
        const elConversation = document.getElementById("plg_system_aitiny_conversation");

        if (this.#history.length === 0)
        {
            elConversationCard.style.display = "none";
            elConversation.innerHTML = "";

            return;
        }

        elConversationCard.style.display = "block";
        elConversation.innerHTML = "";

        this.#history.forEach((item) => {
            const cssClass = item.role === "user"
                             ? ['border-start', 'border-4', 'border-primary', 'ms-3', 'me-1', 'mb-2', 'px-2', 'py-1', 'rounded-4', 'bg-primary-subtle']
                             : ['border-end', 'border-4', 'border-success', 'ms-5', 'me-1', 'mb-2', 'pe-2', 'ps-2', 'py-1', 'rounded-4', 'bg-success-subtle'];
            const elItem = document.createElement("div");
            cssClass.forEach((theClass) => {
                elItem.classList.add(theClass);
            })
            elItem.innerHTML = item.message;
            elConversation.appendChild(elItem);
        });
    }

    /**
     * Registers a one-off key-down listener that closes the modal when the user presses the ESC key.
     *
     * The listener is removed automatically in close() and re-added every time open() is called.
     *
     * @since 1.0.0
     * @private
     */
    #setupEscClose()
    {
        // Make sure we are not double-binding.
        if (this.#onKeyDownHandler)
        {
            document.removeEventListener("keydown", this.#onKeyDownHandler);
        }

        this.#onKeyDownHandler = (evt) =>
        {
            // Modern browsers use 'Escape', some older ones still send 'Esc'.
            if (evt.key === "Escape" || evt.key === "Esc")
            {
                evt.preventDefault();
                this.close();
            }
        };

        document.addEventListener("keydown", this.#onKeyDownHandler);
    }

    /**
     * Shows the response area.
     *
     * @since  1.0.0
     */
    showResponse()
    {
        let elResponseCard = document.getElementById("plg_system_aitiny_response_card");

        if (elResponseCard.style.display !== "none")
        {
            return;
        }

        elResponseCard.style.display = "";

        document.getElementById("plg_system_aitiny_stop").style.display     = "none";
        document.getElementById("plg_system_aitiny_accept").style.display   = "none";
        document.getElementById("plg_system_aitiny_copy").style.display     = "none";
        document.getElementById("plg_system_aitiny_retry").style.display    = "none";
        document.getElementById("plg_system_aitiny_converse").style.display = "none";

        this.#resetResponseBox();
    }

    /**
     * Sets the response displayed in the modal.
     *
     * Streaming content is parsed as HTML, and its normalised body is displayed to the user. This prevents the layout
     * from breaking due to dangling tags during the streaming of HTML responses. If the streaming content is not HTML,
     * the results may be unpredictable.
     *
     * @param {String} newResponse - The response content to be set.
     * @param {Boolean} isMarkDown - Whether the content is likely to be in Markdown format.
     * @param {Boolean} streaming - Whether the content comes from a streaming response.
     *
     * @returns {void}
     * @since   1.0.0
     */
    setResponse(newResponse, isMarkDown = false, streaming = false)
    {
        // Show / hide buttons depending on whether the content is streaming or not.
        document.getElementById("plg_system_aitiny_stop").style.display     = streaming && this.hasStop() ? "" : "none";
        document.getElementById("plg_system_aitiny_retry").style.display    =
            !streaming && this.#showRetry ? "" : "none";
        document.getElementById("plg_system_aitiny_converse").style.display =
            !streaming && this.#showConverse ? "" : "none";
        document.getElementById("plg_system_aitiny_accept").style.display   = streaming ? "none" : "";
        document.getElementById("plg_system_aitiny_copy").style.display     =
            streaming ? "none" : (this.#canUseClipboard() ? "" : "none");

        if (streaming)
        {
            try
            {
                let myHtml  = new DOMParser().parseFromString(newResponse, "text/html");
                newResponse = myHtml.body.innerHTML || newResponse
            }
            catch (e)
            {
                // We will fall back to using the raw newResponse variable.
            }

            if (isMarkDown)
            {
                newResponse = cleanText(newResponse)
            }
        }
        else if (isMarkDown)
        {
            newResponse = cleanText(newResponse);
        }

        if (this.#history.length > 0 && this.#history[this.#history.length - 1].role === "assistant")
        {
            this.#history[this.#history.length - 1].message = newResponse;
        }
        else
        {
            this.#history.push({
                "role":    "assistant",
                "message": newResponse
            });
        }

        this.#response = newResponse;

        const elResponse = document.getElementById("plg_system_aitiny_response");

        elResponse.contentDocument.body.innerHTML = this.#response;

        if (streaming)
        {
            elResponse.contentWindow.scrollTo(0, elResponse.contentDocument.body.scrollHeight);
        }

        if (this.#history.length > 0)
        {
            elResponse.scrollIntoView({
                "behavior": "smooth",
                "block":    "end",
                "inline":   "end"
            })
        }
    }

    /**
     * Returns the current response text.
     *
     * @returns {string}
     * @since    1.0.0
     */
    getResponse()
    {
        return this.#response;
    }

    /**
     * Event handler for the "Accept" button.
     *
     * @since  1.0.0
     */
    onUseResponse()
    {
        if (this.#responseCallback)
        {
            this.#responseCallback(this.#response);
        }

        this.close();
    }

    /**
     * Try to copy the generated content to the system clipboard and show a toast with the result.
     *
     * @since 1.0.0
     */
    async onCopy()
    {
        const didCopy = this.#copyAsHtml(this.#response);

        const toast = new bootstrap.Toast(
            document.getElementById(
                didCopy
                ? "plg_system_aitiny_toast_copied"
                : "plg_system_aitiny_toast_not_copied"
            )
        )

        toast.show()
    }

    /**
     * Event handler for the "Stop" button.
     *
     * @since  1.0.0
     */
    onStop()
    {
        if (this.#stopCallback)
        {
            this.#stopCallback();
        }

        document.getElementById("plg_system_aitiny_stop").style.display     = "none";
        document.getElementById("plg_system_aitiny_retry").style.display    = this.#showRetry ? "" : "none";
        document.getElementById("plg_system_aitiny_converse").style.display = this.#showConverse ? "" : "none";
        document.getElementById("plg_system_aitiny_accept").style.display   = "";
        document.getElementById("plg_system_aitiny_copy").style.display     = this.#canUseClipboard() ? "" : "none";

        if (this.hasSend())
        {
            document.getElementById("plg_system_aitiny_retry").style.display    = "none";
            document.getElementById("plg_system_aitiny_converse").style.display = "none";
            document.getElementById("plg_system_aitiny_send").style.display     = "";
            document.getElementById("plg_system_aitiny_prompt").disabled        = false;
            document.getElementById("plg_system_aitiny_tone").disabled        = false;
        }
    }

    /**
     * Event handler for the "Send" button.
     *
     * @since   1.0.0
     */
    onSend()
    {
        if (!this.#sendCallback)
        {
            return;
        }

        const elTone = document.getElementById("plg_system_aitiny_tone");
        const prompt      = document.getElementById("plg_system_aitiny_prompt").value;
        const tone = elTone.disabled ? "" : elTone.value;

        // Collect file attachments
        const attachments = [...document.querySelectorAll('#plg_system_aitiny_attachment_list input[type=file]')]
            .map(i => i.files[0])
            .filter(Boolean);

        // Send the prompt, history, tone, and attachments
        this.#sendCallback(prompt, this.#history, tone, attachments);

        // Push the user prompt to the history
        this.#history.push({
            "role":    "user",
            "message": prompt
        });
        // Push an empty assistant response to the history
        this.#history.push({
            "role":    "assistant",
            "message": ""
        });

        document.getElementById("plg_system_aitiny_send").style.display     = "none";
        document.getElementById("plg_system_aitiny_retry").style.display    = "none";
        document.getElementById("plg_system_aitiny_converse").style.display = "none";
        document.getElementById("plg_system_aitiny_prompt").disabled        = true;
        elTone.disabled        = true;

        this.#resetResponseBox();
    }

    onRetry()
    {
        this.#history = [];
        this.#renderHistory();

        document.getElementById("plg_system_aitiny_card_prompt").style.display = this.#showPrompt ? "block" : "none";

        document.getElementById("plg_system_aitiny_stop").style.display     = "none";
        document.getElementById("plg_system_aitiny_send").style.display     = "";
        document.getElementById("plg_system_aitiny_retry").style.display    = "none";
        document.getElementById("plg_system_aitiny_converse").style.display = "none";

        const elPrompt    = document.getElementById("plg_system_aitiny_prompt");
        elPrompt.disabled = false;
        elPrompt.focus();

        document.getElementById("plg_system_aitiny_tone").disabled        = false;
    }

    onConverse()
    {
        this.#renderHistory();

        document.getElementById("plg_system_aitiny_stop").style.display        = "none";
        document.getElementById("plg_system_aitiny_send").style.display        = "";
        document.getElementById("plg_system_aitiny_retry").style.display       = "none";
        document.getElementById("plg_system_aitiny_converse").style.display    = "none";
        document.getElementById("plg_system_aitiny_card_prompt").style.display = "block";

        const elPrompt    = document.getElementById("plg_system_aitiny_prompt");
        elPrompt.disabled = false;
        elPrompt.value    = "";
        elPrompt.focus();

        document.getElementById("plg_system_aitiny_tone").disabled        = false;
    }

    /**
     * Reports if we have a valid callback for the "Stop" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    hasStop()
    {
        return this.#stopCallback !== null;
    }

    /**
     * Reports if we have a valid callback for the "Send" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    hasSend()
    {
        return this.#sendCallback !== null;
    }

    /**
     * Validates the total size of all selected attachment files.
     *
     * If the total exceeds the configured limit, shows an error and disables the Send button.
     * Otherwise clears any existing attachment error and re-enables Send.
     *
     * @since 1.0.0
     * @private
     */
    #validateAttachmentSizes()
    {
        const inputs  = document.querySelectorAll('#plg_system_aitiny_attachment_list input[type=file]');
        let total     = 0;
        inputs.forEach(i => { if (i.files[0]) total += i.files[0].size; });

        const sendBtn = document.getElementById('plg_system_aitiny_send');

        if (this.#options.maxAttachmentBytes > 0 && total > this.#options.maxAttachmentBytes)
        {
            const limitFormatted = this.#formatBytes(this.#options.maxAttachmentBytes);
            this.#showAttachmentError(
                Joomla.Text.sprintf('PLG_SYSTEM_AITINY_MODAL_ATTACHMENTS_TOO_LARGE', limitFormatted)
            );

            if (sendBtn)
            {
                sendBtn.disabled = true;
            }
        }
        else
        {
            this.#clearAttachmentError();

            if (sendBtn)
            {
                sendBtn.disabled = false;
            }
        }
    }

    /**
     * Shows an error message in the attachment area.
     *
     * @param {string} message
     * @since 1.0.0
     * @private
     */
    #showAttachmentError(message)
    {
        const container = document.getElementById('plg_system_aitiny_attachments');

        if (!container)
        {
            return;
        }

        let errorEl = container.querySelector('.plg_system_aitiny_attachment_error');

        if (!errorEl)
        {
            errorEl           = document.createElement('div');
            errorEl.className = 'plg_system_aitiny_attachment_error alert alert-danger mt-1 mb-0 py-1 px-2 small';
            container.appendChild(errorEl);
        }

        errorEl.textContent = message;
    }

    /**
     * Clears the attachment error message, if any.
     *
     * @since 1.0.0
     * @private
     */
    #clearAttachmentError()
    {
        const container = document.getElementById('plg_system_aitiny_attachments');

        if (!container)
        {
            return;
        }

        const errorEl = container.querySelector('.plg_system_aitiny_attachment_error');

        if (errorEl)
        {
            errorEl.remove();
        }
    }

    /**
     * Formats a byte count as a human-readable string (e.g. "2.5 MB").
     *
     * @param {number} bytes
     * @returns {string}
     * @since 1.0.0
     * @private
     */
    #formatBytes(bytes)
    {
        if (bytes >= 1073741824)
        {
            return (bytes / 1073741824).toFixed(1) + ' GB';
        }

        if (bytes >= 1048576)
        {
            return (bytes / 1048576).toFixed(1) + ' MB';
        }

        if (bytes >= 1024)
        {
            return (bytes / 1024).toFixed(1) + ' KB';
        }

        return bytes + ' B';
    }

    /**
     * Handles the "Add Attachment" button click: creates a new file input row.
     *
     * @since 1.0.0
     * @private
     */
    #onAddAttachment()
    {
        if (this.#attachmentCount >= this.#options.maxAttachmentFiles)
        {
            this.#showAttachmentError(
                Joomla.Text.sprintf('PLG_SYSTEM_AITINY_MODAL_MAX_ATTACHMENTS_REACHED', this.#options.maxAttachmentFiles)
            );

            return;
        }

        const list      = document.getElementById('plg_system_aitiny_attachment_list');
        const wrapper   = document.createElement('div');
        wrapper.className = 'd-flex gap-1 mt-1';

        const input   = document.createElement('input');
        input.type    = 'file';
        input.accept  = this.#options.attachmentAccept;
        input.className = 'form-control form-control-sm';
        input.addEventListener('change', () => this.#validateAttachmentSizes());

        const removeBtn = document.createElement('button');
        removeBtn.type      = 'button';
        removeBtn.textContent = '×';
        removeBtn.className = 'btn btn-sm btn-outline-secondary';
        removeBtn.addEventListener('click', () =>
        {
            wrapper.remove();
            this.#attachmentCount--;
            this.#clearAttachmentError();
            this.#validateAttachmentSizes();
        });

        wrapper.append(input, removeBtn);
        list.appendChild(wrapper);
        this.#attachmentCount++;
        this.#clearAttachmentError();
    }

    #resetResponseBox()
    {
        const elResponse     = document.getElementById("plg_system_aitiny_response");
        const elResponseBody = elResponse.contentDocument.body;
        const elResponseHead = elResponse.contentDocument.head;

        elResponseBody.innerHTML = "";
        elResponseHead.innerHTML = "";

        const elBase = elResponse.contentDocument.createElement("base");
        elBase.href  = Joomla.getOptions("system.paths").rootFull;
        elResponseHead.appendChild(elBase);

        const elContentType = elResponse.contentDocument.createElement("meta");
        elContentType.setAttribute("http-equiv", "Content-Type");
        elContentType.content = "text/html; charset=utf-8";
        elResponseHead.appendChild(elContentType);

        let templateCss = null;

        try
        {
            templateCss = Joomla.getOptions("plg_editor_tinymce").tinyMCE.default.content_css ?? null;
        }
        catch (e)
        {
            // Swallow the exception.
        }

        if (templateCss)
        {
            const elEditorStyleSheet = elResponse.contentDocument.createElement("link");
            elEditorStyleSheet.setAttribute("rel", "stylesheet");
            elEditorStyleSheet.setAttribute("href", templateCss);
            elResponseHead.appendChild(elEditorStyleSheet);
        }


        elResponseBody.classList.add("mce-content-body");
        elResponseBody.ariaLabel = "AI Response Preview";
    }

    /**
     * Can we use the modern Clipboard API?
     *
     * @returns {boolean}
     * @since   1.0.0
     */
    #canUseClipboard()
    {
        return !(!navigator.clipboard
            || typeof ClipboardItem === "undefined"
            || !ClipboardItem.supports("text/html"));
    }

    /**
     * Copies the htmlContent as HTML into the clipboard.
     *
     * @param {string} htmlContent
     * @returns {Promise<boolean>}
     */
    async #copyAsHtml(htmlContent)
    {
        if (!this.#canUseClipboard())
        {
            console.warn("Clipboard access is not supported in this browser.");

            return false;
        }

        try
        {
            await navigator.clipboard.write([
                new ClipboardItem({
                    "text/html": new Blob([htmlContent], {type: "text/html"})
                })
            ]);

            return true;
        }
        catch (err)
        {
            console.error("Failed to copy to clipboard:", err);

            return false;
        }

    }
}