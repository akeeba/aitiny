/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {cleanText} from "./cleanText";

export class AITinyModal
{
    autoOpen           = true;
    showPrompt         = true;
    prompt             = "";
    showContent        = false;
    content            = "";
    response           = "";
    shouldShowResponse = false;
    responseCallback   = null;
    stopCallback       = null;
    sendCallback       = null;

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
        if (typeof config === "object")
        {
            this.autoOpen           = config.autoOpen ?? true;
            this.showPrompt         = config.showPrompt ?? true;
            this.prompt             = config.prompt ?? "";
            this.showContent        = config.showContent ?? false;
            this.content            = config.content ?? "";
            this.shouldShowResponse = config.showResponse ?? false;
            this.responseCallback   = config.responseCallback ?? null;
            this.stopCallback       = config.stopCallback ?? null;
            this.sendCallback       = config.sendCallback ?? null;
        }

        if (this.autoOpen)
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
        // Wire events
        document.getElementById("plg_system_aitiny_close").addEventListener("click", this.close.bind(this));
        document.getElementById("plg_system_aitiny_accept").addEventListener("click", this.onUseResponse.bind(this));
        document.getElementById("plg_system_aitiny_stop").addEventListener("click", this.onStop.bind(this));
        document.getElementById("plg_system_aitiny_send").addEventListener("click", this.onSend.bind(this));

        // Set up the modal
        document.getElementById("plg_system_aitiny_card_prompt").style.display   = this.showPrompt ? "block" : "none";
        document.getElementById("plg_system_aitiny_prompt").value                = this.prompt;
        document.getElementById("plg_system_aitiny_prompt").disabled             = false;
        document.getElementById("plg_system_aitiny_send").style.display          = this.hasSend() ? "block" : "none";
        document.getElementById("plg_system_aitiny_card_content").style.display  = this.showContent ? "block" : "none";
        document.getElementById("plg_system_aitiny_content").innerHTML           = this.content;
        document.getElementById("plg_system_aitiny_response_card").style.display =
            this.shouldShowResponse ? "block" : "none";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";
        document.getElementById("plg_system_aitiny_stop").style.display          = "none";
        document.getElementById("plg_system_aitiny_accept").style.display        = "none";
        document.getElementById("plg_system_aitiny_response").innerHTML          = "";

        // Show the modal
        document.getElementById("plg_system_aitiny_modal").style.display = "flex";

        // Focus elements
        document.getElementById("plg_system_aitiny_close").focus();

        if (this.showPrompt)
        {
            document.getElementById("plg_system_aitiny_prompt").focus();
        }
        else if (this.shouldShowResponse)
        {
            document.getElementById("plg_system_aitiny_accept").focus();

            if (this.hasStop())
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
    close()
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
    showResponse()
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
    setResponse(newResponse, isMarkDown = false, streaming = false)
    {
        // Show / hide buttons depending on whether the content is streaming or not.
        document.getElementById("plg_system_aitiny_stop").style.display   = streaming && this.hasStop() ? "" : "none";
        document.getElementById("plg_system_aitiny_accept").style.display = streaming ? "none" : "";

        // Sometimes output is wrapped in a Markdown preformatted text block. We can remove it.
        const unwrap = (newResponse) =>
        {
            if (newResponse.startsWith("```") && newResponse.match(/^```[a-zA-Z_\-]+\n/))
            {
                newResponse = newResponse.substring(newResponse.indexOf("\n"), newResponse.length);

                if (newResponse.match(/```\n?$/))
                {
                    newResponse = newResponse.substring(0, newResponse.lastIndexOf("```"));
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
                newResponse = cleanText(newResponse)
            }
        }
        else if (isMarkDown)
        {
            newResponse = cleanText(newResponse);
        }

        this.response                                                   = newResponse;
        document.getElementById("plg_system_aitiny_response").innerHTML = this.response;
    }

    /**
     * Returns the current response text.
     *
     * @returns {string}
     * @since    1.0.0
     */
    getResponse()
    {
        return this.response;
    }

    /**
     * Event handler for the "Accept" button.
     *
     * @since  1.0.0
     */
    onUseResponse()
    {
        if (this.responseCallback)
        {
            this.responseCallback(this.response);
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
        if (this.stopCallback)
        {
            this.stopCallback();
        }

        document.getElementById("plg_system_aitiny_stop").style.display   = "none";
        document.getElementById("plg_system_aitiny_accept").style.display = "";

        if (this.hasSend())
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
    onSend()
    {
        if (!this.sendCallback)
        {
            return;
        }

        this.sendCallback(document.getElementById("plg_system_aitiny_prompt").value);

        document.getElementById("plg_system_aitiny_send").style.display = "none";
        document.getElementById("plg_system_aitiny_prompt").disabled    = true;
    }

    /**
     * Reports if we have a valid callback for the "Stop" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    hasStop()
    {
        return this.stopCallback !== null;
    }

    /**
     * Reports if we have a valid callback for the "Send" button.
     *
     * @returns {boolean}
     * @since    1.0.0
     */
    hasSend()
    {
        return this.sendCallback !== null;
    }
}