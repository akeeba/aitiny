/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {renderMarkdown} from "./markdown.js";
import {isSafeImageSource, stripMarkdownImages} from "./text.js";
import {el, icon, toast} from "./ui.js";

/**
 * The copy formats, in menu order.
 *
 * @type {string[]}
 */
export const COPY_FORMATS = ["plain", "markdown", "html", "rich"];

/**
 * How long to wait for an image to download when inlining it for Rich text, in milliseconds.
 *
 * @type {number}
 */
const IMAGE_TIMEOUT = 10000;

/**
 * The plain text of sanitised HTML, as the browser renders it (innerText), without images.
 *
 * @param   {string} html  Sanitised HTML.
 * @returns {string}
 */
function htmlToPlainText(html)
{
    // innerText needs a rendered element. Off screen, but not display:none.
    const holder = el("div", {
        className: "aitiny-sidecar-offscreen",
        attrs:     {"aria-hidden": "true"},
    });

    holder.style.cssText = "position:fixed;left:-10000px;top:0;width:40rem;white-space:normal;";
    // Sanitised by DOMPurify in renderMarkdown().
    holder.innerHTML = html;
    document.body.append(holder);

    const text = holder.innerText;

    holder.remove();

    return text.replace(/\n{3,}/g, "\n\n").trim();
}

/**
 * Reads a Blob as a data URI.
 *
 * @param   {Blob} blob
 * @returns {Promise<string>}
 */
function blobToDataUri(blob)
{
    return new Promise((resolve, reject) =>
    {
        const reader   = new FileReader();
        reader.onload  = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });
}

/**
 * Sanitised HTML of a reply with its images inlined as data URIs, where they can be downloaded.
 *
 * Only images on this site are downloaded: renderMarkdown() has already turned any other image into a link, and an
 * image which is not on this site is never fetched here either.
 *
 * @param   {string} markdown
 * @returns {Promise<string>}
 */
async function htmlWithInlineImages(markdown)
{
    const template = document.createElement("template");

    // Sanitised by DOMPurify in renderMarkdown(). A template's content is inert: images don't load from here.
    template.innerHTML = renderMarkdown(markdown);

    const images = [...template.content.querySelectorAll("img[src]")];

    await Promise.all(images.map(async image =>
    {
        const src = image.getAttribute("src") ?? "";

        if (src === "" || src.startsWith("data:") || !isSafeImageSource(src, document.baseURI, window.location.origin))
        {
            return;
        }

        try
        {
            const signal   = typeof AbortSignal?.timeout === "function" ? AbortSignal.timeout(IMAGE_TIMEOUT) : undefined;
            const response = await fetch(new URL(src, document.baseURI).href, {credentials: "same-origin", signal});

            if (!response.ok)
            {
                return;
            }

            const blob = await response.blob();

            if (blob.type.startsWith("image/"))
            {
                image.setAttribute("src", await blobToDataUri(blob));
            }
        }
        catch (e)
        {
            // Unreachable: keep the URL.
        }
    }));

    return template.innerHTML;
}

/**
 * Copies text with the old-fashioned hidden textarea, for browsers without the asynchronous Clipboard API (e.g. pages
 * not served over HTTPS).
 *
 * @param   {string} text
 * @returns {void}
 * @throws  {Error}  When the browser refuses.
 */
function legacyCopy(text)
{
    const focused  = document.activeElement;
    const textarea = el("textarea", {attrs: {readonly: true, "aria-hidden": "true"}});

    textarea.value         = text;
    textarea.style.cssText = "position:fixed;left:-10000px;top:0;opacity:0;";
    document.body.append(textarea);
    textarea.select();

    let copied = false;

    try
    {
        copied = document.execCommand("copy");
    }
    finally
    {
        textarea.remove();
        focused?.focus?.({preventScroll: true});
    }

    if (!copied)
    {
        throw new Error("Copy refused");
    }
}

/**
 * Copies plain text to the clipboard.
 *
 * @param   {string} text
 * @returns {Promise<void>}
 */
export async function copyText(text)
{
    if (navigator.clipboard?.writeText)
    {
        try
        {
            await navigator.clipboard.writeText(text);

            return;
        }
        catch (e)
        {
            // Try the old way.
        }
    }

    legacyCopy(text);
}

/**
 * Copies rich text (HTML and its plain text) to the clipboard. Without ClipboardItem, copies the HTML as text.
 *
 * @param   {Promise<string>} htmlPromise
 * @param   {string}          plainText
 * @returns {Promise<void>}
 */
async function copyRich(htmlPromise, plainText)
{
    if (typeof window.ClipboardItem !== "function" || !navigator.clipboard?.write)
    {
        await copyText(await htmlPromise);

        return;
    }

    const toBlob = (text, type) => new Blob([text], {type});

    // Promised data keeps the user activation (Safari) while the images download.
    try
    {
        await navigator.clipboard.write([new ClipboardItem({
            "text/html":  htmlPromise.then(html => toBlob(html, "text/html")),
            "text/plain": toBlob(plainText, "text/plain"),
        })]);

        return;
    }
    catch (e)
    {
        // Some browsers only take resolved data.
    }

    const html = await htmlPromise;

    await navigator.clipboard.write([new ClipboardItem({
        "text/html":  toBlob(html, "text/html"),
        "text/plain": toBlob(plainText, "text/plain"),
    })]);
}

