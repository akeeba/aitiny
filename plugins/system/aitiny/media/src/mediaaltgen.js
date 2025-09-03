/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

var JoomlaEditor = null;

try {
    const mod = await import("editor-api");
    JoomlaEditor = mod.JoomlaEditor;
} catch (err) {
    //console.warn("editor-api not available:", err);
    JoomlaEditor = null; // or fallback implementation
}

//import {JoomlaEditor} from "editor-api";
import {imgToBase64} from "./img2base64";
import {AITinyModalAlt} from "./altmodal";
import {AITinyAPI} from "./api";
import DOMPurify from 'dompurify';

/**
 * Asynchronous event handler for generating and applying an alt attribute for an image field.
 *
 * This function is triggered by a button click event and performs the following operations:
 * 1. Identifies the target input fields for the image URL (`elImage`) and alt text (`elAlt`) based on dataset attributes.
 * 2. Locates the preview image element corresponding to the image field using `findPreviewImgTag`.
 * 3. Converts the preview image to a Base64 string and gathers textual input from associated editor fields.
 * 4. Initiates an API call to generate an alt attribute using AI and processes the response.
 * 5. Displays a modal dialog to manage the generated alt attribute, allowing retry or cancel operations.
 *
 * The function safely handles missing elements and alerts the user in case of errors.
 *
 * @param {Event} event - The click event triggered on the button.
 * @returns {Promise<void>} - A promise that resolves when the function execution completes.
 */
const onAltGenButtonClick = async (event) =>
{
    /**
     * A function that searches for the preview image element given the image URL edit box.
     *
     * This function traverses up the DOM tree from the provided element and inspects sibling
     * elements (uncle elements) to locate a `<div>` tag containing an image (`<img>`) tag.
     * If such a `<div>` is found, the first `<img>` tag within it is returned. If no
     * appropriate `<div>` or `<img>` is found, the function returns `null`.
     *
     * @param {HTMLElement} element - The starting DOM element used to identify the target image.
     * @returns {HTMLImageElement|null} - The `<img>` preview element found, or `null` if no matching image is found.
     * @since 1.0.0
     */
    const findPreviewImgTag = (element) =>
    {
        const uncles = element.parentElement?.parentElement?.children || [];

        const targetDiv = Array.from(uncles).find(uncle =>
            uncle.tagName === "DIV" &&
            uncle.querySelector("img") !== null
        );

        return targetDiv?.querySelector("img") || null;
    }

    /**
     * Updates the value of the image alternate text field if it exists,
     * or copies the provided alternate text to the clipboard if the field is unavailable.
     *
     * @param {string} altText - The alternate text to be applied or copied to the clipboard.
     * @since 1.0.0
     */
    const applyAltAttribute = (altText) =>
    {
        if (elAlt)
        {
            elAlt.value = altText;

            return;
        }

        navigator.clipboard
                 .writeText(altText)
                 .catch(err => console.error("Failed to copy alt text to clipboard:", err));

    }

    /**
     * Asynchronously generates an alt attribute for an image using the provided source image URI and editor texts.
     * Combines the editor texts into a single string with double newline separators and sends it along with the image URI
     * to the API for processing. If an error occurs during the process, it displays an alert with an error message.
     * The modal is closed if it exists and is open at the time of the error.
     *
     * @async
     * @function generateAltAttribute
     * @returns {Promise<void>} A Promise that resolves when the alt attribute generation process completes or fails.
     * @since 1.0.0
     */
    const generateAltAttribute = async () =>
    {
        try
        {
            const sourceText = DOMPurify.sanitize(editorTexts.join("\n\n"), { ALLOWED_TAGS: [] })

            await api.generateAltAttribute([
                sourceImageURI,
                sourceText
            ]);
        }
        catch (error)
        {
            alert(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message)

            if (modal ?? null)
            {
                modal.close();
            }
        }
    }

    const elButton   = event.currentTarget;
    const imgFieldId = elButton.dataset["imagefield"] ?? "";
    const altFieldId = elButton.dataset["altfield"] ?? "";
    const elImage    = imgFieldId ? document.getElementById(imgFieldId) : null;
    const elAlt      = altFieldId ? document.getElementById(altFieldId) : null;
    const imageValue = elImage?.value;

    if (!elImage || !imageValue)
    {
        return;
    }

    const elPreview = findPreviewImgTag(elImage);

    if (!elPreview)
    {
        return;
    }

    const sourceImageURI = await imgToBase64(elPreview);

    var editorTexts = [];

    if (JoomlaEditor)
    {
        editorTexts    = (elButton.dataset["editorfields"] ?? "")
            .split(",")
            .map(editorid => JoomlaEditor.get(editorid)?.getValue() ?? null)
            .filter(text => text !== null);
    }

    const options        = Joomla.getOptions("plg_system_aitiny");
    const api            = new AITinyAPI(options, {
        nonStreamingResponse: data => modal.setResponse(Array.isArray(data) ? data[0] : data),
    })

    api.setCleanText(false);

    const modal = new AITinyModalAlt({
        sourceImageURI:   sourceImageURI,
        responseCallback: applyAltAttribute,
        stopCallback:     () => api.abort(),
        retryCallback:    async () =>
                          {
                              modal.resetDisplay();
                              await generateAltAttribute();
                          }
    })

    await generateAltAttribute();
}

// Initialise (always run after DOM is loaded since it's loaded deferred)
[].slice.call(document.querySelectorAll("button.aitinybtn-altgen"))
  .forEach(button => button.addEventListener("click", onAltGenButtonClick));
