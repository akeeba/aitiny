/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Entry point of the AI overlay ("sidecar"). Bundled as sidecar.bundle.js.
 */

import {SidecarOverlay} from "./sidecar/overlay.js";
import {AskTab} from "./sidecar/ask.js";
import {ImageTab} from "./sidecar/image.js";
import {ConversationsTab} from "./sidecar/conversations.js";

const bootSidecar = () =>
{
    const options = window.Joomla?.getOptions?.("plg_system_aitiny_sidecar");
    const root    = document.getElementById("aitiny-sidecar");

    // The server pushes the options, and renders the overlay, only for users who may use it.
    if (!options || !root || window.AITinySidecar)
    {
        return;
    }

    // Exposed for the browser tests and for other scripts that want to open the overlay.
    window.AITinySidecar = new SidecarOverlay(root, options, {
        ask:           AskTab,
        image:         ImageTab,
        conversations: ConversationsTab,
    });
};

if (document.readyState === "loading")
{
    document.addEventListener("DOMContentLoaded", bootSidecar);
}
else
{
    bootSidecar();
}
