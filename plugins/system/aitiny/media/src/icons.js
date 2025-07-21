/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Registers a set of Font Awesome icons to the specified editor instance.
 *
 * @param  {Object} editor - The instance of the editor to register the Font Awesome icons with.
 * @since  1.0.0
 */
export const registerFontAwesome = (editor) =>
{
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

        fontAwesomeIcons.push(cssClass);
    })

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

    // noinspection CssNoGenericFontName
    fontAwesomeIcons.forEach(
        icon => editor.ui.registry.addIcon(
            icon,
            `<span class="fa fas ${icon}" aria-hidden="true" style="font-family: var(--fa-style-family, 'Font AWesome 6 Free'); font-weight: var(--fa-style, 900); font-style: normal; line-height: 1;"></span>`
        )
    );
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
