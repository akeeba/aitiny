/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {AITinyPlugin} from "./plugin.js";

window.tinymce.PluginManager.add("aitiny", editor => AITinyPlugin(editor))