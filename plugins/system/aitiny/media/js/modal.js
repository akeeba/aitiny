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
     * Opens the modal.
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
    }

    /**
     * Closes the modal.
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
     */
    this.setResponse = (newResponse, isMarkDown = false, streaming = false) =>
    {
        // Show / hide buttons depending on whether the content is streaming or not.
        document.getElementById("plg_system_aitiny_stop").style.display   = streaming && hasStop() ? "" : "none";
        document.getElementById("plg_system_aitiny_accept").style.display = streaming ? "none" : "";

        if (streaming)
        {
            try
            {
                let myHtml  = new DOMParser().parseFromString(content, "text/html");
                newResponse = myHtml.body.innerHTML || newResponse
            }
            catch (e)
            {
                // Try to parse the streaming content as Markdown instead.
                if (isMarkDown)
                {
                    newResponse = new showdown.Converter().makeHtml(newResponse);
                }

                // In any other case, fall back to using the raw newResponse variable.
            }
        }
        else if (isMarkDown)
        {
            newResponse = new showdown.Converter().makeHtml(newResponse);
        }

        response                                                        = newResponse;
        document.getElementById("plg_system_aitiny_response").innerHTML = response;
    }

    /**
     * Returns the current response text.
     *
     * @returns {string}
     */
    this.getResponse = () =>
    {
        return response;
    }

    this.onUseResponse = () =>
    {
        if (responseCallback)
        {
            responseCallback(response);
        }

        this.close();
    }

    this.onStop = () =>
    {
        if (stopCallback)
        {
            stopCallback();
        }

        document.getElementById("plg_system_aitiny_stop").style.display   = "none";
        document.getElementById("plg_system_aitiny_accept").style.display = "";
    }

    this.onSend = () =>
    {
        if (!sendCallback)
        {
            return;
        }

        sendCallback(document.getElementById("plg_system_aitiny_prompt").value);

        document.getElementById("plg_system_aitiny_send").style.display = "none";
    }

    const hasStop = () =>
    {
        return stopCallback !== null;
    }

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