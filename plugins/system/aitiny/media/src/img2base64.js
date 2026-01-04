/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Resize and convert an image to a Base64 PNG URL for processing by the AI model.
 *
 * The image is resized to a maximum dimension of 512x512 pixels, preserving the aspect ratio.
 *
 * @param   imgElement  The source IMG HTML element
 * @returns {Promise<string>}
 */
export const imgToBase64 = async (imgElement) =>
{
    return new Promise((resolve, reject) =>
    {
        const maxDimension = Joomla?.getOptions("plg_system_aitiny").alt_maxsize ?? 768;
        let width          = imgElement.width;
        let height         = imgElement.height;

        if (width > maxDimension || height > maxDimension)
        {
            if (width > height)
            {
                height = Math.round(height * (maxDimension / width));
                width  = maxDimension;
            }
            else
            {
                width  = Math.round(width * (maxDimension / height));
                height = maxDimension;
            }
        }

        const canvas  = document.createElement("canvas");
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
            imgElement.onerror = () => reject(new Error("Failed to load image"));
        }
        else
        {
            ctx.drawImage(imgElement, 0, 0, width, height);
            resolve(canvas.toDataURL("image/png"));
        }
    });
}
