/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * The memory file controls of the user's own profile (AI Preferences tab of the backend user edit page).
 *
 * The Reset button fetches a fresh seed of the memory file (`sidecarMemory`, op `seed`) and puts it in the editor.
 * Nothing is saved until the profile is saved.
 */

/**
 * Returns Joomla's editor API, or null when it is not on the page.
 *
 * @returns {Promise<object|null>}
 */
const getJoomlaEditor = async () =>
{
    try
    {
        return (await import("editor-api")).JoomlaEditor ?? null;
    }
    catch (err)
    {
        return null;
    }
};

/**
 * Puts text in an editor: through Joomla's editor API when the editor is registered there, else in its textarea.
 *
 * @param {string} editorId The editor's ID.
 * @param {string} text     The text.
 */
const setEditorValue = async (editorId, text) =>
{
    const JoomlaEditor = await getJoomlaEditor();
    const instance     = JoomlaEditor ? JoomlaEditor.get(editorId) : null;

    if (instance)
    {
        instance.setValue(text);

        return;
    }

    const elTextarea = document.getElementById(editorId);

    if (elTextarea)
    {
        elTextarea.value = text;
        elTextarea.dispatchEvent(new Event("change", {bubbles: true}));
    }
};

/**
 * Returns the error message of a failed com_ajax response.
 *
 * @param {Response} response The response.
 * @returns {Promise<string>}
 */
const errorMessage = async (response) =>
{
    try
    {
        const json = await response.json();

        if (json?.message)
        {
            return json.message;
        }
    }
    catch (e)
    {
        // Not JSON.
    }

    return response.statusText || String(response.status);
};

/**
 * Fetches a fresh memory file seed.
 *
 * @param {string} endpoint The `sidecarMemory` endpoint.
 * @returns {Promise<string>}
 */
const fetchSeed = async (endpoint) =>
{
    const formData = new FormData();

    formData.append("op", "seed");
    formData.append(Joomla.getOptions("csrf.token"), 1);

    const response = await fetch(endpoint, {method: "POST", cache: "no-store", body: formData});

    if (!response.ok)
    {
        throw new Error(await errorMessage(response));
    }

    const json = await response.json();

    if (!json?.success)
    {
        throw new Error(json?.message || response.statusText);
    }

    const result = Array.isArray(json.data) ? json.data[0] : json.data;

    if (typeof result?.content !== "string")
    {
        throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_RESET_FAILED"));
    }

    return result.content;
};

/**
 * Handles a click on the Reset button.
 *
 * @param {MouseEvent} event The click.
 */
const onResetClick = async (event) =>
{
    const elButton = event.currentTarget;
    const elStatus = document.getElementById(elButton.getAttribute("aria-describedby") ?? "");
    const editorId = elButton.dataset.editor ?? "";
    const endpoint = elButton.dataset.endpoint ?? "";

    if (!editorId || !endpoint)
    {
        return;
    }

    if (!window.confirm(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_RESET_CONFIRM")))
    {
        return;
    }

    elButton.disabled = true;

    if (elStatus)
    {
        elStatus.textContent = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_RESET_LOADING");
    }

    try
    {
        await setEditorValue(editorId, await fetchSeed(endpoint));

        if (elStatus)
        {
            elStatus.textContent = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_RESET_DONE");
        }
    }
    catch (e)
    {
        const message = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_MEMORY_RESET_FAILED");

        if (elStatus)
        {
            elStatus.textContent = message;
        }

        Joomla.renderMessages({error: [`${message} ${e?.message ?? ""}`.trim()]});
    }
    finally
    {
        elButton.disabled = false;
    }
};

const init = () =>
{
    document.querySelectorAll(".aitiny-memory-reset-button").forEach(elButton =>
    {
        elButton.addEventListener("click", onResetClick);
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
