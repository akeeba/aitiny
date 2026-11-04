/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyImageModal} from "./imagemodal";
import {imgToBase64} from "./img2base64";
import {AITinyImageAPI} from "./imageapi";

export const registerImageEditContextMenu = (editor, method) =>
{
    method = (typeof method === "string" && ["tinymce", "jce"].includes(method)) ? method : "tinymce";

    const options = Joomla.getOptions("plg_system_aitiny");

    if (!options.image.show || !options.image.img2img)
    {
        return;
    }

    const replaceImageInEditor = (url, media, attribs) =>
    {
        const currentNode = editor.selection.getNode();

        if (currentNode.tagName === "IMG")
        {
            currentNode.setAttribute("src", url);
        }
        else if (currentNode.tagName === "A" && currentNode.querySelector("img"))
        {
            currentNode.setAttribute("href", url);
            currentNode.querySelector("img").setAttribute("src", url);
        }
    }

    const onAction = async () =>
    {
        editor.setProgressState(true);

        let sourceImage;

        try
        {
            sourceImage = await imgToBase64(editor.selection.getNode());
        }
        catch (error)
        {
            console.error(error);
            editor.setProgressState(false);

            return;
        }

        editor.setProgressState(false);

        const api = new AITinyImageAPI(options, {
            responseCallback: data =>
                              {
                                  modal.setResponse(
                                      data[0]?.url ?? "", data[0]?.media ?? "", data[0]?.attribs ?? {},
                                      data[0]?.mediaFieldUri ?? ""
                                  );
                              },
        });

        const modal = new AITinyImageModal({
            referenceImage:   sourceImage,
            responseCallback: replaceImageInEditor,
            stopCallback:     () => api.abort(),
            sendCallback:     async (prompt, style, size, aspectRatio) =>
                              {
                                  await api.generateImage(prompt, style, size, aspectRatio, sourceImage);
                              },
            errorHandler: (error) =>
                          {
                              const errorMessage = Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message;

                              console.error(errorMessage);

                              if (editor.notificationManager)
                              {
                                  editor.notificationManager.open({
                                      text: errorMessage,
                                      type: "error"
                                  });
                              }
                              else
                              {
                                  // TinyMCE 3 (JCE) has no notification manager
                                  Joomla.renderMessages({error: [errorMessage]});
                              }

                              if (modal ?? null)
                              {
                                  modal.close();
                              }
                          }
        });
    }

    // TinyMCE method
    if (method === "tinymce")
    {
        editor.ui.registry.addMenuItem("aiimageedit", {
            icon: options.image.editIcon,
            text: Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_IMAGEEDIT"),
            onAction
        });

        editor.ui.registry.addContextMenu("aiimageedit", {
            update: (element) => (element.tagName === "IMG" || (element.tagName === "A" && element.querySelector("img"))) ? "aiimageedit" : ""
        });

        return;
    }

    // JCE method
    if (!editor || !editor.plugins || !editor.plugins.contextmenu)
    {
        return;
    }

    editor.plugins.contextmenu.onContextMenu.add((plugin, menu, element) => {
        element = element ?? editor.selection.getNode();

        if (!element || (element.tagName !== "IMG" && !(element.tagName === "A" && element.querySelector("img"))))
        {
            return;
        }

        menu.addSeparator();

        menu.add({
            title: Joomla.Text._("PLG_SYSTEM_AITINY_CONFIG_IMAGEEDIT"),
            icon: options.image.editIcon,
            onclick: onAction
        });
    });
}
