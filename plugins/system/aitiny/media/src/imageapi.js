/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {sprintf} from "sprintf-js";
import {cleanText} from "./cleanText";

export class AITinyImageAPI
{
    /**
     * Indicates whether the generative AI operation should be aborted.
     *
     * @type  {boolean}
     */
    #abortFlag = false;

    /**
     * Optional function to call upon receiving a non-streaming response from the AI service.
     *
     * @type {Function|null}
     */
    #responseCallback = null;

    /**
     * The AITiny Joomla plugin configuration options.
     *
     * @type {Object|null}
     */
    #options = null;

    /**
     * The AbortController for the Fetch API.
     *
     * @param {AbortController}
     */
    #controller

    constructor(options = null, callbacks = null)
    {
        // Set the options. If none are provided, use the default options.
        this.#options = options ?? Joomla.getOptions("plg_system_aitiny");

        // Make sure the callbacks are specified in an object.
        if (typeof callbacks !== "object")
        {
            callbacks = {};
        }

        // Set the callbacks
        this.#responseCallback = callbacks?.responseCallback ?? null;

        // Normalize the callbacks
        this.#responseCallback =
            typeof this.#responseCallback === "function" ? this.#responseCallback : null;

        this.#controller = new AbortController();
    }

    /**
     * Aborts the current AI service operation or process.
     *
     * @return {void}
     */
    abort()
    {
        this.#abortFlag = true;
    }

    /**
     * Generates an ALT attribute for an image.
     *
     * @param  {string}  prompt  The image generation prompt
     * @param  {string}  style  The built-in style
     * @param  {string}  size  The image size (small, medium, large)
     * @param  {string}  aspectRatio  The image aspect ration
     * @param  {string|null}  referenceImage  Optional reference image (Base64 or Media URI)
     *
     * @returns {Promise<void>}
     */
    async generateImage(prompt, style, size, aspectRatio, referenceImage = null)
    {
        const response = await this.#fetchGenImageFromBackend(prompt, style, size, aspectRatio, referenceImage);

        await this.#checkIfResponseIsOkay(response);
        await this.#processResponse(response);
    }

    /**
     * Checks if a fetch response has errors, throwing an Error exception if something's wrong.
     *
     * @param   response
     * @returns {Promise<void>}
     */
    async #checkIfResponseIsOkay(response)
    {
        if (response.ok)
        {
            return;
        }

        let errMessage = "";

        try
        {
            const messages = await response.json();

            errMessage = messages.message ?? response.statusText;
        }
        catch (e)
        {
            errMessage = response.statusText
        }

        var parsedJson = null;

        try
        {
            parsedJson = JSON.parse(errMessage);
        }
        catch (e)
        {
        }

        if (parsedJson?.error?.message)
        {
            throw new Error(
                sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, parsedJson?.error?.message));
        }

        // “Network error. HTTP 500: Some error description, blah blah.”
        throw new Error(
            sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_HTTP"), response.status, errMessage)
        );
    }

    async #fetchGenImageFromBackend(prompt, style, size, aspectRatio, referenceImage = null)
    {
        const formData = new FormData();
        formData.append("prompt", prompt);
        formData.append("style", style ?? "");
        formData.append("size", size ?? "");
        formData.append("aspect_ratio", aspectRatio ?? "");
        formData.append(Joomla.getOptions("csrf.token"), 1);

        if (referenceImage)
        {
            if (referenceImage.startsWith("data:"))
            {
                formData.append("reference_image", referenceImage);
            }
            else
            {
                formData.append("reference_image_path", referenceImage);
            }
        }

        return await fetch(
            this.#options.image.endpoint,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
                signal: this.#controller.signal,
            }
        )
    }

    /**
     * Processes the generated image response coming from the backend.
     *
     * Calls this.#responsecallback with an object {media: string, url: string}
     *
     * @async
     * @function
     * @param {Response} response - The HTTP response object containing the data from the AI service.
     * @throws {Error} Throws an error if the service specified in the options is unknown or unsupported.
     * @since 1.0.0
     */
    async #processResponse(response)
    {
        const comAjaxData = await response.json();

        if ((comAjaxData.success ?? null) === null || (comAjaxData.success && !(comAjaxData.data ?? false)))
        {
            // “The AI failed to respond.”
            throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        // An exception was reported
        if (!comAjaxData.success)
        {
            throw new Error(comAjaxData.message ?? Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
        }

        const rawData = comAjaxData.data;

        if (this.#responseCallback)
        {
            this.#responseCallback(Array.isArray(rawData) ? rawData : [rawData]);
        }
    }
}