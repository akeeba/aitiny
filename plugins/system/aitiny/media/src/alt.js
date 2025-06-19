/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyModalAlt} from "./altmodal";
import {AITinyAPI} from "./api";
import {imgToBase64} from "./img2base64";
import DOMPurify from 'dompurify';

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
            const sourceText = DOMPurify.sanitize(editor.getContent(), { ALLOWED_TAGS: [] })

            try
            {
                await api.generateAltAttribute([
                    sourceImageURI,
                    sourceText
                ]);
            }
            catch (error)
            {
                const errorMessage = Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message;

                console.error(errorMessage);

                editor.notificationManager.open({
                    text: errorMessage,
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

    editor.ui.registry.addMenuItem("aiimagealt", {
        icon: "fa-eye",
        text: Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_ALTGEN"),
        onAction
    });

    editor.ui.registry.addContextMenu("aiimagealt", {
        update: (element) => !element.src ? "" : "aiimagealt"
    });
}