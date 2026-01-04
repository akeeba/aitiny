/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyJCEPlugin} from "./jce_plugin.js";

(function(window, tinymce) {
    'use strict';

    if (!tinymce || !tinymce.PluginManager) {
        console.error('TinyMCE not found or PluginManager not available');
        return;
    }

    tinymce.PluginManager.add("aitiny", function (editor)
    {
        return new AITinyJCEPlugin(editor);
    });
})(window, window.tinymce);
