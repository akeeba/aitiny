/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Small DOM helpers shared by the AI overlay's Ask and Conversations tabs.
 */

/**
 * Creates an element. Text is set as text, never as HTML.
 *
 * @param   {string}  tag
 * @param   {Object}  [props]
 * @param   {string}  [props.className]
 * @param   {string}  [props.text]
 * @param   {Object}  [props.attrs]     Attribute name => value; null / undefined / false values are skipped.
 * @param   {Array<Node|string|null>} [children]
 * @returns {HTMLElement}
 */
export function el(tag, {className = "", text = null, attrs = {}} = {}, children = [])
{
    const element = document.createElement(tag);

    if (className)
    {
        element.className = className;
    }

    for (const [name, value] of Object.entries(attrs ?? {}))
    {
        if (value === null || value === undefined || value === false)
        {
            continue;
        }

        element.setAttribute(name, value === true ? "" : String(value));
    }

    if (text !== null && text !== undefined)
    {
        element.textContent = String(text);
    }

    for (const child of children)
    {
        if (child !== null && child !== undefined)
        {
            element.append(child);
        }
    }

    return element;
}

/**
 * A decorative Font Awesome icon (Atum ships Font Awesome).
 *
 * @param   {string} name  Without the `fa-` prefix, e.g. `trash`.
 * @returns {HTMLElement}
 */
export function icon(name)
{
    return el("span", {className: `fa fa-fw fa-${name}`, attrs: {"aria-hidden": "true"}});
}

/**
 * The page's language, for Intl.
 *
 * @returns {string|undefined}
 */
function pageLocale()
{
    const lang = document.documentElement.getAttribute("lang");

    return lang && lang.trim() !== "" ? lang : undefined;
}

/**
 * Formats an ISO-8601 date and time for display, in the user's locale and time zone.
 *
 * @param   {string|null} iso
 * @returns {string}  Empty for a missing or invalid date.
 */
export function formatDateTime(iso)
{
    if (!iso)
    {
        return "";
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime()))
    {
        return "";
    }

    try
    {
        return new Intl.DateTimeFormat(pageLocale(), {dateStyle: "medium", timeStyle: "short"}).format(date);
    }
    catch (e)
    {
        return date.toLocaleString();
    }
}

/**
 * An inline alert, announced to screen readers.
 *
 * @param   {string} message
 * @param   {string} [type]  Bootstrap alert type.
 * @returns {HTMLElement}
 */
export function alertBox(message, type = "danger")
{
    return el("div", {
        className: `alert alert-${type} aitiny-sidecar-alert`,
        text:      message,
        attrs:     {role: type === "danger" ? "alert" : "status"},
    });
}

/**
 * The notice shown after deleting conversations Dream had already learned from: the memories stay in the memory
 * file, which the user can review in their profile.
 *
 * @param   {string|null} profileUrl
 * @returns {HTMLElement}
 */
export function memoryNotice(profileUrl)
{
    const notice = el("div", {className: "alert alert-info aitiny-sidecar-alert", attrs: {role: "status"}}, [
        el("span", {text: Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_NOTICE")}),
    ]);

    if (typeof profileUrl === "string" && profileUrl !== "")
    {
        notice.append(" ", el("a", {
            className: "alert-link",
            text:      Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_LINK"),
            attrs:     {href: profileUrl},
        }));
    }

    return notice;
}

/**
 * Lets Dream run, when it is triggered by the overlay. Fire and forget: the server decides, and errors are ignored.
 *
 * @param   {Object} overlay  The overlay (its `api`).
 * @param   {Object} options  The overlay's script options.
 * @returns {void}
 */
export function fireDreamStep(overlay, options)
{
    if (!options?.dreamOnOverlay || !overlay?.api)
    {
        return;
    }

    try
    {
        overlay.api.call("sidecarDream", "step").catch(() => {});
    }
    catch (e)
    {
        // Ignored on purpose.
    }
}

/**
 * Shows a toast through the overlay, if it can.
 *
 * @param   {Object} overlay
 * @param   {string} message
 * @param   {string} [type]
 * @returns {void}
 */
export function toast(overlay, message, type = "info")
{
    if (typeof overlay?.toast === "function")
    {
        overlay.toast(message, type);
    }
}
