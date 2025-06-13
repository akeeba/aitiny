/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

export const registerImageAltContextMenu = (editor) =>
{
    const onAction = async () =>
    {
        const currentNode = editor.selection.getNode();
        const asBase64 = await imgToBase64(currentNode);

        // TODO
    }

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
        text: "AI ALT",
        onAction
    });

    editor.ui.registry.addContextMenu("aiimagealt", {
        update: (element) => !element.src ? "" : "aiimagealt"
    });
}