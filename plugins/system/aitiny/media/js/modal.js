/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

window.plgSystemAitiny ??= {};
window.plgSystemAitiny.Modal = function (config)
{
    let autoOpen         = true;
    let showPrompt       = true;
    let prompt           = "";
    let showContent      = false;
    let content          = "";
    let response         = "";
    let showResponse     = false;
    let responseCallback = null;
    let stopCallback     = null;
    let sendCallback     = null;

    /**
     * Displays the modal dialog.
     *
     * @since  1.0.0
     */
    this.open = () =>
    {
        // Wire events
        document.getElementById("plg_system_aitiny_close").addEventListener("click", this.close);
        document.getElementById("plg_system_aitiny_accept").addEventListener("click", this.onUseResponse);
        document.getElementById("plg_system_aitiny_stop").addEventListener("click", this.onStop);
        document.getElementById("plg_system_aitiny_send").addEventListener("click", this.onSend);

        // Set up the modal
        document.getElementById("plg_system_aitiny_card_prompt").style.display   = showPrompt ? "block" : "none";
        document.getElementById("plg_system_aitiny_prompt").value                = prompt;
        document.getElementById("plg_system_aitiny_prompt").disabled             = false;
        document.getElementById("plg_system_aitiny_send").style.display          = hasSend() ? "block" : "none";
        document.getElementById("plg_system_aitiny_card_content").style.display  = showContent ? "block" : "none";
        document.getElementById("plg_system_aitiny_content").innerHTML           = content;
        document.getElementById("plg_system_aitiny_response_card").style.display = showResponse ? "block" : "none";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";
        document.getElementById("plg_system_aitiny_stop").style.display          = "none";
        document.getElementById("plg_system_aitiny_accept").style.display        = "none";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";

        // Show the modal
        document.getElementById("plg_system_aitiny_modal").style.display = "flex";

        // Focus elements
        document.getElementById("plg_system_aitiny_close").focus();

        if (showPrompt)
        {
            document.getElementById("plg_system_aitiny_prompt").focus();
        }
        else if (showResponse)
        {
            document.getElementById("plg_system_aitiny_accept").focus();

            if (hasStop())
            {
                document.getElementById("plg_system_aitiny_stop").focus();
            }
        }
    }

    /**
     * Hides the modal dialog.
     *
     * @since   1.0.0
     */
    this.close = () =>
    {
        // Hide the modal
        document.getElementById("plg_system_aitiny_modal").style.display = "none";

        // Unwire events
        document.getElementById("plg_system_aitiny_close").removeEventListener("click", this.close);
        document.getElementById("plg_system_aitiny_accept").removeEventListener("click", this.onUseResponse);
        document.getElementById("plg_system_aitiny_stop").removeEventListener("click", this.onStop);
        document.getElementById("plg_system_aitiny_send").removeEventListener("click", this.onSend);
    }

    /**
     * Shows the response area.
     *
     * @since  1.0.0
     */
    this.showResponse = () =>
    {
        document.getElementById("plg_system_aitiny_response_card").style.display = "";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";
        document.getElementById("plg_system_aitiny_stop").style.display          = "none";
        document.getElementById("plg_system_aitiny_accept").style.display        = "none";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";
    }

    /**
     * Sets the response displayed in the modal.
     *
     * Streaming content is parsed as HTML, and its normalised body is displayed to the user. This prevents the layout
     * from breaking due to dangling tags during the streaming of HTML responses. If the streaming content is not HTML,
     * the results may be unpredictable.
     *
     * @param {String} newResponse - The response content to be set.
     * @param {Boolean} isMarkDown - Whether the content could possibly be in Markdown format.
     * @param {Boolean} streaming - Whether the content comes from a streaming response.
     *
     * @returns {void}
     * @since   1.0.0
     */
    this.setResponse = (newResponse, isMarkDown = false, streaming = false) =>
    {
        // Show / hide buttons depending on whether the content is streaming or not.
        document.getElementById("plg_system_aitiny_stop").style.display   = streaming && hasStop() ? "" : "none";
        document.getElementById("plg_system_aitiny_accept").style.display = streaming ? "none" : "";

        // Sometimes output is wrapped in a Markdown preformatted text block. We can remove it.
        const unwrap = (newResponse) => {
            if (newResponse.startsWith('```') && newResponse.match(/^```[a-zA-Z_\-]+\n/))
            {
                newResponse = newResponse.substring(newResponse.indexOf('\n'), newResponse.length);

                if (newResponse.match(/```\n?$/))
                {
                    newResponse = newResponse.substring(0, newResponse.lastIndexOf('```'));
                }
            }

            return newResponse;
        };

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
                newResponse = new showdown.Converter().makeHtml(unwrap(newResponse));
            }
        }
        else if (isMarkDown)
        {
            newResponse = new showdown.Converter().makeHtml(unwrap(newResponse));
        }

        response                                                        = newResponse;
        document.getElementById("plg_system_aitiny_response").innerHTML = response;
    }

    /**
     * Returns the current response text.
     *
     * @returns {string}
     * @since    1.0.0
     */
    this.getResponse = () =>
    {
        return response;
    }

    /**
     * Event handler for the "Accept" button.
     *
     * @since  1.0.0
     */
    this.onUseResponse = () =>
    {
        if (responseCallback)
        {
            responseCallback(response);
        }

        this.close();
    }

    /**
     * Event handler for the "Stop" button.
     *
     * @since  1.0.0
     */
    this.onStop = () =>
    {
        if (stopCallback)
        {
            stopCallback();
        }

        document.getElementById("plg_system_aitiny_stop").style.display   = "none";
        document.getElementById("plg_system_aitiny_accept").style.display = "";

        if (hasSend())
        {
            document.getElementById("plg_system_aitiny_send").style.display = "";
            document.getElementById("plg_system_aitiny_prompt").disabled    = false;
        }
    }

    /**
     * Event handler for the "Send" button.
     *
     * @since   1.0.0
     */
    this.onSend = () =>
    {
        if (!sendCallback)
        {
            return;
        }

        sendCallback(document.getElementById("plg_system_aitiny_prompt").value);

        document.getElementById("plg_system_aitiny_send").style.display = "none";
        document.getElementById("plg_system_aitiny_prompt").disabled    = true;
    }

    /**
     * Reports if we have a valid callback for the "Stop" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    const hasStop = () =>
    {
        return stopCallback !== null;
    }

    /**
     * Reports if we have a valid callback for the "Send" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    const hasSend = () =>
    {
        return sendCallback !== null;
    }

    /**
     * Constructor.
     *
     * Note: This is a separate method solely for my sanity.
     *
     * @param {Object} config
     * @since    1.0.0
     */
    const constructor = (config) =>
    {
        if (typeof config === "object")
        {
            autoOpen         = config.autoOpen ?? true;
            showPrompt       = config.showPrompt ?? true;
            prompt           = config.prompt ?? "";
            showContent      = config.showContent ?? false;
            content          = config.content ?? "";
            showResponse     = config.showResponse ?? false;
            responseCallback = config.responseCallback ?? null;
            stopCallback     = config.stopCallback ?? null;
            sendCallback     = config.sendCallback ?? null;
        }

        if (autoOpen)
        {
            this.open();
        }

    }

    constructor(config);
}