/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {SidecarTab} from "./tab.js";
import {getItem, setItem} from "./storage.js";

/**
 * localStorage keys of the remembered image options.
 *
 * Separate from the editor image modal's keys (`plg_system_aitiny_image_gen_*`), so the two don't overwrite each other.
 *
 * @type {{style: string, aspectRatio: string}}
 */
export const STORAGE_KEYS = {
    style:       "plg_system_aitiny.sidecar.image.style",
    aspectRatio: "plg_system_aitiny.sidecar.image.aspect",
};

/**
 * Returns a well-formed option list: `[{value, label}]`, values and labels as strings.
 *
 * @param   {*} list  An `options.image` list.
 * @returns {Array<{value: string, label: string}>}
 */
export function normaliseList(list)
{
    if (!Array.isArray(list))
    {
        return [];
    }

    return list
        .filter(item => item && typeof item === "object" && item.value !== undefined && item.value !== null)
        .map(item => ({value: String(item.value), label: String(item.label ?? item.value)}));
}

/**
 * Returns the first candidate value which is in the list, else the list's first value.
 *
 * @param   {Array<{value: string}>} list
 * @param   {...*}                   candidates  E.g. the stored value, then the configured default.
 * @returns {string}  Empty when the list is empty.
 */
export function pickValue(list, ...candidates)
{
    const values = list.map(item => item.value);

    for (const candidate of candidates)
    {
        if (typeof candidate === "string" && values.includes(candidate))
        {
            return candidate;
        }
    }

    return values[0] ?? "";
}

/**
 * Turns an image selected on the page into a reference image: its data URI when we could read it, else its URL.
 *
 * @param   {{src: string, dataUri: string|null}|null} image
 * @returns {{kind: string, value: string, preview: string, owned: boolean, src: string}|null}
 */
export function referenceFromPageImage(image)
{
    const src     = typeof image?.src === "string" ? image.src : "";
    const dataUri = typeof image?.dataUri === "string" && image.dataUri.startsWith("data:image/") ? image.dataUri : "";

    if (dataUri !== "")
    {
        return {kind: "dataUri", value: dataUri, preview: dataUri, owned: false, src};
    }

    if (src !== "")
    {
        return {kind: "path", value: src, preview: src, owned: false, src};
    }

    return null;
}

/**
 * The form fields which send a reference image to `sidecarImage op=generate`.
 *
 * @param   {{kind: string, value: string}|null} reference
 * @returns {Object}  One of `reference_token`, `reference_image` (data URI), `reference_image_path`; empty for none.
 */
export function referenceFields(reference)
{
    if (!reference || typeof reference.value !== "string" || reference.value === "")
    {
        return {};
    }

    switch (reference.kind)
    {
        case "token":
            return {reference_token: reference.value};

        case "dataUri":
            return {reference_image: reference.value};

        case "path":
            return {reference_image_path: reference.value};

        default:
            return {};
    }
}

/**
 * The AI overlay's Image tab: generate an image into a temporary file, then save it to the Media Manager, discard it,
 * try again, or edit it.
 *
 * Edit mode: a reference image (a previous result, a saved image, or an image selected on the page) is sent with the
 * prompt, which then describes the changes. Only when the image service can edit images (`options.image.img2img`).
 */
export class ImageTab extends SidecarTab
{
    /**
     * The `image` script options: {service, img2img, styles, aspectRatios, sizes, defaults}.
     *
     * @type {Object}
     */
    #imageOptions;

    /**
     * Elements, by name. Missing ones are null.
     *
     * @type {Object<string, HTMLElement|null>}
     */
    #el = {};

    /**
     * The current result: its temporary file's token (null once saved), its preview, and where it was saved.
     *
     * @type {{token: string|null, preview: string, prompt: string, saved: Object|null}|null}
     */
    #result = null;

    /**
     * The reference image of edit mode. `owned` references are temporary files of ours, discarded when no longer used.
     *
     * @type {{kind: string, value: string, preview: string, owned: boolean, src: string}|null}
     */
    #reference = null;

    /**
     * Aborts the running generate request.
     *
     * @type {AbortController|null}
     */
    #controller = null;

    /**
     * What is running: null, `generate` or `save`.
     *
     * @type {string|null}
     */
    #busy = null;

    /**
     * Counts generate requests, so the answer of a request the user walked away from is not shown.
     *
     * @type {number}
     */
    #run = 0;

