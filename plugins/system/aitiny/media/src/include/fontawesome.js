/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

const PlgSystemAITinyFontAwesome = editor => {
    const fontAwesomeIcons = [
        "laptop-code",
        "pen-nib",
        "check",
        "face-grin",
        "user-tie",
        "down-left-and-up-right-to-center"
    ];

    // noinspection CssNoGenericFontName
    fontAwesomeIcons.forEach(
        icon => editor.ui.registry.addIcon(
            "fa-" + icon,
            `<span class="fas fa-${icon}" aria-hidden="true" style="font-family: Font Awesome\\ 6 Free"></span>`
        )
    );
};

export default PlgSystemAITinyFontAwesome;