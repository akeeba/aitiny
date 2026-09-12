/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {cleanText} from "./cleanText";

/**
 * A class representing the modal dialogue for ALT attribute generation.
 *
 * @since  1.0.0
 */
export class AITinyModalAlt
{
    /**
     * Indicates whether the modal is currently open or active.
     *
     * @type  {boolean}
     * @since 1.0.0
     */
    #isOpen = false;

    /**
     * Indicates whether to open the modal immediately upon object instantiation.
     *
     * @type  {boolean}
     * @since 1.0.0
     */
    #autoOpen = true;

    /**
     * Represents the URI of the source image.
     *
     * Initially, the value is set to null, indicating that no source image has been specified.
     * Ensure to assign a valid URI string before utilizing it further in image-related operations.
     *
     * @type  {string|null}
     * @since 1.0.0
     */
    #sourceImageURI = null;

    /**
     * The generated ALT attribute.
     *
     * @type  {string}
     * @since 1.0.0
     */
    #altAttribute = "";

    /**
     * The reasoning for generating the ALT attribute.
     *
     * @type  {string}
     * @since 1.0.0
     */
    #reasoning = "";

    /**
     * A callback function to accept the generated / edited ALT attribute.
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
     * A callback function to run when the "Retry" button is pressed.
     *
     * @type {Function|null}
     */
    #retryCallback = null;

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
     * @since    1.0.0
     */
    constructor(config)
    {
        // Set the modal configuration.
        if (typeof config === "object")
        {
            this.#autoOpen         = config.autoOpen ?? true;
            this.#sourceImageURI   = config.sourceImageURI ?? '';
            this.#altAttribute     = config.altAttribute ?? '';
            this.#reasoning        = config.reasoning ?? '';
            this.#responseCallback = config.responseCallback ?? null;
            this.#stopCallback     = config.stopCallback ?? null;
            this.#retryCallback    = config.retryCallback ?? null;
        }

        // Make sure the callbacks are functions.
        this.#responseCallback = typeof this.#responseCallback === "function" ? this.#responseCallback : null;
        this.#stopCallback     = typeof this.#stopCallback === "function" ? this.#stopCallback : null;
        this.#retryCallback    = typeof this.#retryCallback === "function" ? this.#retryCallback : null;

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

        this.resetDisplay();
    }

    resetDisplay()
    {
        // region Element references
        // -- Modal container
        const elModalContainer = document.getElementById("plg_system_aitiny_altmodal");
        // -- Header
        const btnClose         = document.getElementById("plg_system_aitiny_altmodal_close");
        // -- Source image
        const elSourceImage    = document.getElementById("plg_system_aitiny_altmodal_sourceimage");
        // -- Wait
        const elWait           = document.getElementById("plg_system_aitiny_altmodal_wait");
        const btnStop          = document.getElementById("plg_system_aitiny_alt_stop");
        // -- Results
        const elResults          = document.getElementById("plg_system_aitiny_altmodal_results");
        const elAlt = document.getElementById("plg_system_aitiny_altmodal_results_alt");
        const elReasoning = document.getElementById("plg_system_aitiny_altmodal_results_reasoning");
        const btnAccept        = document.getElementById("plg_system_aitiny_alt_accept");
        const btnRetry         = document.getElementById("plg_system_aitiny_alt_retry");
        // endregion

        // region Wire events
        btnClose.addEventListener("click", this.close.bind(this));
        btnStop.addEventListener("click", this.onStop.bind(this));
        btnAccept.addEventListener("click", this.onUseAlt.bind(this));
        btnRetry.addEventListener("click", this.onRetry.bind(this));
        // endregion

        // region Show / hide buttons based on event handler existence
        btnStop.style.display   = typeof this.#stopCallback === "function" ? "" : "none";
        btnAccept.style.display = typeof this.#responseCallback === "function" ? "" : "none";
        btnRetry.style.display  = typeof this.#retryCallback === "function" ? "" : "none";
        // endregion

        // region Modal configuration
        elSourceImage.src = this.#sourceImageURI;
        elWait.style.display = "";
        elResults.style.display = "none";
        elAlt.value = this.#altAttribute;
        // Use innerText (not innerHTML) so the AI-supplied reasoning is rendered
        // as text. innerText treats the value as plain text and never parses it
        // as HTML, which prevents a hostile or compromised AI service from
        // injecting script tags through the reason field.
        elReasoning.innerText = this.#reasoning;

        if (this.#altAttribute !== "" || this.#reasoning !== "")
        {
            elWait.style.display = "none";
            elResults.style.display = "";
        }
        // endregion

        // Show the modal
        elModalContainer.style.display = "flex";

        // Register the ESC key handler
        this.#setupEscClose();

        // region Focus elements
        btnClose.focus();

        if (this.#altAttribute !== "" || this.#reasoning !== "")
        {
            elAlt.focus();
        }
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

        const elModalContainer = document.getElementById("plg_system_aitiny_altmodal");
        const btnClose         = document.getElementById("plg_system_aitiny_altmodal_close");
        const btnStop          = document.getElementById("plg_system_aitiny_alt_stop");
        const btnAccept        = document.getElementById("plg_system_aitiny_alt_accept");
        const btnRetry         = document.getElementById("plg_system_aitiny_alt_retry");

        // Hide the modal
        elModalContainer.style.display = "none";

        // This weird trick reconstructs the element in the DOM, removing all of its event handlers.
        btnClose.outerHTML  = btnClose.outerHTML;
        btnStop.outerHTML   = btnStop.outerHTML;
        btnAccept.outerHTML = btnAccept.outerHTML;
        btnRetry.outerHTML  = btnRetry.outerHTML;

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
     * Set the ALT and reasoning from the object returned by the AI service.
     *
     * @param  {object}  responseObject
     * @since  1.0.0
     */
    setResponse(responseObject)
    {
        this.#altAttribute = responseObject.alt;
        this.#reasoning    = responseObject.reason;

        const elWait      = document.getElementById("plg_system_aitiny_altmodal_wait");
        const elResults   = document.getElementById("plg_system_aitiny_altmodal_results");
        const elAlt       = document.getElementById("plg_system_aitiny_altmodal_results_alt");
        const elReasoning = document.getElementById("plg_system_aitiny_altmodal_results_reasoning");

        elWait.style.display    = "none";
        elResults.style.display = "";
        elAlt.value             = this.#altAttribute;
        // Use innerText (not innerHTML) so the AI-supplied reasoning is rendered
        // as text. innerText treats the value as plain text and never parses it
        // as HTML, which prevents a hostile or compromised AI service from
        // injecting script tags through the reason field.
        elReasoning.innerText   = this.#reasoning;

        elAlt.focus();
    }

    /**
     * Event handler for the "Accept" button.
     *
     * @since  1.0.0
     */
    onUseAlt()
    {
        if (this.#responseCallback)
        {
            this.#responseCallback(document.getElementById("plg_system_aitiny_altmodal_results_alt").value);
        }

        this.close();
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

        this.close();
    }

    /**
     * Event handler for the "Retry" button.
     *
     * @since   1.0.0
     */
    async onRetry()
    {
        this.#altAttribute = "";
        this.#reasoning = "";
        this.resetDisplay();

        if (this.#retryCallback)
        {
            const AsyncFunction = (async () => {}).constructor;

            if (this.#retryCallback instanceof AsyncFunction)
            {
                await this.#retryCallback();
            }
            else
            {
                this.#retryCallback();
            }
        }
    }
}