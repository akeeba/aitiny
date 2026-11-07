/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import TurndownService from "turndown";

/**
 * Images larger than this, in either dimension, are scaled down when converted to a data URI.
 *
 * @type {number}
 */
const MAX_IMAGE_SIZE = 2048;

/**
 * At most this many selected images are captured.
 *
 * @type {number}
 */
const MAX_IMAGES = 10;

/**
 * The HTML to Markdown converter, created on first use.
 *
 * @type {TurndownService|null}
 */
let turndownService = null;

/**
 * Returns the HTML to Markdown converter.
 *
 * Images are left out of the Markdown: they are captured separately, as attachments.
 *
 * @returns {TurndownService}
 */
function getTurndown()
{
    if (turndownService === null)
    {
        turndownService = new TurndownService({
            headingStyle:     "atx",
            codeBlockStyle:   "fenced",
            bulletListMarker: "-",
            emDelimiter:      "*",
        });

        turndownService.remove(["script", "style", "noscript", "template"]);
        turndownService.addRule("aitinyNoImages", {
            filter:      "img",
            replacement: () => "",
        });
    }

    return turndownService;
}

/**
 * Returns the document whose selection matters: the page, or the same-origin frame (e.g. a TinyMCE or JCE editor)
 * that has the focus.
 *
 * @returns {Document}
 */
function getActiveDocument()
{
    let doc = document;

    // Follow focused same-origin frames, e.g. the editor's iframe. Cross-origin frames throw; stay where we are.
    for (let depth = 0; depth < 3; depth++)
    {
        const active = doc.activeElement;

        if (!active || active.tagName !== "IFRAME")
        {
            break;
        }

        try
        {
            const frameDoc = active.contentDocument;

            if (!frameDoc)
            {
                break;
            }

            doc = frameDoc;
        }
        catch (e)
        {
            break;
        }
    }

    return doc;
}

/**
 * Returns the selected text of a focused text field, or null if the focus isn't on a text field with a selection.
 *
 * Browsers don't report text field selections through getSelection().
 *
 * @param   {Element|null} active
 * @returns {string|null}
 */
function getTextFieldSelection(active)
{
    if (!active || !["TEXTAREA", "INPUT"].includes(active.tagName))
    {
        return null;
    }

    try
    {
        const start = active.selectionStart;
        const end   = active.selectionEnd;

        if (typeof start !== "number" || typeof end !== "number" || start === end)
        {
            return null;
        }

        // Never capture passwords.
        if (active.tagName === "INPUT" && active.type === "password")
        {
            return null;
        }

        return active.value.substring(start, end);
    }
    catch (e)
    {
        // Input types without a selection API (e.g. number) throw.
        return null;
    }
}

/**
 * Converts a loaded image to a data URI through a canvas.
 *
 * @param   {HTMLImageElement} img
 * @returns {string|null}  Null when the image isn't loaded, or the canvas is tainted (cross-origin image).
 */
function imageToDataUri(img)
{
    const src = img.currentSrc || img.src || "";

    if (src.startsWith("data:image/"))
    {
        return src;
    }

    if (!img.complete || !img.naturalWidth || !img.naturalHeight)
    {
        return null;
    }

    try
    {
        const scale  = Math.min(1, MAX_IMAGE_SIZE / Math.max(img.naturalWidth, img.naturalHeight));
        const canvas = img.ownerDocument.createElement("canvas");

        canvas.width  = Math.max(1, Math.round(img.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));

        canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);

        const isJpeg = /\.jpe?g(?:[?#]|$)/i.test(src);

        return isJpeg ? canvas.toDataURL("image/jpeg", 0.92) : canvas.toDataURL("image/png");
    }
    catch (e)
    {
        // SecurityError: the canvas is tainted by a cross-origin image. The caller falls back to the URL.
        return null;
    }
}

/**
 * Returns the live `<img>` elements a range touches.
 *
 * @param   {Range} range
 * @returns {HTMLImageElement[]}
 */
function imagesInRange(range)
{
    let container = range.commonAncestorContainer;

    if (container.nodeType !== Node.ELEMENT_NODE)
    {
        container = container.parentElement;
    }

    if (!container)
    {
        return [];
    }

    if (container.tagName === "IMG")
    {
        return [container];
    }

    return [...container.querySelectorAll("img")].filter(img =>
    {
        try
        {
            return range.intersectsNode(img);
        }
        catch (e)
        {
            return false;
        }
    });
}

/**
 * Captures what is selected on the page.
 *
 * Call it before the focus moves (on `pointerdown`, or before handling a keyboard shortcut): moving the focus can
 * collapse the selection.
 *
 * @param   {HTMLElement|null} exclude  Selections inside this element (the overlay itself) are ignored.
 * @returns {{markdown: string, text: string, images: Array<{src: string, dataUri: string|null}>}|null}  Null when
 *          nothing is selected.
 */
export function captureSelection(exclude = null)
{
    try
    {
        const doc    = getActiveDocument();
        const active = doc.activeElement;

        if (exclude && doc === document && active && exclude.contains(active))
        {
            return null;
        }

        const fieldText = getTextFieldSelection(active);

        if (fieldText !== null)
        {
            return fieldText.trim() === "" ? null : {markdown: fieldText, text: fieldText, images: []};
        }

        const selection = doc.getSelection ? doc.getSelection() : null;

        if (!selection || selection.rangeCount === 0 || selection.isCollapsed)
        {
            return null;
        }

        const ranges = [];

        for (let i = 0; i < selection.rangeCount; i++)
        {
            ranges.push(selection.getRangeAt(i));
        }

        if (exclude && doc === document && ranges.some(range => exclude.contains(range.commonAncestorContainer)))
        {
            return null;
        }

        const text      = selection.toString().trim();
        const container = doc.createElement("div");

        ranges.forEach(range => container.appendChild(range.cloneContents()));

        let markdown = "";

        try
        {
            markdown = getTurndown().turndown(container).trim();
        }
        catch (e)
        {
            markdown = "";
        }

        markdown = markdown || text;

        const seen   = new Set();
        const images = [];

        for (const img of ranges.flatMap(range => imagesInRange(range)))
        {
            const src = img.currentSrc || img.src || "";

            if (src === "" || seen.has(img) || images.length >= MAX_IMAGES)
            {
                continue;
            }

            seen.add(img);
            images.push({src, dataUri: imageToDataUri(img)});
        }

        if (markdown === "" && images.length === 0)
        {
            return null;
        }

        return {markdown, text, images};
    }
    catch (e)
    {
        console.warn("AITiny: cannot read the page selection", e);

        return null;
    }
}
