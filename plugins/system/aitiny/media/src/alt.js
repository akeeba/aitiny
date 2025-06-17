/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyModalAlt} from "./altmodal";
import {AITinyAPI} from "./api";

export const registerImageAltContextMenu = (editor) =>
{
    const replaceImgAltAttribute = (altText) =>
    {
        const currentNode = editor.selection.getNode();
        currentNode.setAttribute("alt", altText);
    }

    const onAction = async () =>
    {
        const sourceImageURI = await imgToBase64(editor.selection.getNode());
        const options  = Joomla.getOptions("plg_system_aitiny");

        const api      = new AITinyAPI(options, {
            nonStreamingResponse: data =>
                                  {
                                      data = Array.isArray(data) ? data[0] : data;

                                      modal.setResponse(data);
                                  },
        })

        api.setCleanText(false);

        const modal = new AITinyModalAlt({
            sourceImageURI:   sourceImageURI,
            responseCallback: replaceImgAltAttribute,
            stopCallback:     () => api.abort(),
            retryCallback: async () =>
                           {
                               modal.resetDisplay();
                               await generateAltAttribute();
                           }
        })

        const generateAltAttribute = async () =>
        {
            try
            {
                await api.generateAltAttribute([
                    sourceImageURI,
                    editor.getContent({ format: "text" })
                ]);
            }
            catch (error)
            {
                editor.notificationManager.open({
                    text: Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message,
                    type: "error"
                });

                if (modal ?? null)
                {
                    modal.close();
                }
            }
        }

        await generateAltAttribute();
    }

    /**
     * Convert an image to a Base64 PNG URL for processing by the AI model.
     *
     * @param   imgElement  The source IMG HTML element
     * @returns {Promise<string>}
     */
    const imgToBase64 = async (imgElement) =>
    {
        return new Promise((resolve, reject) =>
        {
            const width  = imgElement.width;
            const height = imgElement.height;
            const canvas = document.createElement("canvas");

            canvas.width  = width;
            canvas.height = height;

            const ctx = canvas.getContext("2d");

            if (!ctx)
            {
                return reject(new Error("Failed to get 2D Canvas context"));
            }

            // Wait for the image to load (in case it hasn't yet)
            if (!imgElement.complete || imgElement.naturalWidth === 0)
            {
                imgElement.onload  = () =>
                {
                    ctx.drawImage(imgElement, 0, 0, width, height);
                    resolve(canvas.toDataURL("image/png"));
                };

                imgElement.onerror = err => reject(new Error("Failed to load image"));
            }
            else
            {
                ctx.drawImage(imgElement, 0, 0, width, height);
                resolve(canvas.toDataURL("image/png"));
            }
        });
    }

    editor.ui.registry.addMenuItem("aiimagealt", {
        icon: "fa-eye",
        text: Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_ALTGEN"),
        onAction
    });

    editor.ui.registry.addContextMenu("aiimagealt", {
        update: (element) => !element.src ? "" : "aiimagealt"
    });
}