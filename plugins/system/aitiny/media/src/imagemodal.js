/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * A class representing a modal dialog for interacting with an AI image generation service.
 *
 * @since 2.0.0
 */
export class AITinyImageModal
{
    /**
     * Indicates whether the modal is currently open or active.
     *
     * @type {boolean}
     */
    #isOpen = false;

    /**
     * Optional reference image for image-to-image editing.
     *
     * @type {string|null}
     */
    #referenceImage = null;

    /**
     * Whether the image service can edit images (image-to-image). Enables the "Edit" button after a result.
     *
     * @type {boolean}
     */
    #img2img = false;

    /**
     * Indicates whether to open the modal immediately upon object instantiation.
     *
     * @type {boolean}
     */
    #autoOpen = true;

    /**
     * A string variable that holds the current AI image generation prompt.
     *
     * @type {string}
     */
    #prompt = "";

    /**
     * A string variable that holds the current AI image style.
     *
     * @type {string}
     */
    #style;

    /**
     * A string variable that holds the current AI image size (small, medium, large).
     *
     * @type {string}
     */
    #size;

    /**
     * A string variable that holds the current AI image aspect ratio.
     *
     * @type {string}
     */
    #aspectratio;

    /**
     * Represents the URL of the generated image which has been saved through Joomla.
     *
     * @type {string}
     */
    #imageUrl = "";

    /**
     * Represents the Joomla Media Manager URI of the generated image which has been saved through Joomla.
     *
     * @type {string}
     */
    #imageMediaUri = "";

    /**
     * Additional attributes for responsive images (returned from the backend).
     *
     * @type {object|null}
     */
    #imageAttribs = null;

    /**
     * The special image URL to put into Joomla's Media fields.
     *
     * These special image URLs include a specially formatted media URI as the URL fragment.
     *
     * @type {string|null}
     */
    #imageMediaFieldUri = null;

    /**
     * A callback function to handle the generated image response.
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
     * An async callback function to run when the "Send" button is pressed.
     *
     * @type {Function|null}
     */
    #sendCallback = null;

    /**
     * An async callback function to run when the "Generate Prompt" button is pressed.
     *
     * @type {Function|null}
     */
    #promptGenSendCallback = null;

    /**
     * A callback function to run when an error is raised by sendCallback.
     *
     * @type {Function|null}
     */
    #errorHandler = null;

    /**
     * A reference to the key-down event handler used to close the modal with ESC.
     *
     * @type {Function|null}
     */
    #onKeyDownHandler = null;

