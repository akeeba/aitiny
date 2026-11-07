/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyImageAPI} from "./imageapi";
import {AITinyImageModal} from "./imagemodal";
import {AITinySessionStorage} from "./session_storage";
import {AITinyAPI} from "./api";

var JoomlaEditor = null;

try
{
    const mod    = await import("editor-api");
    JoomlaEditor = mod.JoomlaEditor;
}
catch (err)
{
    JoomlaEditor = null; // or fallback implementation
}

/**
 * Asynchronous event handler for generating and applying an alt attribute for an image field.
 *
 * This function is triggered by a button click event and performs the following operations:
 * 1. Identifies the target input fields for the image URL (`elImage`) and alt text (`elAlt`) based on dataset
 * attributes.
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
const onImageGenButtonClick = async (event) =>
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
     * @since 2.0.0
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

    var editorTexts = [];

    if (JoomlaEditor)
    {
        editorTexts = (elButton.dataset["editorfields"] ?? "")
            .split(",")
            .map(editorid => JoomlaEditor.get(editorid)?.getValue() ?? null)
            .filter(text => text !== null);
    }

    const options = Joomla.getOptions("plg_system_aitiny");
    const storage = new AITinySessionStorage();
    const imageApi     = new AITinyImageAPI(options, {
        responseCallback: (data) =>
                          {
                              modal.open()
                              modal.setResponse(
                                  data[0]?.url ?? "", data[0]?.media ?? "", data[0]?.attribs ?? {},
                                  data[0]?.mediaFieldUri ?? null
                              )
                          },
    })
    const textAPI = new AITinyAPI(options, {
        nonStreamingResponse: suggestedPrompt =>
                              {
                                  modal.open()
                                  modal.setAndShowPrompt(suggestedPrompt)
                              },
    })

    const style       = storage.get("plg_system_aitiny.image_style", options?.image?.style);
    const size        = storage.get("plg_system_aitiny.image_size", options?.image?.size);
    const aspectRatio = storage.get("plg_system_aitiny.aspectRatio", options?.image?.aspectratio);

    const modal = new AITinyImageModal({
        autoOpen:         true,
        prompt:           storage.get("plg_system_aitiny.image_prompt", editorTexts?.join(" ") ?? ''),
        style:            style,
        size:             size,
        aspectRatio:      aspectRatio,
        img2img:          options?.image?.img2img === true,
        stopCallback:     () => imageApi.abort(),
        responseCallback: (imageUrl, imageMediaUri, imageAttribs, imageMediaFieldUri) =>
                          {
                              elImage.value = imageMediaFieldUri;

                              if (elPreview.tagName === 'IMG')
                              {
                                  // We are replacing an existing image
                                  elPreview.src = imageUrl;
                              }
                              else
                              {
                                  // We are inserting an image to a field that did not have one
                                  const elNewPreview = document.createElement('IMG');
                                  elNewPreview.src = imageUrl;
                                  elNewPreview.setAttribute('alt', '');

                                  elPreview.parentElement.replaceChild(elNewPreview, elPreview);
                              }

                              if (modal ?? null)
                              {
                                  modal.close();
                              }
                          },
        sendCallback:     async (prompt, style, size, aspectRatio, referenceImage) =>
                          {
                              storage.set("plg_system_aitiny.image_style", style)
                              storage.set("plg_system_aitiny.image_size", size)
                              storage.set("plg_system_aitiny.aspectRatio", aspectRatio)

                              // An edit instruction is not a prompt worth suggesting next time.
                              if (!referenceImage)
                              {
                                  storage.set("plg_system_aitiny.image_prompt", prompt)
                              }

                              try
                              {
                                  await imageApi.generateImage(prompt, style, size, aspectRatio, referenceImage)
                              }
                              catch (error)
                              {
                                  reportError(error.message)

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
                                   reportError(error.message)

                                   if (modal ?? null)
                                   {
                                       modal.close();
                                   }
                               }
                           },
        errorHandler:     error =>
                          {
                              reportError(error.message)

                              if (modal ?? null)
                              {
                                  modal.close();
                              }
                          }
    });
}

// Initialise (always run after DOM is loaded since it's loaded deferred)
[].slice.call(document.querySelectorAll("button.aitinybtn-imagegen"))
  .forEach(button => button.addEventListener("click", onImageGenButtonClick));
