/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {PlgSystemAITinyFilter} from "./include/filter.js";
import {PlgSystemAITinyFontAwesome} from "./include/fontawesome";

PlgSystemAITinyFilter.clean("Derp");

window.tinymce.PluginManager.add(
    'aitiny',
    editor => {
        // TODO

        // Initialisation
        PlgSystemAITinyFontAwesome(editor);
    }
);