    /**
     * Constructor.
     *
     * Note: This is a separate method solely for my sanity.
     *
     * @param {Object} config
     * @since    2.0.0
     */
    constructor(config)
    {
        // Set the modal configuration.
        if (typeof config === "object")
        {
            this.#autoOpen              = config.autoOpen ?? true;
            this.#referenceImage        = config.referenceImage ?? null;
            this.#img2img               = config.img2img === true;

            const storagePrefix         = this.#referenceImage ? 'plg_system_aitiny_image_edit_' : 'plg_system_aitiny_image_gen_';

            this.#prompt                = config.prompt ?? localStorage.getItem(storagePrefix + 'prompt') ?? "";
            this.#style                 = config.style ?? localStorage.getItem(storagePrefix + 'style') ?? "";
            this.#size                  = config.size ?? "";
            this.#aspectratio           = config.aspectRatio ?? localStorage.getItem(storagePrefix + 'aspect') ?? "";
            this.#responseCallback      = config.responseCallback ?? null;
            this.#stopCallback          = config.stopCallback ?? null;
            this.#sendCallback          = config.sendCallback ?? null;
            this.#errorHandler          = config.errorHandler ?? null;
            this.#promptGenSendCallback = config.promptGenSendCallback ?? null;
        }

        // Make sure the callbacks are functions.
        this.#responseCallback      = typeof this.#responseCallback === "function" ? this.#responseCallback : null;
        this.#stopCallback          = typeof this.#stopCallback === "function" ? this.#stopCallback : null;
        this.#sendCallback          = typeof this.#sendCallback === "function" ? this.#sendCallback : null;
        this.#promptGenSendCallback =
            typeof this.#promptGenSendCallback === "function" ? this.#promptGenSendCallback : null;

        // Open the modal if autoOpen is true.
        if (this.#autoOpen)
        {
            this.open();
        }
    }

    /**
     * Displays the modal dialog.
     *
     * @since  2.0.0
     */
    open()
    {
        // Only try to open if the modal isn't already open.
        if (this.#isOpen)
        {
            return;
        }

        this.#isOpen = true;

        // region Element references
        // -- Modal container
        const elModalContainer   = document.getElementById("plg_system_aitiny_imagemodal");
        // -- Header
        const elTitle            = document.getElementById("plg_system_aitiny_imagemodal_title");
        const btnClose           = document.getElementById("plg_system_aitiny_imagemodal_close");
        // -- Prompt area
        const elPromptContainer  = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt           = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle            = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize             = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio      = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        // -- Prompt area buttons
        const btnGenPrompt       = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend            = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry           = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept          = document.getElementById("plg_system_aitiny_imagemodal_accept");
        const btnEdit            = document.getElementById("plg_system_aitiny_imagemodal_edit");
        // -- Image container
        const elImageContainer   = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const elImage            = document.getElementById("plg_system_aitiny_imagemodal_image");
        const elImageLink        = document.getElementById("plg_system_aitiny_altmodal_opentab");
        // -- Loading container
        const elLoadingContainer = document.getElementById("plg_system_aitiny_imagemodal_wait");
        const btnStop            = document.getElementById("plg_system_aitiny_imagemodal_stop");
        // endregion

        // region Wire events
        btnClose.addEventListener("click", this.close.bind(this));
        btnGenPrompt.addEventListener("click", this.onGeneratePrompt.bind(this));
        btnSend.addEventListener("click", this.onSend.bind(this));
        btnRetry.addEventListener("click", this.onRetry.bind(this));
        btnAccept.addEventListener("click", this.onUseResponse.bind(this));
        btnStop.addEventListener("click", this.onStop.bind(this));
        btnEdit?.addEventListener("click", this.onEdit.bind(this));
        // endregion

        // region Modal configuration
        // -- Header
        if (elTitle)
        {
            elTitle.innerText = Joomla.Text._(this.#referenceImage ? "PLG_SYSTEM_AITINY_IMAGEEDITMODAL_TITLE" : "PLG_SYSTEM_AITINY_IMAGEMODAL_TITLE");
        }
        // -- Prompt area
        elPromptContainer.style.flexGrow = 1;
        elPrompt.value                   = this.#prompt;
        elPrompt.disabled                = false;
        if (elStyle)
        {
            elStyle.disabled = false;
            elStyle.value    = this.#style ?? "";
        }
        if (elSize)
        {
            elSize.disabled = false;
            elSize.value    = this.#size ?? "";
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = false;
            elAspectRatio.value    = this.#aspectratio ?? "";
        }
        btnSend.style.display            = this.hasSend() ? "block" : "none";
        btnSend.disabled                 = false;
        btnGenPrompt.style.display       = "block";
        btnGenPrompt.disabled            = false;
        btnRetry.style.display           = "none";
        btnAccept.style.display          = "none";
        if (btnEdit)
        {
            btnEdit.style.display = "none";
        }
        // -- Loading container
        elLoadingContainer.style.display = "none";
        // -- Image container
        if (this.#referenceImage && this.#referenceImage.startsWith("data:"))
        {
            elImageContainer.style.display = "block";
            elImage.src                    = this.#referenceImage;
            elImageLink.href               = "#";
        }
        else
        {
            elImageContainer.style.display = "none";
            elImage.src                    = "";
            elImageLink.href               = "#";
        }
        // endregion

        // Show the modal
        elModalContainer.style.display = "flex";

        // Register the ESC key handler
        this.#setupEscClose();

        // region Focus elements
        if (typeof this.#prompt === "string" && this.#prompt !== "")
        {
            elPrompt.value = this.#prompt;
        }

        elPrompt.focus();
        // endregion
    }

    /**
     * Hides the modal dialog.
     *
     * @since   2.0.0
     */
    close()
    {
        if (!this.#isOpen)
        {
            return;
        }

        // region Element references
        // -- Modal container
        const elModalContainer = document.getElementById("plg_system_aitiny_imagemodal");
        // -- Header
        const btnClose         = document.getElementById("plg_system_aitiny_imagemodal_close");
        // -- Prompt area buttons
        const btnGenPrompt     = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend          = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry         = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept        = document.getElementById("plg_system_aitiny_imagemodal_accept");
        const btnEdit          = document.getElementById("plg_system_aitiny_imagemodal_edit");
        // -- Loading container
        const btnStop          = document.getElementById("plg_system_aitiny_imagemodal_stop");
        // endregion

        // Hide the modal
        elModalContainer.style.display = "none";

        // This weird trick reconstructs the element in the DOM, removing all of its event handlers.
        btnClose.outerHTML     = btnClose.outerHTML;
        btnGenPrompt.outerHTML = btnGenPrompt.outerHTML;
        btnSend.outerHTML      = btnSend.outerHTML;
        btnRetry.outerHTML     = btnRetry.outerHTML;
        btnAccept.outerHTML    = btnAccept.outerHTML;
        btnStop.outerHTML      = btnStop.outerHTML;

        if (btnEdit)
        {
            btnEdit.outerHTML = btnEdit.outerHTML;
        }

        // Remove the ESC key handler
        if (this.#onKeyDownHandler)
        {
            document.removeEventListener("keydown", this.#onKeyDownHandler);

            this.#onKeyDownHandler = null;
        }

        // Mark the modal closed.
        this.#isOpen = false;
    }

    /**
     * Registers a one-off key-down listener that closes the modal when the user presses the ESC key.
     *
     * The listener is removed automatically in close() and re-added every time open() is called.
     *
     * @since 2.0.0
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
     * @since  2.0.0
     */
    showResponse()
    {
        const elPromptContainer  = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt           = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle            = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize             = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio      = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const elLoadingContainer = document.getElementById("plg_system_aitiny_imagemodal_wait");
        const elImageContainer   = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const elImage            = document.getElementById("plg_system_aitiny_imagemodal_image");
        const elImageLink        = document.getElementById("plg_system_aitiny_altmodal_opentab");
        const btnStop            = document.getElementById("plg_system_aitiny_imagemodal_stop");
        const btnGenPrompt       = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend            = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry           = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept          = document.getElementById("plg_system_aitiny_imagemodal_accept");

        elPromptContainer.style.flexGrow = 0;
        elPrompt.disabled                = true;
        if (elStyle)
        {
            elStyle.disabled = true;
        }
        if (elSize)
        {
            elSize.disabled = true;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = true;
        }
        elLoadingContainer.style.display = "none";
        elImageContainer.style.display   = "block";
        elImage.src                      = this.#imageUrl;
        elImageLink.href                 = this.#imageUrl;
        btnGenPrompt.style.display       = "none";
        btnGenPrompt.disabled            = false;
        btnSend.style.display            = "none";
        btnSend.disabled                 = false;
        btnStop.style.display            = "none";
        btnRetry.style.display           = "";
        btnAccept.style.display          = "";
        this.#showEditButton(this.#canEdit());
    }

    /**
     * Sets the generated image to be displayed in the modal.
     *
     * @param {String} url - The image URL to be displayed.
     * @param {String} mediaUri - The media URI of the image to be displayed.
     * @param {object} attribs - Additional attributes for responsive images.
     * @param {string} mediaFieldUri - The special URI used in Joomla's Media fields.
     *
     * @returns {void}
     * @since   2.0.0
     */
    setResponse(url, mediaUri, attribs, mediaFieldUri)
    {
        this.#imageUrl           = url;
        this.#imageMediaUri      = mediaUri;
        this.#imageAttribs       = attribs;
        this.#imageMediaFieldUri = mediaFieldUri;

        this.showResponse();
    }

    /**
     * Sets a new prompt and resets the interface to the state where it accepts a prompt.
     *
     * @param {string} prompt - The new prompt to use
     *
     * @returns {void}
     * @since   2.0.0
     */
    setAndShowPrompt(prompt)
    {
        const elPromptContainer  = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt           = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle            = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize             = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio      = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const elLoadingContainer = document.getElementById("plg_system_aitiny_imagemodal_wait");
        const elImageContainer   = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const btnStop            = document.getElementById("plg_system_aitiny_imagemodal_stop");
        const btnGenPrompt       = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend            = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry           = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept          = document.getElementById("plg_system_aitiny_imagemodal_accept");

        this.#prompt                     = prompt;
        elPromptContainer.style.flexGrow = 1;
        elPrompt.disabled                = false;
        elPrompt.value                   = this.#prompt;
        if (elStyle)
        {
            elStyle.disabled = false;
        }
        if (elSize)
        {
            elSize.disabled = false;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = false;
        }
        elLoadingContainer.style.display = "none";
        elImageContainer.style.display   = "none";
        btnGenPrompt.style.display       = "";
        btnGenPrompt.disabled            = false;
        btnSend.style.display            = "";
        btnSend.disabled                 = false;
        btnStop.style.display            = "none";
        btnRetry.style.display           = "none";
        btnAccept.style.display          = "none";
        this.#showEditButton(false);
    }

    /**
     * Returns the current generated image URL.
     *
     * @returns {string}
     * @since    2.0.0
     */
    getImageUrl()
    {
        return this.#imageUrl;
    }

    /**
     * Returns the current generated image media URI.
     *
     * @returns {string}
     * @since    2.0.0
     */
    getImageMediaUri()
    {
        return this.#imageMediaUri;
    }

    /**
     * Event handler for the "Accept" button.
     *
     * @since  2.0.0
     */
    onUseResponse()
    {
        if (this.#responseCallback)
        {
            this.#responseCallback(this.#imageUrl, this.#imageMediaUri, this.#imageAttribs, this.#imageMediaFieldUri);
        }

        this.close();
    }

    /**
     * Event handler for the "Stop" button.
     *
     * @since  2.0.0
     */
    onStop()
    {
        if (this.#stopCallback)
        {
            this.#stopCallback();
        }

        const elPromptContainer  = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt           = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle            = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize             = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio      = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const elLoadingContainer = document.getElementById("plg_system_aitiny_imagemodal_wait");
        const elImageContainer   = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const btnGenPrompt       = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend            = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry           = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept          = document.getElementById("plg_system_aitiny_imagemodal_accept");

        elPromptContainer.style.flexGrow = 1;
        elPrompt.disabled                = false;
        if (elSize)
        {
            elSize.disabled = false;
        }
        if (elStyle)
        {
            elStyle.disabled = false;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = false;
        }
        elLoadingContainer.style.display = "none";
        elImageContainer.style.display   = "none";
        btnGenPrompt.style.display       = "";
        btnGenPrompt.disabled            = false;
        btnSend.style.display            = "";
        btnSend.disabled                 = false;
        btnRetry.style.display           = "none";
        btnAccept.style.display          = "none";
        this.#showEditButton(false);
    }

    /**
     * Event handler for the "Send" button.
     *
     * @since   2.0.0
     */
    onSend()
    {
        if (!this.#sendCallback)
        {
            return;
        }

        const elPromptContainer  = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt           = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle            = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize             = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio      = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const elLoadingContainer = document.getElementById("plg_system_aitiny_imagemodal_wait");
        const elImageContainer   = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const btnGenPrompt       = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend            = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnStop            = document.getElementById("plg_system_aitiny_imagemodal_stop");
        const btnRetry           = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept          = document.getElementById("plg_system_aitiny_imagemodal_accept");
        const prompt             = document.getElementById("plg_system_aitiny_imagemodal_prompt").value;
        const style              = document.getElementById("plg_system_aitiny_imagemodal_style")?.value ?? "";
        const size               = document.getElementById("plg_system_aitiny_imagemodal_size")?.value ?? "";
        const aspectRatio        = document.getElementById("plg_system_aitiny_imagemodal_aspectratio")?.value ?? "";

        // Save values to localStorage
        const storagePrefix = this.#referenceImage ? 'plg_system_aitiny_image_edit_' : 'plg_system_aitiny_image_gen_';
        localStorage.setItem(storagePrefix + 'prompt', prompt);
        localStorage.setItem(storagePrefix + 'style', style);
        localStorage.setItem(storagePrefix + 'aspect', aspectRatio);

        // Reconfigure the interface
        elPromptContainer.style.flexGrow = 0;
        elPrompt.disabled                = true;
        if (elSize)
        {
            elSize.disabled = true;
        }
        if (elStyle)
        {
            elStyle.disabled = true;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = true;
        }
        elLoadingContainer.style.display = "block";
        elImageContainer.style.display   = "none";
        btnGenPrompt.disabled            = true;
        btnSend.disabled                 = true;
        btnStop.style.display            = "";
        btnRetry.style.display           = "none";
        btnAccept.style.display          = "none";
        this.#showEditButton(false);

        // Send the prompt and history
        this.#sendCallback(prompt, style, size, aspectRatio, this.#referenceImage)
            .catch(error =>
            {
                if (!this.#errorHandler)
                {
                    return;
                }

                this.#errorHandler(error)
            });
    }

    /**
     * Event handler for the "Generate Prompt" button.
     *
     * @since   2.0.0
     */
    onGeneratePrompt()
    {
        if (!this.#promptGenSendCallback)
        {
            return;
        }

        const elPromptContainer = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt          = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle           = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize            = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio     = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const btnGenPrompt      = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend           = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry          = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept         = document.getElementById("plg_system_aitiny_imagemodal_accept");
        const article           = document.getElementById("plg_system_aitiny_imagemodal_prompt").value;
        const style             = document.getElementById("plg_system_aitiny_imagemodal_style")?.value ?? "";

        // Reconfigure the interface
        elPromptContainer.style.flexGrow = 0;
        elPrompt.disabled                = true;
        if (elSize)
        {
            elSize.disabled = true;
        }
        if (elStyle)
        {
            elStyle.disabled = true;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = true;
        }
        btnGenPrompt.disabled   = true;
        btnSend.disabled        = true;
        btnRetry.style.display  = "none";
        btnAccept.style.display = "none";
        this.#showEditButton(false);

        // Send the prompt and history
        this.#promptGenSendCallback(article)
            .catch(error =>
            {
                if (!this.#errorHandler)
                {
                    return;
                }

                this.#errorHandler(error)
            });
    }

    onRetry()
    {
        const elPrompt          = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle           = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize            = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio     = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const btnGenPrompt      = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend           = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry          = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept         = document.getElementById("plg_system_aitiny_imagemodal_accept");
        const elImageContainer  = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const elPromptContainer = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");

        elImageContainer.style.display   = "none";
        elPromptContainer.style.flexGrow = 1;
        elPrompt.disabled                = false;
        if (elSize)
        {
            elSize.disabled = false;
        }
        if (elStyle)
        {
            elStyle.disabled = false;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = false;
        }
        btnGenPrompt.style.display = "";
        btnGenPrompt.disabled      = false;
        btnSend.style.display      = "";
        btnSend.disabled           = false;
        btnRetry.style.display     = "none";
        btnAccept.style.display    = "none";
        this.#showEditButton(false);
    }

    /**
     * Event handler for the "Edit" button.
     *
     * Keeps the generated image as the reference image of an image-to-image request (sent as its Media field URI,
     * i.e. as `reference_image_path`), and empties the prompt so the user can describe the changes they want.
     *
     * @since  2.2.0
     */
    onEdit()
    {
        if (!this.#canEdit())
        {
            return;
        }

        const elTitle           = document.getElementById("plg_system_aitiny_imagemodal_title");
        const elPromptContainer = document.getElementById("plg_system_aitiny_imagemodal_prompt_container");
        const elPrompt          = document.getElementById("plg_system_aitiny_imagemodal_prompt");
        const elStyle           = document.getElementById("plg_system_aitiny_imagemodal_style");
        const elSize            = document.getElementById("plg_system_aitiny_imagemodal_size");
        const elAspectRatio     = document.getElementById("plg_system_aitiny_imagemodal_aspectratio");
        const elImageContainer  = document.getElementById("plg_system_aitiny_imagemodal_image_container");
        const elImage           = document.getElementById("plg_system_aitiny_imagemodal_image");
        const elImageLink       = document.getElementById("plg_system_aitiny_altmodal_opentab");
        const btnGenPrompt      = document.getElementById("plg_system_aitiny_imagemodal_makeprompt");
        const btnSend           = document.getElementById("plg_system_aitiny_imagemodal_send");
        const btnRetry          = document.getElementById("plg_system_aitiny_imagemodal_retry");
        const btnAccept         = document.getElementById("plg_system_aitiny_imagemodal_accept");

        // The Media field URI resolves to the saved file; a plain URL works as a fallback.
        this.#referenceImage = this.#imageMediaFieldUri || this.#imageUrl;
        this.#prompt         = "";

        if (elTitle)
        {
            elTitle.innerText = Joomla.Text._("PLG_SYSTEM_AITINY_IMAGEEDITMODAL_TITLE");
        }

        // Show the image being edited as the reference image.
        elImageContainer.style.display   = "block";
        elImage.src                      = this.#imageUrl;
        elImageLink.href                 = this.#imageUrl;
        elPromptContainer.style.flexGrow = 1;
        elPrompt.disabled                = false;
        elPrompt.value                   = "";
        if (elSize)
        {
            elSize.disabled = false;
        }
        if (elStyle)
        {
            elStyle.disabled = false;
        }
        if (elAspectRatio)
        {
            elAspectRatio.disabled = false;
        }
        // A prompt written from the article is not an edit instruction.
        btnGenPrompt.style.display = "none";
        btnSend.style.display      = "";
        btnSend.disabled           = false;
        btnRetry.style.display     = "none";
        btnAccept.style.display    = "none";
        this.#showEditButton(false);

        elPrompt.focus();
    }

    /**
     * Can the current result be edited with an image-to-image request?
     *
     * @returns {boolean}
     * @since   2.2.0
     */
    #canEdit()
    {
        return this.#img2img && this.hasSend() && !!(this.#imageMediaFieldUri || this.#imageUrl);
    }

    /**
     * Shows or hides the "Edit" button, if the modal has one.
     *
     * @param {boolean} show
     * @since 2.2.0
     */
    #showEditButton(show)
    {
        const btnEdit = document.getElementById("plg_system_aitiny_imagemodal_edit");

        if (btnEdit)
        {
            btnEdit.style.display = show ? "" : "none";
        }
    }

    /**
     * Reports if we have a valid callback for the "Stop" button.
     *
     * @returns {boolean}
     * @since    2.0.0
     */
    hasStop()
    {
        return this.#stopCallback !== null;
    }

    /**
     * Reports if we have a valid callback for the "Send" button.
     *
     * @returns {boolean}
     * @since    2.0.0
     */
    hasSend()
    {
        return this.#sendCallback !== null;
    }
}