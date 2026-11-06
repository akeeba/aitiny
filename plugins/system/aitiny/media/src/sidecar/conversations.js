/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {sprintf} from "sprintf-js";
import {SidecarTab} from "./tab.js";
import {pageList, parseOrdering} from "./text.js";
import {alertBox, el, formatDateTime, icon, memoryNotice, toast} from "./ui.js";

/**
 * The AI overlay's Conversations tab: the user's saved conversations, searchable, sortable and paginated.
 *
 * Only present when conversations are saved. Clicking a conversation loads it in the Ask tab.
 */
export class ConversationsTab extends SidecarTab
{
    /**
     * The tab's elements, by role. Missing ones are null.
     *
     * @type {Object<string, HTMLElement|null>}
     */
    #els = {};

    /** @type {boolean} */
    #ready = false;

    /**
     * The current page, 1-based.
     *
     * @type {number}
     */
    #page = 1;

    /**
     * The applied search: what was in the search box when the search button was last used.
     *
     * @type {string}
     */
    #search = "";

    /** @type {{ordering: string, direction: string}} */
    #ordering = parseOrdering("");

    /**
     * The page size the server uses (Global Configuration's list limit, unless asked otherwise).
     *
     * @type {number}
     */
    #limit = 20;

    /** @type {number} */
    #total = 0;