/**
 * Copies a reply in one of the COPY_FORMATS.
 *
 * - plain: the rendered text, without images;
 * - markdown: the reply's Markdown, without images;
 * - html: the sanitised HTML source, without images;
 * - rich: formatted text with the images (as data URIs when they can be downloaded), and its plain text.
 *
 * @param   {string} format
 * @param   {string} markdown  The reply as the AI wrote it.
 * @returns {Promise<void>}
 * @throws  {Error}  When copying fails.
 */
export async function copyReply(format, markdown)
{
    markdown = typeof markdown === "string" ? markdown : "";

    switch (format)
    {
        case "markdown":
            return copyText(stripMarkdownImages(markdown));

        case "html":
            return copyText(renderMarkdown(markdown, {images: false}).trim());

        case "rich":
            return copyRich(htmlWithInlineImages(markdown), htmlToPlainText(renderMarkdown(markdown, {images: false})));

        case "plain":
        default:
            return copyText(htmlToPlainText(renderMarkdown(markdown, {images: false})));
    }
}

/**
 * Creates a reply's copy button with its drop-down menu of formats.
 *
 * Opens with click, Enter, Space or Arrow Down; arrow keys, Home and End move in the menu; Escape and Tab close it.
 * Escape is consumed, so it doesn't close the overlay.
 *
 * @param   {Function} getMarkdown  Returns the reply's current Markdown.
 * @param   {Object}   overlay      The overlay, for toasts.
 * @returns {HTMLElement}
 */
export function createCopyMenu(getMarkdown, overlay)
{
    const labels = {
        plain:    Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_PLAIN"),
        markdown: Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_MARKDOWN"),
        html:     Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_HTML"),
        rich:     Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_RICH"),
    };

    const menu   = el("ul", {className: "dropdown-menu dropdown-menu-end aitiny-sidecar-copy-menu", attrs: {role: "menu"}});
    const button = el("button", {
        className: "btn btn-sm btn-link aitiny-sidecar-copy-toggle",
        attrs:     {
            type:            "button",
            "aria-haspopup": "menu",
            "aria-expanded": "false",
            title:           Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_TITLE"),
        },
    }, [
        icon("copy"),
        el("span", {className: "visually-hidden", text: Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_TITLE")}),
    ]);

    const wrapper = el("div", {className: "dropdown aitiny-sidecar-copy"}, [button, menu]);
    const items   = COPY_FORMATS.map(format =>
    {
        const item = el("button", {
            className: "dropdown-item",
            text:      labels[format],
            attrs:     {type: "button", role: "menuitem", tabindex: "-1", "data-format": format},
        });

        menu.append(el("li", {attrs: {role: "none"}}, [item]));

        return item;
    });

    const isOpen = () => menu.classList.contains("show");

    const onOutside = event =>
    {
        if (!wrapper.contains(event.target))
        {
            close(false);
        }
    };

    const open = (focusIndex = 0) =>
    {
        menu.classList.add("show");
        button.setAttribute("aria-expanded", "true");
        document.addEventListener("pointerdown", onOutside, true);
        window.addEventListener("keydown", onMenuKeyDown, true);
        items[focusIndex]?.focus();
    };

    function close(returnFocus = true)
    {
        if (!isOpen())
        {
            return;
        }

        menu.classList.remove("show");
        button.setAttribute("aria-expanded", "false");
        document.removeEventListener("pointerdown", onOutside, true);
        window.removeEventListener("keydown", onMenuKeyDown, true);

        if (returnFocus)
        {
            button.focus();
        }
    }

    button.addEventListener("click", () => isOpen() ? close() : open());

    button.addEventListener("keydown", event =>
    {
        if (event.key === "ArrowDown" || event.key === "ArrowUp")
        {
            event.preventDefault();
            open(event.key === "ArrowUp" ? items.length - 1 : 0);
        }
        else if (event.key === "Escape" && isOpen())
        {
            event.preventDefault();
            event.stopPropagation();
            close();
        }
    });

    // Bootstrap's dropdown plugin handles Escape and Arrow Up / Down in any .dropdown-menu with a capture listener on
    // document, and throws on this one, which has no data-bs-toggle button. A capture listener on window runs before
    // it, so the keys this menu handles never get there.
    function onMenuKeyDown(event)
    {
        if (!menu.contains(event.target))
        {
            return;
        }

        const index = items.indexOf(document.activeElement);
        let next    = null;

        switch (event.key)
        {
            case "ArrowDown":
                next = (index + 1) % items.length;
                break;

            case "ArrowUp":
                next = (index - 1 + items.length) % items.length;
                break;

            case "Home":
                next = 0;
                break;

            case "End":
                next = items.length - 1;
                break;

            case "Escape":
                event.preventDefault();
                event.stopPropagation();
                close();

                return;

            case "Tab":
                close(false);

                return;

            default:
                return;
        }

        event.preventDefault();
        event.stopPropagation();
        items[next]?.focus();
    }

    items.forEach(item => item.addEventListener("click", async () =>
    {
        close();

        try
        {
            await copyReply(item.dataset.format, getMarkdown());

            toast(overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_DONE"), "success");
        }
        catch (e)
        {
            console.error("AITiny overlay: copy failed", e);

            toast(overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_COPY_FAILED"), "danger");
        }
    }));

    return wrapper;
}
