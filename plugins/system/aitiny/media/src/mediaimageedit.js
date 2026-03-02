/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyImageAPI} from "./imageapi";
import {AITinyImageModal} from "./imagemodal";

/**
 * Asynchronous event handler for editing an image in a media field.
 *
 * @param {Event} event - The click event triggered on the button.
 * @returns {Promise<void>} - A promise that resolves when the function execution completes.
 */
const onImageEditButtonClick = async (event) =>
{
    /**
     * A function that searches for the preview image element given the image URL edit box.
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
            (uncle.querySelector("img") !== null || uncle.querySelector("span.field-media-preview-icon") !== null)
        );

        return targetDiv?.querySelector("img") ?? targetDiv?.querySelector("span") ?? null;
    }

    /**
     * Displays a Joomla error notification and logs the error to the browser's console.
     *
     * @param {string}  reportedError  The error to report
     * @since 2.1.0
     */
    const reportError = reportedError =>
    {
        const errorMessage = Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + reportedError;

        console.error(errorMessage);

        Joomla.renderMessages({
            error: [errorMessage]
        });
    }

    const elButton   = event.currentTarget;
    const imgFieldId = elButton.dataset["imagefield"] ?? "";
    const elImage    = imgFieldId ? document.getElementById(imgFieldId) : null;

    if (!elImage)
    {
        return;
    }

    const elPreview = findPreviewImgTag(elImage);

    if (!elPreview)
    {
        return;
    }

    const sourceImage = elImage.value;
    const options     = Joomla.getOptions("plg_system_aitiny");

    if (!sourceImage)
    {
        reportError(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_NO_IMAGE_SELECTED"));

        return;
    }

    const imageApi    = new AITinyImageAPI(options, {
        responseCallback: (data) =>
                          {
                              modal.open()
                              modal.setResponse(
                                  data[0]?.url ?? "", data[0]?.media ?? "", data[0]?.attribs ?? {},
                                  data[0]?.mediaFieldUri ?? ""
                              );
                          },
    });

    const modal = new AITinyImageModal({
        referenceImage:   sourceImage,
        responseCallback: (url, media, attribs, mediaFieldUri) =>
                          {
                              elImage.value = mediaFieldUri;

                              if (elPreview.tagName === 'IMG')
                              {
                                  // We are replacing an existing image
                                  elPreview.src = url;
                              }
                              else
                              {
                                  // We are inserting an image to a field that did not have one
                                  const elNewPreview = document.createElement('IMG');
                                  elNewPreview.src = url;
                                  elNewPreview.setAttribute('alt', '');

                                  elPreview.parentElement.replaceChild(elNewPreview, elPreview);
                              }

                              elImage.dispatchEvent(new Event("change"));

                              if (modal ?? null)
                              {
                                  modal.close();
                              }
                          },
        stopCallback:     () => imageApi.abort(),
        sendCallback:     async (prompt, style, size, aspectRatio) =>
                          {
                              await imageApi.generateImage(prompt, style, size, aspectRatio, sourceImage);
                          },
        errorHandler: (error) =>
                      {
                          reportError(error.message);

                          if (modal ?? null)
                          {
                              modal.close();
                          }
                      }
    });
}

// Global initialization logic to find and wire buttons
document.addEventListener("DOMContentLoaded", () =>
{
    document.querySelectorAll(".aitinybtn-imageedit").forEach(button =>
    {
        button.addEventListener("click", onImageEditButtonClick);
    });
});