    /**
     * @param {HTMLElement} panelEl
     * @param {Object}      options
     * @param {Object}      overlay
     */
    constructor(panelEl, options, overlay)
    {
        super(panelEl, options, overlay);

        this.#imageOptions = this.options.image && typeof this.options.image === "object" ? this.options.image : {};

        const find = selector => this.panel.querySelector(selector);

        this.#el = {
            newButton:       find('[data-action="new"]'),
            optionsButton:   find('[data-action="options"]'),
            optionsPanel:    find("[data-image-options]"),
            style:           find("[data-image-style]"),
            aspectRatio:     find("[data-image-aspect]"),
            size:            find("[data-image-size]"),
            sizeRow:         find("[data-image-size-row]"),
            reference:       find("[data-image-reference]"),
            referenceImg:    find("[data-image-reference-img]"),
            referenceCancel: find("[data-image-reference-cancel]"),
            promptLabel:     find("[data-image-prompt-label]"),
            prompt:          find("[data-image-prompt]"),
            promptHint:      find("[data-image-prompt-hint]"),
            generate:        find("[data-image-generate]"),
            stop:            find("[data-image-stop]"),
            spinner:         find("[data-image-spinner]"),
            status:          find("[data-image-status]"),
            error:           find("[data-image-error]"),
            result:          find("[data-image-result]"),
            preview:         find("[data-image-preview]"),
            saveForm:        find("[data-image-save-form]"),
            filename:        find("[data-image-filename]"),
            save:            find("[data-image-save]"),
            saved:           find("[data-image-saved]"),
            media:           find("[data-image-media]"),
            url:             find("[data-image-url]"),
            urlRow:          find("[data-image-url-row]"),
            discard:         find("[data-image-discard]"),
            retry:           find("[data-image-retry]"),
            edit:            find("[data-image-edit]"),
        };

