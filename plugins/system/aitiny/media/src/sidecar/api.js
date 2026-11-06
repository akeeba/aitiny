/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {sprintf} from "sprintf-js";

/**
 * Calls the AI overlay's AJAX tasks (`sidecarAsk`, `sidecarConversations`, `sidecarImage`, `sidecarDream`,
 * `sidecarMemory`) through com_ajax.
 */
export class SidecarApi
{
    /**
     * Task name => endpoint URL.
     *
     * @type {Object<string, string>}
     */
    #endpoints = {};

    /**
     * @param {Object} options  The `plg_system_aitiny_sidecar` script options.
     */
    constructor(options)
    {
        const endpoints = options?.endpoints;

        this.#endpoints = endpoints && typeof endpoints === "object" ? endpoints : {};
    }

    /**
     * The endpoint URL of a task, e.g. to stream a reply through `AITinyAPI`.
     *
     * @param   {string} task  E.g. `sidecarAsk`.
     * @returns {string|null}
     */
    streamUrl(task)
    {
        return this.#endpoints[task] ?? null;
    }

    /**
     * POSTs an operation to a task and returns its result.
     *
     * Data values: arrays are sent as `name[]` (one field per item), plain objects as JSON, booleans as 1 / 0; null
     * and undefined are left out. Files: `{name: File|Blob|Array<File|Blob>}`; arrays are sent as `name[]`.
     *
     * @param   {string} task           The task, e.g. `sidecarConversations`.
     * @param   {string} op             The operation, e.g. `list`.
     * @param   {Object} data           Form fields.
     * @param   {Object} files          File fields.
     * @param   {Object} [init]         Extra options; `signal` (AbortSignal) is passed to fetch().
     * @returns {Promise<*>}  The operation's result: com_ajax's `data[0]`.
     * @throws  {Error}  With a message for people when the request or the operation fails.
     */
    async call(task, op, data = {}, files = {}, init = {})
    {
        const url = this.streamUrl(task);

        if (!url)
        {
            throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_NO_ENDPOINT"));
        }

        const formData = new FormData();

        formData.append("op", op);

        for (const [name, value] of Object.entries(data ?? {}))
        {
            this.#appendValue(formData, name, value);
        }

        for (const [name, value] of Object.entries(files ?? {}))
        {
            const list = Array.isArray(value) ? value : [value];

            list.filter(file => file instanceof Blob).forEach(file =>
            {
                formData.append(Array.isArray(value) ? name + "[]" : name, file, file.name ?? "blob");
            });
        }

        formData.append(Joomla.getOptions("csrf.token"), "1");

        const response = await fetch(url, {
            method:      "POST",
            cache:       "no-store",
            credentials: "same-origin",
            body:        formData,
            signal:      init?.signal,
        });

        let json = null;

        try
        {
            json = await response.json();
        }
        catch (e)
        {
            json = null;
        }

        if (!response.ok || json === null || json.success !== true)
        {
            const message = (json && typeof json.message === "string" && json.message !== "")
                ? json.message
                : (response.statusText || Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_RESPONSE"));

            if (response.ok && json?.success === false)
            {
                throw new Error(message);
            }

            // “Network error. HTTP 500: Some error description.”
            throw new Error(sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_HTTP"), response.status, message));
        }

        // com_ajax wraps the results of all plugins handling the event in an array; we are the only one.
        return Array.isArray(json.data) ? (json.data[0] ?? null) : (json.data ?? null);
    }

    /**
     * Appends one form value.
     *
     * @param {FormData} formData
     * @param {string}   name
     * @param {*}        value
     */
    #appendValue(formData, name, value)
    {
        if (value === null || value === undefined)
        {
            return;
        }

        if (Array.isArray(value))
        {
            value.forEach(item =>
            {
                if (item !== null && item !== undefined)
                {
                    formData.append(name + "[]", typeof item === "object" ? JSON.stringify(item) : String(item));
                }
            });

            return;
        }

        if (value instanceof Blob)
        {
            formData.append(name, value, value.name ?? "blob");

            return;
        }

        if (typeof value === "object")
        {
            formData.append(name, JSON.stringify(value));

            return;
        }

        if (typeof value === "boolean")
        {
            formData.append(name, value ? "1" : "0");

            return;
        }

        formData.append(name, String(value));
    }
}