    /**
     * Incremented with every list request; only the newest one's result is shown.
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

        const find = selector => this.panel.querySelector(selector);

        this.#els = {
            searchForm: find("[data-conv-search-form]"),
            search:     find("[data-conv-search]"),
            ordering:   find("[data-conv-ordering]"),
            deleteAll:  find("[data-conv-delete-all]"),
            notices:    find("[data-conv-notices]"),
            status:     find("[data-conv-status]"),
            list:       find("[data-conv-list]"),
            pagination: find("[data-conv-pagination]"),
        };

        this.#ready = !!this.#els.list;

        if (!this.#ready)
        {
            console.error("AITiny overlay: the Conversations tab's markup is incomplete.");

            return;
        }

        this.#bindEvents();
    }

    /**
     * Shows the tab and reloads the list.
     *
     * @inheritDoc
     */
    activate()
    {
        super.activate();

        if (this.#ready)
        {
            this.refresh();
        }
    }

    /**
     * Reloads the current page of the list.
     *
     * @returns {Promise<void>}
     */
    async refresh()
    {
        if (!this.#ready)
        {
            return;
        }

        const run = ++this.#run;

        this.#els.list.setAttribute("aria-busy", "true");
        this.#setStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_LOADING"));

        let result;

        try
        {
            // No limit: the server uses Global Configuration's list limit.
            result = await this.overlay.api.call("sidecarConversations", "list", {
                page:      this.#page,
                search:    this.#search,
                ordering:  this.#ordering.ordering,
                direction: this.#ordering.direction,
            });
        }
        catch (e)
        {
            if (run === this.#run)
            {
                this.#els.list.removeAttribute("aria-busy");
                this.#setStatus(e.message, true);
            }

            return;
        }

        if (run !== this.#run)
        {
            return;
        }

        const items = Array.isArray(result?.items) ? result.items : [];

        this.#total = Math.max(0, parseInt(result?.total ?? 0, 10) || 0);
        this.#limit = Math.max(1, parseInt(result?.limit ?? this.#limit, 10) || this.#limit);

        // The page emptied (e.g. its last conversation was deleted): show the last page there is.
        const lastPage = Math.max(1, Math.ceil(this.#total / this.#limit));

        if (items.length === 0 && this.#page > lastPage)
        {
            this.#page = lastPage;

            return this.refresh();
        }

        this.#els.list.removeAttribute("aria-busy");
        this.#renderItems(items);
        this.#renderPagination();
        this.#renderStatus(items.length);

        if (this.#els.deleteAll)
        {
            this.#els.deleteAll.disabled = this.#total === 0 && this.#search === "";
        }
    }

    /**
     * Binds the event handlers.
     *
     * @returns {void}
     */
    #bindEvents()
    {
        const {searchForm, search, ordering, deleteAll} = this.#els;

        // The search applies only when asked: the magnifier button, or Enter in the box.
        searchForm?.addEventListener("submit", event =>
        {
            event.preventDefault();

            this.#search = (search?.value ?? "").trim();
            this.#page   = 1;
            this.refresh();
        });

        ordering?.addEventListener("change", () =>
        {
            this.#ordering = parseOrdering(ordering.value);
            this.#page     = 1;
            this.refresh();
        });

        deleteAll?.addEventListener("click", () => this.#deleteAll());
    }

    /**
     * Renders the conversations of the page.
     *
     * @param   {Array<{id: number, title: string, created: string, modified: string}>} items
     * @returns {void}
     */
    #renderItems(items)
    {
        const currentId = this.overlay.tab("ask")?.conversationId ?? 0;

        this.#els.list.replaceChildren(...items.map(item =>
        {
            const id    = parseInt(item?.id ?? 0, 10) || 0;
            const title = typeof item?.title === "string" && item.title !== ""
                ? item.title
                : Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_NEW_CONVERSATION");
            const meta  = [];

            if (item?.modified)
            {
                meta.push(sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_LAST_MESSAGE"), formatDateTime(item.modified)));
            }

            if (item?.created)
            {
                meta.push(sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_CREATED"), formatDateTime(item.created)));
            }

            const open = el("button", {
                className: "aitiny-sidecar-conversation-open",
                attrs:     {type: "button", "aria-current": id === currentId ? "true" : null},
            }, [
                el("span", {className: "aitiny-sidecar-conversation-title", text: title}),
                el("small", {className: "aitiny-sidecar-conversation-meta text-body-secondary", text: meta.join(" · ")}),
            ]);

            const label  = sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DELETE_CONVERSATION"), title);
            const remove = el("button", {
                className: "btn btn-sm btn-danger aitiny-sidecar-conversation-delete",
                attrs:     {type: "button", title: label, "aria-label": label},
            }, [icon("trash")]);

            open.addEventListener("click", () => this.#open(id));
            remove.addEventListener("click", () => this.#delete(id, remove));

            return el("li", {
                className: "aitiny-sidecar-conversation" + (id === currentId ? " is-current" : ""),
                attrs:     {"data-id": id},
            }, [open, remove]);
        }));
    }

    /**
     * Renders the pagination bar.
     *
     * @returns {void}
     */
    #renderPagination()
    {
        const nav = this.#els.pagination;

        if (!nav)
        {
            return;
        }

        const totalPages = Math.ceil(this.#total / this.#limit);

        if (totalPages <= 1)
        {
            nav.hidden = true;
            nav.replaceChildren();

            return;
        }

        const pageItem = (page, content, {label = null, active = false, disabled = false} = {}) =>
        {
            const button = el("button", {
                className: "page-link",
                attrs:     {
                    type:           "button",
                    "aria-label":   label,
                    "aria-current": active ? "page" : null,
                    disabled:       disabled,
                },
            }, [content]);

            button.addEventListener("click", async () =>
            {
                if (page === this.#page)
                {
                    return;
                }

                this.#page = page;

                await this.refresh();

                // The pagination was redrawn: continue from the top of the new page.
                this.#els.list.querySelector(".aitiny-sidecar-conversation-open")?.focus();
            });

            return el("li", {className: "page-item" + (active ? " active" : "") + (disabled ? " disabled" : "")}, [button]);
        };

        const items = [
            pageItem(this.#page - 1, icon("angle-left"), {
                label:    Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_PREVIOUS_PAGE"),
                disabled: this.#page <= 1,
            }),
        ];

        for (const page of pageList(this.#page, totalPages))
        {
            if (page === null)
            {
                items.push(el("li", {className: "page-item disabled"}, [
                    el("span", {className: "page-link", text: "…", attrs: {"aria-hidden": "true"}}),
                ]));

                continue;
            }

            items.push(pageItem(page, String(page), {
                label:  sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_PAGE"), page),
                active: page === this.#page,
            }));
        }

        items.push(pageItem(this.#page + 1, icon("angle-right"), {
            label:    Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_NEXT_PAGE"),
            disabled: this.#page >= totalPages,
        }));

        nav.replaceChildren(el("ul", {className: "pagination pagination-sm"}, items));
        nav.hidden = false;
    }

    /**
     * Shows what the list holds.
     *
     * @param   {number} count  Conversations on this page.
     * @returns {void}
     */
    #renderStatus(count)
    {
        if (count === 0)
        {
            this.#setStatus(Joomla.Text._(this.#search !== ""
                ? "PLG_SYSTEM_AITINY_SIDECAR_JS_NO_RESULTS"
                : "PLG_SYSTEM_AITINY_SIDECAR_JS_NO_CONVERSATIONS"));

            return;
        }

        const from = (this.#page - 1) * this.#limit + 1;

        this.#setStatus(sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_LIST_SUMMARY"), from, from + count - 1, this.#total));
    }

    /**
     * @param   {string}  message
     * @param   {boolean} [isError]
     * @returns {void}
     */
    #setStatus(message, isError = false)
    {
        const status = this.#els.status;

        if (!status)
        {
            if (isError)
            {
                toast(this.overlay, message, "danger");
            }

            return;
        }

        if (isError)
        {
            status.replaceChildren(alertBox(message));

            return;
        }

        status.textContent = message;
    }

    /**
     * Loads a conversation in the Ask tab and shows it.
     *
     * @param   {number} id
     * @returns {void}
     */
    #open(id)
    {
        const ask = this.overlay.tab("ask");

        if (!ask || !(id > 0))
        {
            return;
        }

        this.#els.notices?.replaceChildren();
        this.overlay.showTab("ask");
        ask.loadConversation?.(id);
    }

    /**
     * Deletes a conversation; no confirmation.
     *
     * @param   {number}            id
     * @param   {HTMLButtonElement} button
     * @returns {Promise<void>}
     */
    async #delete(id, button)
    {
        button.disabled = true;

        let result;

        try
        {
            result = await this.overlay.api.call("sidecarConversations", "delete", {id});
        }
        catch (e)
        {
            button.disabled = false;
            toast(this.overlay, e.message, "danger");

            return;
        }

        // Keep the focus in the list: on the next conversation, else the previous one, else the search box.
        const row  = button.closest("li");
        const next = row?.nextElementSibling ?? row?.previousElementSibling ?? null;
        const nextId = next?.dataset?.id ?? null;

        this.overlay.tab("ask")?.conversationDeleted?.(id, !!result?.hadProcessed);
        this.#els.notices?.replaceChildren();

        if (result?.hadProcessed)
        {
            this.#els.notices?.append(memoryNotice(this.options.profileUrl));
        }

        toast(this.overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DELETED"), "success");

        await this.refresh();

        const target = nextId !== null
            ? this.#els.list.querySelector(`li[data-id="${CSS.escape(nextId)}"] .aitiny-sidecar-conversation-open`)
            : null;

        (target ?? this.#els.list.querySelector(".aitiny-sidecar-conversation-open") ?? this.#els.search)?.focus();
    }

    /**
     * Deletes all the user's conversations, after confirmation.
     *
     * @returns {Promise<void>}
     */
    async #deleteAll()
    {
        // eslint-disable-next-line no-alert
        if (!window.confirm(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DELETE_ALL_CONFIRM")))
        {
            return;
        }

        let result;

        try
        {
            result = await this.overlay.api.call("sidecarConversations", "deleteAll");
        }
        catch (e)
        {
            toast(this.overlay, e.message, "danger");

            return;
        }

        this.overlay.tab("ask")?.allConversationsDeleted?.();
        this.#els.notices?.replaceChildren();

        if (result?.hadProcessed)
        {
            this.#els.notices?.append(memoryNotice(this.options.profileUrl));
        }

        toast(
            this.overlay,
            sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DELETED_ALL"), parseInt(result?.deleted ?? 0, 10) || 0),
            "success"
        );

        this.#page = 1;

        await this.refresh();

        this.#els.search?.focus();
    }
}