        this.#fillOptions();
        this.#fillHint();
        this.#bindEvents();
        this.#render();
    }

    /**
     * Can the image service edit images?
     *
     * @returns {boolean}
     */
    get canEdit()
    {
        return this.#imageOptions.img2img === true;
    }

    /**
     * Receives what was selected on the page when the overlay opened: the first selected image becomes the reference
     * image of edit mode.
     *
     * @param {{markdown: string, text: string, images: Array<{src: string, dataUri: string|null}>}} selection
     */
    receiveSelection(selection)
    {
        if (!this.canEdit)
        {
            return;
        }

        const reference = referenceFromPageImage(Array.isArray(selection?.images) ? selection.images[0] : null);

        if (!reference)
        {
            return;
        }

        // Re-opening the overlay with the same image still selected must not throw away the work done on it.
        if (this.#reference && !this.#reference.owned && this.#reference.src === reference.src)
        {
            return;
        }

        // A new image to edit: start over.
        this.#startOver();
        this.#reference = reference;

        if (this.#el.prompt)
        {
            this.#el.prompt.value = "";
        }

        this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_EDIT_READY"));
        this.#render();
    }

    /**
     * Generates an image from the prompt (and the reference image, in edit mode).
     *
     * Any unsaved result is discarded first.
     *
     * @returns {Promise<void>}
     */
    async generate()
    {
        if (this.#busy)
        {
            return;
        }

        const prompt = (this.#el.prompt?.value ?? "").trim();

        if (prompt === "")
        {
            this.#setError(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_ERR_NO_PROMPT"));
            this.#el.prompt?.focus();

            return;
        }

        this.#dropResult();
        this.#setError(null);

        const run        = ++this.#run;
        const controller = new AbortController();

        this.#controller = controller;
        this.#busy       = "generate";

        const focusStop = document.activeElement === this.#el.generate;

        this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_GENERATING"));
        this.#render();

        if (focusStop)
        {
            this.#el.stop?.focus();
        }

        const data = {
            prompt,
            style:        this.#el.style?.value ?? "",
            aspect_ratio: this.#el.aspectRatio?.value ?? "",
            ...referenceFields(this.#reference),
        };

        if (this.#el.sizeRow && !this.#el.sizeRow.hidden)
        {
            data.size = this.#el.size?.value ?? "";
        }

        try
        {
            const result = await this.overlay.api.call("sidecarImage", "generate", data, {}, {signal: controller.signal});

            if (run !== this.#run)
            {
                // The user started over meanwhile.
                this.#discardToken(result?.token);

                return;
            }

            if (!result || typeof result.token !== "string" || typeof result.preview !== "string")
            {
                throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_RESPONSE"));
            }

            this.#result = {token: result.token, preview: result.preview, prompt, saved: null};

            if (this.#el.filename)
            {
                this.#el.filename.value = "";
            }

            this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_READY"));
        }
        catch (e)
        {
            if (run !== this.#run)
            {
                return;
            }

            if (controller.signal.aborted || e?.name === "AbortError")
            {
                this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_STOPPED"));
            }
            else
            {
                this.#setStatus("");
                this.#setError(e?.message || Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_RESPONSE"));
            }
        }
        finally
        {
            if (run === this.#run)
            {
                const focused = document.activeElement;

                this.#controller = null;
                this.#busy       = null;
                this.#render();

                // The Stop button is gone: keep the focus in the tab.
                if (focused === this.#el.stop || focused === document.body)
                {
                    (this.#result ? this.#el.filename : this.#el.prompt)?.focus();
                }
            }
        }
    }

    /**
     * Stops the running generate request.
     *
     * The server may still finish the image; its temporary file is deleted with the other stale ones after a day.
     *
     * @returns {void}
     */
    stop()
    {
        this.#controller?.abort();
    }

    /**
     * Starts over (New, Discard): stops generating, discards the temporary images, leaves edit mode, clears the prompt.
     *
     * @returns {void}
     */
    reset()
    {
        this.#startOver();

        if (this.#el.prompt)
        {
            this.#el.prompt.value = "";
        }

        this.#setStatus("");
        this.#render();
        this.#el.prompt?.focus();
    }

    /**
     * Discards the result and generates again with the same prompt.
     *
     * @returns {Promise<void>}
     */
    retry()
    {
        if (this.#result?.prompt && this.#el.prompt && this.#el.prompt.value.trim() === "")
        {
            this.#el.prompt.value = this.#result.prompt;
        }

        return this.generate();
    }

    /**
     * Edits the result: it becomes the reference image, and the prompt is cleared for the changes to make.
     *
     * @returns {void}
     */
    edit()
    {
        if (!this.canEdit || !this.#result || this.#busy)
        {
            return;
        }

        const result = this.#result;

        this.#dropReference();

        // A saved image is no longer a temporary file: refer to it by its Media URI.
        this.#reference = result.saved
            ? {kind: "path", value: result.saved.media, preview: result.preview, owned: false, src: ""}
            : {kind: "token", value: result.token, preview: result.preview, owned: true, src: ""};

        // Not discarded: its temporary file is now the reference image.
        this.#result = null;

        if (this.#el.prompt)
        {
            this.#el.prompt.value = "";
        }

        this.#setError(null);
        this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_EDIT_READY"));
        this.#render();
        this.#el.prompt?.focus();
    }

    /**
     * Leaves edit mode, keeping the prompt and the result.
     *
     * @returns {void}
     */
    cancelEdit()
    {
        if (this.#busy)
        {
            return;
        }

        this.#dropReference();
        this.#setStatus("");
        this.#render();
        this.#el.prompt?.focus();
    }

    /**
     * Saves the result to the Media Manager, then shows its Media URI and URL.
     *
     * @returns {Promise<void>}
     */
    async save()
    {
        if (this.#busy || !this.#result?.token || this.#result.saved)
        {
            return;
        }

        const result = this.#result;

        this.#busy = "save";
        this.#setError(null);
        this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_SAVING"));
        this.#render();

        try
        {
            const saved = await this.overlay.api.call("sidecarImage", "save", {
                token:    result.token,
                filename: (this.#el.filename?.value ?? "").trim(),
            });

            if (!saved || typeof saved.media !== "string" || saved.media === "")
            {
                throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_RESPONSE"));
            }

            // The server deleted the temporary file.
            result.token = null;
            result.saved = {
                media:         saved.media,
                url:           typeof saved.url === "string" ? saved.url : "",
                mediaFieldUri: typeof saved.mediaFieldUri === "string" ? saved.mediaFieldUri : "",
            };

            if (this.#result === result)
            {
                this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_SAVED"));
            }
        }
        catch (e)
        {
            // Unless the user started over meanwhile.
            if (this.#result === result)
            {
                this.#setStatus("");
                this.#setError(e?.message || Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_RESPONSE"));
            }
        }
        finally
        {
            if (this.#busy === "save")
            {
                this.#busy = null;
            }

            this.#render();
        }

        if (result.saved && this.#result === result)
        {
            this.#el.media?.focus();
            this.#el.media?.select();
        }
    }

    /**
     * Shows or hides the options.
     *
     * @param   {boolean|null} [show]  Null toggles.
     * @returns {void}
     */
    toggleOptions(show = null)
    {
        const panel  = this.#el.optionsPanel;
        const button = this.#el.optionsButton;

        if (!panel)
        {
            return;
        }

        show         = show ?? panel.hidden;
        panel.hidden = !show;

        button?.setAttribute("aria-expanded", show ? "true" : "false");
        button?.classList.toggle("active", show);

        if (show)
        {
            panel.querySelector("select:not([disabled])")?.focus();
        }
    }

    /**
     * Stops generating and discards the temporary images: the result, and the reference image if it's one of ours.
     *
     * @returns {void}
     */
    #startOver()
    {
        // Whatever a running request returns is discarded when it arrives.
        this.#run++;
        this.#controller?.abort();
        this.#controller = null;
        this.#busy       = null;

        this.#dropResult();
        this.#dropReference();
        this.#setError(null);

        if (this.#el.filename)
        {
            this.#el.filename.value = "";
        }
    }

    /**
     * Forgets the result, discarding its temporary file unless it was saved.
     *
     * @returns {void}
     */
    #dropResult()
    {
        if (this.#result && !this.#result.saved)
        {
            this.#discardToken(this.#result.token);
        }

        this.#result = null;
    }

    /**
     * Leaves edit mode, discarding the reference image's temporary file when it's one of ours.
     *
     * @returns {void}
     */
    #dropReference()
    {
        if (this.#reference?.owned && this.#reference.kind === "token")
        {
            this.#discardToken(this.#reference.value);
        }

        this.#reference = null;
    }

    /**
     * Deletes a temporary image on the server. Fire and forget: stale files are deleted after a day anyway.
     *
     * @param   {string|null|undefined} token
     * @returns {void}
     */
    #discardToken(token)
    {
        if (typeof token !== "string" || token === "")
        {
            return;
        }

        this.overlay?.api?.call("sidecarImage", "discard", {token}).catch(() => {});
    }

    /**
     * Fills in the style, aspect ratio and size lists, and selects the remembered or default values.
     *
     * @returns {void}
     */
    #fillOptions()
    {
        const defaults = this.#imageOptions.defaults ?? {};
        const lists    = [
            [this.#el.style, normaliseList(this.#imageOptions.styles), STORAGE_KEYS.style, defaults.style],
            [this.#el.aspectRatio, normaliseList(this.#imageOptions.aspectRatios), STORAGE_KEYS.aspectRatio, defaults.aspectRatio],
            [this.#el.size, normaliseList(this.#imageOptions.sizes), null, defaults.size],
        ];

        for (const [select, list, storageKey, fallback] of lists)
        {
            if (!select)
            {
                continue;
            }

            select.replaceChildren(...list.map(item => new Option(item.label, item.value)));
            select.value = pickValue(list, storageKey ? getItem(storageKey, null) : null, fallback ?? "");

            if (storageKey)
            {
                select.addEventListener("change", () => setItem(storageKey, select.value));
            }
        }

        // The image model takes no size: the server sends no sizes.
        if (this.#el.sizeRow)
        {
            this.#el.sizeRow.hidden = normaliseList(this.#imageOptions.sizes).length === 0;
        }
    }

    /**
     * Shows the keyboard shortcut which generates the image.
     *
     * @returns {void}
     */
    #fillHint()
    {
        if (!this.#el.promptHint)
        {
            return;
        }

        const isMac = /Mac|iPhone|iPad|iPod/i.test(navigator.userAgentData?.platform ?? navigator.platform ?? "");
        const keys  = isMac ? "⌘+Enter" : "Ctrl+Enter";

        this.#el.promptHint.textContent = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_HINT").replace("%s", () => keys);
    }

    /**
     * Binds the event handlers.
     *
     * @returns {void}
     */
    #bindEvents()
    {
        const on = (el, type, handler) => el?.addEventListener(type, handler);

        on(this.#el.newButton, "click", () => this.reset());
        on(this.#el.optionsButton, "click", () => this.toggleOptions());
        on(this.#el.generate, "click", () => this.generate());
        on(this.#el.stop, "click", () => this.stop());
        on(this.#el.save, "click", () => this.save());
        on(this.#el.discard, "click", () => this.reset());
        on(this.#el.retry, "click", () => this.retry());
        on(this.#el.edit, "click", () => this.edit());
        on(this.#el.referenceCancel, "click", () => this.cancelEdit());

        // Ctrl+Enter (Cmd+Enter on macOS) generates; Enter alone is a new line.
        on(this.#el.prompt, "keydown", event =>
        {
            if (event.key === "Enter" && (event.ctrlKey || event.metaKey) && !event.altKey && !event.isComposing)
            {
                event.preventDefault();
                this.generate();
            }
        });

        on(this.#el.filename, "keydown", event =>
        {
            if (event.key === "Enter" && !event.isComposing)
            {
                event.preventDefault();
                this.save();
            }
        });

        this.panel.querySelectorAll("[data-image-copy]").forEach(button =>
        {
            button.addEventListener("click", () =>
            {
                const input = button.dataset.imageCopy === "url" ? this.#el.url : this.#el.media;

                this.#copy(input);
            });
        });
    }

    /**
     * Copies a read-only field's value to the clipboard.
     *
     * @param   {HTMLInputElement|null} input
     * @returns {Promise<void>}
     */
    async #copy(input)
    {
        const text = input?.value ?? "";

        if (text === "")
        {
            return;
        }

        let copied = false;

        try
        {
            await navigator.clipboard.writeText(text);

            copied = true;
        }
        catch (e)
        {
            // Not a secure context, or no permission: the old way.
            try
            {
                input.focus();
                input.select();

                copied = document.execCommand("copy");
            }
            catch (e2)
            {
                copied = false;
            }
        }

        this.overlay?.toast?.(
            copied
                ? Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_COPIED")
                : Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_COPY_FAILED"),
            copied ? "success" : "warning"
        );
    }

    /**
     * Shows a status message, announced to screen readers. Empty hides it.
     *
     * @param   {string} message
     * @returns {void}
     */
    #setStatus(message)
    {
        if (this.#el.status)
        {
            this.#el.status.textContent = message ?? "";
        }
    }

    /**
     * Shows an error message in the tab. Null hides it.
     *
     * @param   {string|null} message
     * @returns {void}
     */
    #setError(message)
    {
        if (!this.#el.error)
        {
            if (message)
            {
                this.overlay?.toast?.(message, "danger");
            }

            return;
        }

        this.#el.error.textContent = message ?? "";
        this.#el.error.hidden      = !message;
    }

    /**
     * Updates the elements from the state.
     *
     * @returns {void}
     */
    #render()
    {
        const el         = this.#el;
        const generating = this.#busy === "generate";
        const busy       = this.#busy !== null;
        const result     = this.#result;
        const reference  = this.#reference;
        const setHidden  = (element, hidden) =>
        {
            if (element)
            {
                element.hidden = hidden;
            }
        };
        const setDisabled = (element, disabled) =>
        {
            if (element)
            {
                element.disabled = disabled;
            }
        };

        // Generate / Stop
        setHidden(el.generate, generating);
        setDisabled(el.generate, busy);
        setHidden(el.stop, !generating);
        setHidden(el.spinner, !busy);

        if (el.prompt)
        {
            el.prompt.readOnly = generating;
        }

        [el.style, el.aspectRatio, el.size].forEach(select => setDisabled(select, generating));

        // Edit mode
        setHidden(el.reference, !reference);
        setDisabled(el.referenceCancel, busy);

        if (el.referenceImg)
        {
            if (reference)
            {
                el.referenceImg.src = reference.preview;
                el.referenceImg.alt = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_REFERENCE_ALT");
            }
            else
            {
                el.referenceImg.removeAttribute("src");
            }
        }

        if (el.promptLabel)
        {
            el.promptLabel.textContent = reference
                ? Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_PROMPT_EDIT")
                : Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_PROMPT");
        }

        // Result
        setHidden(el.result, !result);
        el.result?.setAttribute("aria-busy", busy ? "true" : "false");

        if (el.preview)
        {
            if (result)
            {
                el.preview.src = result.preview;
                el.preview.alt = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_PREVIEW_ALT")
                    .replace("%s", () => result.prompt);
            }
            else
            {
                el.preview.removeAttribute("src");
                el.preview.alt = "";
            }
        }

        const saved = result?.saved ?? null;

        setHidden(el.saveForm, !result || !!saved);
        setHidden(el.saved, !saved);
        setDisabled(el.save, busy);
        setDisabled(el.filename, busy);

        if (el.media)
        {
            el.media.value = saved?.media ?? "";
        }

        if (el.url)
        {
            el.url.value = saved?.url ?? "";
        }

        setHidden(el.urlRow, !saved?.url);

        [el.discard, el.retry, el.edit].forEach(button => setDisabled(button, busy));
        setHidden(el.edit, !this.canEdit);
    }
}
