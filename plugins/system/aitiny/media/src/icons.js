/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Registers a set of Font Awesome icons to the specified editor instance.
 *
 * @param  {Object} editor - The instance of the editor to register the Font Awesome icons with.
 * @since  1.0.0
 */
export const registerFontAwesome = (editor, method) =>
{
    method = (typeof method === "string" && ["tinymce", "jce"].includes(method)) ? method : "tinymce";

    const options          = Joomla.getOptions("plg_system_aitiny");
    const fontAwesomeIcons = [];

    if (typeof (options.useCase ?? null) !== "object")
    {
        return;
    }

    Object.keys(options.useCase).forEach(key =>
    {
        if (!options.useCase.hasOwnProperty(key))
        {
            return;
        }

        const useCase = options.useCase[key];

        if (typeof useCase.icon !== "string")
        {
            return;
        }

        const cssClass = useCase.icon.trim();

        if (cssClass.length === 0 || !cssClass.startsWith("fa-") || cssClass.indexOf(" ") > -1)
        {
            return;
        }

        if (fontAwesomeIcons.indexOf(cssClass) === -1)
        {
            fontAwesomeIcons.push(cssClass);
        }
    })

    if (fontAwesomeIcons.indexOf(options.image.icon) === -1)
    {
        fontAwesomeIcons.push(options.image.icon);
    }

    if (fontAwesomeIcons.indexOf(options.image.editIcon) === -1)
    {
        fontAwesomeIcons.push(options.image.editIcon);
    }

    if (fontAwesomeIcons.indexOf("fa-code") === -1)
    {
        fontAwesomeIcons.push("fa-code");
    }

    if (fontAwesomeIcons.indexOf("fa-eye") === -1)
    {
        fontAwesomeIcons.push("fa-eye");
    }

    if (fontAwesomeIcons.indexOf("fa-plug") === -1)
    {
        fontAwesomeIcons.push("fa-plug");
    }

    // Joomla TinyMCE (newer TinyMCE; use its ui.registry to define icons).
    if (method === "tinymce")
    {
        // Get the necessary FontAwesome inline style fix using CSS introspection
        const inlineStyle = getFAInlineCSS(method);

        fontAwesomeIcons.forEach(
            icon => editor.ui.registry.addIcon(
                icon,
                `<span class="fa fas ${icon}" aria-hidden="true" style="${inlineStyle}"></span>`
            )
        );

        return;
    }

    // JCE (forked TinyMCE 3.x; we have to use CSS).
    const style = document.createElement("style");
    style.type  = "text/css";
    fontAwesomeIcons.forEach(
        icon => style.textContent += getFAInlineCSS(method, "fa fas " + icon)
    );

    style.textContent += "";
    document.head.appendChild(style);
};

/**
 * Registers custom icons for they TinyMCE editor instance.
 *
 * @function
 * @param {object} editor - The TinyMCE editor instance to which the icons will be registered.
 *
 * The icons are defined with unique identifiers and SVG images sourced from system paths.
 * Icons registered include:
 * - `aitiny-black`: A black logo icon.
 * - `aitiny-rainbow`: A rainbow logo icon.
 *
 * @since   1.0.0
 */
export const registerIcons = (editor) =>
{
    const systemPaths = Joomla.getOptions("system.paths");

    editor.ui.registry.addIcon(
        "aitiny-black",
        `<img src="${systemPaths.rootFull}media/plg_system_aitiny/icon/logo_black.svg" width="32" height="32" style="height: 32px; width: 32px" alt="" />`
    )

    editor.ui.registry.addIcon(
        "aitiny-rainbow",
        `<img src="${systemPaths.rootFull}media/plg_system_aitiny/icon/logo_rainbow.svg" width="32" height="32" style="height: 32px; width: 32px" alt="" />`
    )
};

const getFAInlineCSS = (method, iconClass) =>
{
    method = (typeof method === "string" && ["tinymce", "jce"].includes(method)) ? method : "tinymce";


    iconClass = (typeof iconClass === "string")
                ? iconClass.split(" ").filter(x => x.length > 0)
                : ["fa", "fas", "fa-xmark"];

    const elTemp = document.createElement("span");

    elTemp.style.display = "none";
    elTemp.classList.add(...iconClass);

    document.body.append(elTemp);

    const compStyleBase = window.getComputedStyle(elTemp);
    const compStyle     = window.getComputedStyle(elTemp, ":before");

    let inlineStyle = "";

    if (method === "tinymce")
    {
        const fontFamily = (compStyle.fontFamily ?? "inherit").replaceAll("\"", "'");
        inlineStyle    =
            `font-family: ${fontFamily}; font-weight: ${compStyle.fontWeight ?? 400}; font-style: ${compStyle.fontStyle ?? "normal"}; line-height: ${compStyle.lineHeight ?? 1}`
    }
    else
    {
        const nominalIconClass = iconClass.find(x => x.startsWith("fa-")) ?? "fa-xmark";

        inlineStyle = ".mce_" + nominalIconClass + "{" + [
            "speak:none;",
            "text-rendering:auto;",
            "-webkit-font-smoothing:antialiased !important;",
            "-moz-osx-font-smoothing:grayscale !important;",
            `font-variant:${compStyleBase.fontVariant} !important;`,
            `font-style:${compStyleBase.fontStyle} !important;`,
            `font-weight:${compStyleBase.fontWeight} !important;`,
            "line-height:1 !important;",
            `font-family:${compStyleBase.fontFamily} !important;`,
        ].join("") + "}\n";

        inlineStyle += `.mce_${nominalIconClass}:before{content:${compStyle.content}}` + "\n"
    }

    document.body.removeChild(elTemp);

    return inlineStyle;
}