/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {buildMarkdownExport, slugify} from "./text.js";
import {formatDateTime} from "./ui.js";

/**
 * Downloads a conversation as a Markdown file, `<slugified-title>.md`.
 *
 * @param   {string} title
 * @param   {Array<{role: string, content: string, created?: string|null, attachments?: Array}>} messages
 * @returns {void}
 */
export function exportConversation(title, messages)
{
    const markdown = buildMarkdownExport({
        title,
        messages,
        labels:     {
            user:        Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_YOU"),
            assistant:   Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_AI"),
            attachments: Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ATTACHMENTS"),
        },
        formatDate: formatDateTime,
    });

    const filename = slugify(title, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_EXPORT_FILENAME") || "conversation")
                     + ".md";
    const url      = URL.createObjectURL(new Blob([markdown], {type: "text/markdown;charset=utf-8"}));
    const link     = document.createElement("a");

    link.href     = url;
    link.download = filename;
    link.hidden   = true;

    document.body.append(link);
    link.click();
    link.remove();

    // Give the browser time to start the download.
    setTimeout(() => URL.revokeObjectURL(url), 10000);
}
