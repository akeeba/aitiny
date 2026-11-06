/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import DOMPurify from "dompurify";
import {marked} from "marked";
import {imageLink, isSafeImageSource} from "./text.js";

/**
 * Tags removed from the HTML when images are not wanted.
 *
 * @type {string[]}
 */
const IMAGE_TAGS = ["img", "picture", "source", "svg"];

/**
 * Tags and attributes never kept in AI replies, on top of DOMPurify's defaults: they can load remote resources by
 * themselves (CSS `url()`, responsive image candidates, video posters).
 *
 * @type {{FORBID_TAGS: string[], FORBID_ATTR: string[]}}
 */
const ALWAYS_FORBIDDEN = {
    FORBID_TAGS: ["style"],
    FORBID_ATTR: ["style", "srcset", "poster", "background"],
};

/**
 * The SVG namespace.
 *
 * @type {string}
 */
const SVG_NS = "http://www.w3.org/2000/svg";

/**
 * May an image source load by itself, on this page?
 *
 * @param   {string} src
 * @returns {boolean}
 */
function isSafeSource(src)
{
    return isSafeImageSource(src, document.baseURI, window.location.origin);
}

/**
 * Replaces an image which may not load by a link to it.
 *
 * Runs inside DOMPurify, on its inert document: nothing loads from there.
 *
 * @param   {HTMLImageElement} image
 * @returns {void}
 */
function replaceWithLink(image)
{
    const {href, text} = imageLink(image.getAttribute("src") ?? "", image.getAttribute("alt") ?? "", document.baseURI);
    const inert        = image.ownerDocument;

    if (text === "")
    {
        image.remove();

        return;
    }

    if (href === null)
    {
        image.replaceWith(inert.createTextNode(text));

        return;
    }

    const link       = inert.createElement("a");
    link.href        = href;
    link.rel         = "noopener noreferrer nofollow";
    link.target      = "_blank";
    link.textContent = text;

    image.replaceWith(link);
}

/**
 * A DOMPurify instance of its own for AI replies, so that its hooks apply nowhere else.
 *
 * The hook keeps an image only when its source may load by itself (isSafeImageSource()): a `data:image/` URI, or a URL
 * on this page's origin. Any other image becomes a link, which loads nothing until the user clicks it. Other elements which
 * could load a remote resource by themselves (`video`, `audio`, `source`, `input type=image`, SVG `image` / `use` /
 * `feImage`…) lose that URL.
 *
 * @type {DOMPurify.DOMPurify|null}
 */
let purifier = null;

/**
 * Returns the DOMPurify instance of AI replies.
 *
 * @returns {DOMPurify.DOMPurify}
 */
function getPurifier()
{
    if (purifier !== null)
    {
        return purifier;
    }

    purifier = DOMPurify(window);

    purifier.addHook("afterSanitizeAttributes", node =>
    {
        if (node.nodeType !== 1)
        {
            return;
        }

        if (node.nodeName.toLowerCase() === "img")
        {
            if (!isSafeSource(node.getAttribute("src") ?? ""))
            {
                replaceWithLink(node);
            }

            return;
        }

        if (node.hasAttribute("src") && !isSafeSource(node.getAttribute("src")))
        {
            node.removeAttribute("src");
        }

        // SVG elements load resources through href; only links (<a>) navigate instead.
        if (node.namespaceURI === SVG_NS && node.nodeName.toLowerCase() !== "a")
        {
            for (const name of ["href", "xlink:href"])
            {
                if (node.hasAttribute(name) && !isSafeSource(node.getAttribute(name)))
                {
                    node.removeAttribute(name);
                }
            }
        }
    });

    return purifier;
}

/**
 * Renders AI-written Markdown as sanitised HTML.
 *
 * This is the only way AI output becomes HTML in the AI overlay: `marked`, then `DOMPurify`. Images which are not
 * `data:` URIs or on this site become links (see getPurifier()).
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

    html = typeof html === "string" ? html : "";

    if (images)
    {
        return getPurifier().sanitize(html, ALWAYS_FORBIDDEN);
    }

    // Paragraphs which only held an image are left empty.
    return getPurifier().sanitize(html, {
        FORBID_TAGS: [...ALWAYS_FORBIDDEN.FORBID_TAGS, ...IMAGE_TAGS],
        FORBID_ATTR: ALWAYS_FORBIDDEN.FORBID_ATTR,
    })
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
        link.setAttribute("rel", "noopener noreferrer nofollow");
    });
}
