/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

var JoomlaEditor = null;

try {
    const mod = await import("editor-api");
    JoomlaEditor = mod.JoomlaEditor;
} catch (err) {
    JoomlaEditor = null;
}

import {AITinyAPI} from "./api";
import DOMPurify from 'dompurify';

/**
 * Handles the click event on the "Auto-fill Meta" button.
 *
 * Reads the article title, body content, and custom fields, sends them to the AI service,
 * and populates the meta description and meta keywords fields with the response.
 *
 * @param {Event} event - The click event triggered on the button.
 * @returns {Promise<void>}
 */
const onMetagenButtonClick = async (event) =>
{
    const elButton       = event.currentTarget;
    const editorFieldIds = (elButton.dataset["editorfields"] ?? "").split(",").filter(Boolean);
    const metadescId     = elButton.dataset["metadescField"] ?? "";
    const metakeyId      = elButton.dataset["metakeyField"] ?? "";
    const titleFieldId   = elButton.dataset["titleField"] ?? "";

    const elMetadesc = metadescId ? document.getElementById(metadescId) : null;
    const elMetakey  = metakeyId ? document.getElementById(metakeyId) : null;

    if (!elMetadesc && !elMetakey)
    {
        return;
    }

    // Confirm overwrite if fields already have values
    if ((elMetadesc?.value?.trim() || elMetakey?.value?.trim()))
    {
        if (!confirm(Joomla.Text._("PLG_SYSTEM_AITINY_FE_METAGEN_CONFIRM_OVERWRITE")))
        {
            return;
        }
    }

    // Get article title
    const elTitle    = titleFieldId ? document.getElementById(titleFieldId) : null;
    const titleText  = elTitle?.value?.trim() ?? "";

    // Get article body from editor(s), stripped of HTML
    let editorTexts = [];

    if (JoomlaEditor)
    {
        editorTexts = editorFieldIds
            .map(editorid => JoomlaEditor.get(editorid)?.getValue() ?? null)
            .filter(text => text !== null);
    }

    const bodyText = DOMPurify.sanitize(editorTexts.join("\n\n"), {ALLOWED_TAGS: []}).trim();

    if (!titleText && !bodyText)
    {
        alert(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT"));

        return;
    }

    // Collect custom fields from the form
    const customFields = collectCustomFields();

    // Build prompt array: [title, body, customFields (if any)]
    const prompt = [];

    if (titleText)
    {
        prompt.push("Article title: " + titleText);
    }

    if (bodyText)
    {
        prompt.push("Article content: " + bodyText);
    }

    if (customFields)
    {
        prompt.push("Custom fields (additional context): " + customFields);
    }

    // Disable button, show loading state
    elButton.disabled = true;
    const originalHTML = elButton.innerHTML;
    elButton.innerHTML =
        '<span class="fas fa-fw fa-spinner fa-spin me-2" aria-hidden="true"></span>' +
        Joomla.Text._("PLG_SYSTEM_AITINY_FE_METAGEN_LOADING");

    const options = Joomla.getOptions("plg_system_aitiny");
    const api     = new AITinyAPI(options, {
        nonStreamingResponse: (data) =>
        {
            const result = Array.isArray(data) ? data[0] : data;

            if (elMetadesc && result?.metaDescription)
            {
                elMetadesc.value = result.metaDescription;
                elMetadesc.dispatchEvent(new Event("change", {bubbles: true}));
            }

            if (elMetakey && result?.metaKeywords)
            {
                elMetakey.value = result.metaKeywords;
                elMetakey.dispatchEvent(new Event("change", {bubbles: true}));
            }

            // Restore button state
            elButton.disabled  = false;
            elButton.innerHTML = originalHTML;
        },
    });

    api.setCleanText(false);

    try
    {
        await api.generateMeta(prompt);
    }
    catch (error)
    {
        alert(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER") + "\n" + error.message);

        elButton.disabled  = false;
        elButton.innerHTML = originalHTML;
    }
};

/**
 * Collects custom field names and values from the article edit form.
 *
 * Targets input, select, and textarea elements within #jform_com_fields,
 * which is the standard container for Joomla custom fields.
 *
 * @returns {string} A JSON string of custom field name-value pairs, or empty string if none found.
 */
const collectCustomFields = () =>
{
    const container = document.getElementById("jform_com_fields");

    if (!container)
    {
        return "";
    }

    const fields = {};
    const elements = container.querySelectorAll("input, select, textarea");

    elements.forEach(el =>
    {
        // Skip hidden inputs, buttons, and empty values
        if (el.type === "hidden" || el.type === "button" || el.type === "submit")
        {
            return;
        }

        // For checkboxes and radios, only capture if checked
        if ((el.type === "checkbox" || el.type === "radio") && !el.checked)
        {
            return;
        }

        const value = el.value?.trim();

        if (!value)
        {
            return;
        }

        // Extract a readable field name from the name attribute or label
        const label = el.closest(".control-group")?.querySelector("label")?.textContent?.trim()
            || el.name || el.id;

        if (label)
        {
            fields[label] = value;
        }
    });

    if (Object.keys(fields).length === 0)
    {
        return "";
    }

    return JSON.stringify(fields);
};

// Initialise after the DOM is ready
const init = () =>
{
    const options = Joomla.getOptions("plg_system_aitiny");

    if (!options?.metagen)
    {
        return;
    }

    [].slice.call(document.querySelectorAll("button.aitinybtn-metagen"))
      .forEach(button => {
          console.log(button);
          button.addEventListener("click", onMetagenButtonClick)
      });
};

if (document.readyState === "loading")
{
    document.addEventListener("DOMContentLoaded", init);
}
else
{
    init();
}
