/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import DOMPurify from "dompurify";
import {marked} from "marked";

/**
 * Tags removed from the HTML when images are not wanted.
 *
 * @type {string[]}
 */
const IMAGE_TAGS = ["img", "picture", "source", "svg"];

/**
 * Renders AI-written Markdown as sanitised HTML.
 *
 * This is the only way AI output becomes HTML in the AI overlay: `marked`, then `DOMPurify`.
 *
 * @param   {string}  markdown
 * @param   {Object}  [options]
 * @param   {boolean} [options.images]  Keep the images (default true).
 * @returns {string}  Sanitised HTML.
 */
export function renderMarkdown(markdown, {images = true} = {})
{
    let html = "";

    try
    {
        html = marked.parse(typeof markdown === "string" ? markdown : "", {async: false, gfm: true});
    }
    catch (e)
    {
        console.error("AITiny overlay: cannot render Markdown", e);

        return "";
    }

    if (images)
    {
        return DOMPurify.sanitize(typeof html === "string" ? html : "");
    }

    // Paragraphs which only held an image are left empty.
    return DOMPurify.sanitize(typeof html === "string" ? html : "", {FORBID_TAGS: IMAGE_TAGS})
        .replace(/<p>\s*<\/p>\n?/g, "");
}

/**
 * Renders AI-written Markdown into an element; links open in a new tab.
 *
 * @param   {HTMLElement} element
 * @param   {string}      markdown
 * @returns {void}
 */
export function renderMarkdownInto(element, markdown)
{
    // Sanitised by DOMPurify in renderMarkdown().
    element.innerHTML = renderMarkdown(markdown);

    element.querySelectorAll("a[href]").forEach(link =>
    {
        link.setAttribute("target", "_blank");
        link.setAttribute("rel", "noopener noreferrer");
    });
}
