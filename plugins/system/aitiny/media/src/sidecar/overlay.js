/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {SidecarApi} from "./api.js";
import {captureSelection} from "./selection.js";
import {formatShortcut, matchesShortcut, parseShortcut} from "./shortcuts.js";
import {getItem, setItem} from "./storage.js";
import {SidecarTab} from "./tab.js";

/**
 * localStorage key of the last active tab.
 *
 * @type {string}
 */
const TAB_STORAGE_KEY = "plg_system_aitiny.sidecar.tab";

/**
 * Shortcuts which show a tab, and the tab they show.
 *
 * @type {Object<string, string>}
 */
const TAB_SHORTCUTS = {ask: "ask", image: "image", conversations: "conversations"};

/**
 * Shortcuts which run an action of the active tab.
 *
 * @type {string[]}
 */
const ACTION_SHORTCUTS = ["new", "delete", "options"];

/**
 * Selector of the buttons opening and closing the overlay (the status bar button, and Atum's copy of it in the
 * "more" dropdown of narrow screens).
 *
 * @type {string}
 */
const TOGGLE_SELECTOR = "[data-aitiny-sidecar-toggle]";

/**
 * How long a toast stays on screen, in milliseconds.
 *
 * @type {number}
 */
const TOAST_DURATION = 6000;

/**
 * The AI overlay ("sidecar"): a right-side, non-modal dialog with tabs.
 */
export class SidecarOverlay
{
    /**
     * Talks to the overlay's AJAX tasks.
     *
     * @type {SidecarApi}
     */
    api;

    /** @type {HTMLElement} */
    #root;

    /** @type {Object} */
    #options;

    /**
     * Tab name => tab object, in page order.
     *
     * @type {Map<string, SidecarTab>}
     */
    #tabs = new Map();

    /**
     * Tab name => its tab button.
     *
     * @type {Map<string, HTMLElement>}
     */
    #tabButtons = new Map();

    /** @type {string|null} */
    #activeTab = null;

    /**
     * Where the focus was before the overlay opened.
     *
     * @type {HTMLElement|null}
     */
    #opener = null;

    /**
     * Parsed shortcuts, by name. Disabled or invalid shortcuts are null.
     *
     * @type {Object<string, Object|null>}
     */
    #shortcuts = {};

    /**
     * Selection captured on the toggle button's pointerdown, used by the click that follows.
     *
     * @type {Object|null}
     */
    #pendingSelection = null;

    /** @type {HTMLElement|null} */
    #toastRegion = null;

    /** @type {number|null} */
    #offsetFrame = null;

    /**
     * @param {HTMLElement} root        The overlay element (`#aitiny-sidecar`).
     * @param {Object}      options     The `plg_system_aitiny_sidecar` script options.
     * @param {Object}      tabClasses  Tab name => SidecarTab subclass.
     */
    constructor(root, options, tabClasses = {})
    {
        this.#root        = root;
        this.#options     = options ?? {};
        this.api          = new SidecarApi(this.#options);
        this.#toastRegion = root.querySelector(".aitiny-sidecar-toasts");

        this.#parseShortcuts();
        this.#createTabs(tabClasses);
        this.#bindEvents();
        this.#decorateToggles();
    }

    /**
     * Is the overlay open?
     *
     * @returns {boolean}
     */
    isOpen()
    {
        return !this.#root.hidden;
    }

    /**
     * Returns a tab object.
     *
     * @param   {string} name  `ask`, `image` or `conversations`.
     * @returns {SidecarTab|null}
     */
    tab(name)
    {
        return this.#tabs.get(name) ?? null;
    }

    /**
     * Opens the overlay.
     *
     * @param   {Object}           [args]
     * @param   {HTMLElement|null} [args.opener]     Where to return the focus on close; default: the focused element.
     * @param   {Object|null}      [args.selection]  The page selection to hand to the tabs.
     * @param   {string|null}      [args.tab]        The tab to show; default: the last one used.
     * @returns {void}
     */
    open({opener = null, selection = null, tab = null} = {})
    {
        if (this.isOpen())
        {
            this.#deliverSelection(selection);
            this.showTab(tab ?? this.#activeTab ?? this.#defaultTab());

            return;
        }

        const focused = document.activeElement;
        this.#opener  = opener ?? (focused && focused !== document.body && !this.#root.contains(focused) ? focused : null);

        this.#updateOffset();
        this.#root.hidden = false;
        this.#setToggleState(true);

        window.addEventListener("scroll", this.#scheduleOffset, {passive: true});
        window.addEventListener("resize", this.#scheduleOffset, {passive: true});

        this.#deliverSelection(selection);

        const name      = tab ?? this.#defaultTab();
        this.#activeTab = null;

        if (!this.showTab(name))
        {
            this.#root.focus();
        }

        // Dream may run when the overlay opens. Fire and forget: the server decides, and never reports errors.
        if (this.#options.dreamOnOverlay)
        {
            this.api.call("sidecarDream", "step").catch(() => {});
        }

        this.#root.dispatchEvent(new CustomEvent("aitiny-sidecar:open", {bubbles: true}));
    }

    /**
     * Closes the overlay.
     *
     * The focus returns to where it was before opening, when it was inside the overlay (or nowhere) at the time.
     *
     * @returns {void}
     */
    close()
    {
        if (!this.isOpen())
        {
            return;
        }

        const focused     = document.activeElement;
        const focusInside = !focused || focused === document.body || this.#root.contains(focused);

        this.tab(this.#activeTab)?.deactivate();

        this.#root.hidden = true;
        this.#setToggleState(false);

        window.removeEventListener("scroll", this.#scheduleOffset);
        window.removeEventListener("resize", this.#scheduleOffset);

        if (focusInside)
        {
            this.#restoreFocus();
        }

        this.#opener = null;

        this.#root.dispatchEvent(new CustomEvent("aitiny-sidecar:close", {bubbles: true}));
    }

    /**
     * Opens the overlay if closed, closes it if open.
     *
     * @param   {Object} [args]  See open().
     * @returns {void}
     */
    toggle(args = {})
    {
        this.isOpen() ? this.close() : this.open(args);
    }

    /**
     * Shows a tab, opening the overlay if needed, and moves the focus into it.
     *
     * @param   {string} name  `ask`, `image` or `conversations`.
     * @returns {boolean}  False if there is no such tab.
     */
    showTab(name)
    {
        const tab = this.tab(name);

        if (!tab)
        {
            return false;
        }

        if (!this.isOpen())
        {
            this.open({tab: name});

            return true;
        }

        if (this.#activeTab !== name)
        {
            this.tab(this.#activeTab)?.deactivate();

            for (const [tabName, tabObject] of this.#tabs)
            {
                const selected = tabName === name;
                const button   = this.#tabButtons.get(tabName);

                tabObject.panel.hidden = !selected;

                if (button)
                {
                    button.setAttribute("aria-selected", selected ? "true" : "false");
                    button.tabIndex = selected ? 0 : -1;
                    button.classList.toggle("active", selected);
                }
            }

            this.#activeTab = name;
            setItem(TAB_STORAGE_KEY, name);
        }

        tab.activate();

        return true;
    }

    /**
     * Shows a short message, announced to screen readers, which goes away by itself.
     *
     * @param   {string} message
     * @param   {string} [type]  `info`, `success`, `warning`, `danger` (or `error`).
     * @returns {void}
     */
    toast(message, type = "info")
    {
        if (!this.#toastRegion || typeof message !== "string" || message === "")
        {
            return;
        }

        type = type === "error" ? "danger" : type;
        type = ["info", "success", "warning", "danger"].includes(type) ? type : "info";

        const toast   = document.createElement("div");
        const text    = document.createElement("div");
        const dismiss = document.createElement("button");

        toast.className = `aitiny-sidecar-toast alert alert-${type} d-flex align-items-start gap-2 mb-2`;
        text.className  = "flex-grow-1";
        text.textContent = message;

        dismiss.type      = "button";
        dismiss.className = "btn-close";
        dismiss.setAttribute("aria-label", Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DISMISS"));
        dismiss.addEventListener("click", () => toast.remove());

        toast.append(text, dismiss);
        this.#toastRegion.append(toast);

        setTimeout(() => toast.remove(), TOAST_DURATION);
    }

    /**
     * The tab to show when the overlay opens: the last one used, else the first one.
     *
     * @returns {string|null}
     */
    #defaultTab()
    {
        const stored = getItem(TAB_STORAGE_KEY, null);

        if (stored && this.#tabs.has(stored))
        {
            return stored;
        }

        return this.#tabs.keys().next().value ?? null;
    }

    /**
     * Hands the page selection to the tabs: everything to Ask, the first image to Image.
     *
     * @param   {Object|null} selection
     * @returns {void}
     */
    #deliverSelection(selection)
    {
        if (!selection)
        {
            return;
        }

        const images = Array.isArray(selection.images) ? selection.images : [];

        this.#safely(() => this.tab("ask")?.receiveSelection({
            markdown: selection.markdown ?? "",
            text:     selection.text ?? "",
            images,
        }));

        if (images.length)
        {
            this.#safely(() => this.tab("image")?.receiveSelection({markdown: "", text: "", images: [images[0]]}));
        }
    }

    /**
     * Runs a tab callback; a failing tab must not break the overlay.
     *
     * @param   {Function} callback
     * @returns {*}
     */
    #safely(callback)
    {
        try
        {
            return callback();
        }
        catch (e)
        {
            console.error("AITiny overlay:", e);

            return undefined;
        }
    }

    /**
     * Moves the focus back to where it was before opening, or to a visible toggle button.
     *
     * @returns {void}
     */
    #restoreFocus()
    {
        const isUsable = el => el && el.isConnected && !el.closest("[hidden]")
                               && !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);

        const target = isUsable(this.#opener)
            ? this.#opener
            : [...document.querySelectorAll(TOGGLE_SELECTOR)].find(isUsable);

        target?.focus();
    }

    /**
     * Creates the tab objects for the panels in the page.
     *
     * @param   {Object} tabClasses
     * @returns {void}
     */
    #createTabs(tabClasses)
    {
        this.#root.querySelectorAll(".aitiny-sidecar-tab[data-tab]").forEach(panel =>
        {
            const name      = panel.dataset.tab;
            const TabClass  = typeof tabClasses[name] === "function" ? tabClasses[name] : SidecarTab;
            const tabObject = this.#safely(() => new TabClass(panel, this.#options, this))
                              ?? new SidecarTab(panel, this.#options, this);

            panel.hidden = true;

            this.#tabs.set(name, tabObject);

            const button = this.#root.querySelector(`[role="tab"][data-tab="${CSS.escape(name)}"]`);

            if (button)
            {
                button.tabIndex = -1;
                button.setAttribute("aria-selected", "false");
                this.#tabButtons.set(name, button);
            }
        });

        // Tab buttons without a panel would lead nowhere.
        this.#root.querySelectorAll('[role="tab"][data-tab]').forEach(button =>
        {
            if (!this.#tabs.has(button.dataset.tab))
            {
                button.remove();
            }
        });

        // The first tab button is reachable with Tab before any tab is shown.
        const first = this.#tabButtons.values().next().value;

        if (first)
        {
            first.tabIndex = 0;
        }
    }

    /**
     * Parses the configured shortcuts. Invalid ones are ignored, with one console warning each.
     *
     * @returns {void}
     */
    #parseShortcuts()
    {
        const configured = this.#options.shortcuts ?? {};

        for (const [name, value] of Object.entries(configured))
        {
            // An empty shortcut is disabled on purpose.
            if (typeof value !== "string" || value.trim() === "")
            {
                this.#shortcuts[name] = null;

                continue;
            }

            this.#shortcuts[name] = parseShortcut(value);

            if (this.#shortcuts[name] === null)
            {
                console.warn(`AITiny: ignoring the invalid keyboard shortcut “${value}” (${name}).`);
            }
        }
    }

    /**
     * Adds the toggle shortcut to the toggle buttons' tooltips.
     *
     * @returns {void}
     */
    #decorateToggles()
    {
        const shortcut = this.#shortcuts.toggle ?? null;

        if (!shortcut)
        {
            return;
        }

        const isMac = /Mac|iPhone|iPad|iPod/i.test(navigator.userAgentData?.platform ?? navigator.platform ?? "");
        const label = formatShortcut(shortcut, isMac);

        document.querySelectorAll(TOGGLE_SELECTOR).forEach(button =>
        {
            const title = button.getAttribute("title") ?? "";

            button.setAttribute("title", title ? `${title} (${label})` : label);
            // ARIA spells the modifier "Control"; formatShortcut() always puts Ctrl first.
            button.setAttribute("aria-keyshortcuts", formatShortcut(shortcut, false).replace(/^Ctrl\+/, "Control+"));
        });
    }

    /**
     * Sets aria-expanded on every toggle button.
     *
     * @param   {boolean} expanded
     * @returns {void}
     */
    #setToggleState(expanded)
    {
        document.querySelectorAll(TOGGLE_SELECTOR).forEach(button =>
        {
            button.setAttribute("aria-expanded", expanded ? "true" : "false");
            button.classList.toggle("active", expanded);
        });
    }

    /**
     * Keeps the panel below the template's header (Atum's `#header`), which may scroll away.
     *
     * @returns {void}
     */
    #updateOffset()
    {
        const header = document.getElementById("header");
        let top      = 0;

        if (header)
        {
            top = Math.max(0, Math.round(header.getBoundingClientRect().bottom));
        }

        this.#root.style.setProperty("--aitiny-sidecar-top", `${top}px`);
    }

    /**
     * Updates the offset on the next animation frame (scroll and resize handler).
     *
     * @returns {void}
     */
    #scheduleOffset = () =>
    {
        if (this.#offsetFrame !== null)
        {
            return;
        }

        this.#offsetFrame = window.requestAnimationFrame(() =>
        {
            this.#offsetFrame = null;
            this.#updateOffset();
        });
    };

    /**
     * Binds the event handlers.
     *
     * @returns {void}
     */
    #bindEvents()
    {
        // Toggle buttons. Delegated: Atum copies status modules into its "more" dropdown on narrow screens.
        document.addEventListener("pointerdown", event =>
        {
            const button = event.target instanceof Element ? event.target.closest(TOGGLE_SELECTOR) : null;

            // Capture the page selection before the click moves the focus.
            if (button && !this.isOpen())
            {
                this.#pendingSelection = captureSelection(this.#root);
            }
        }, true);

        document.addEventListener("click", event =>
        {
            const button = event.target instanceof Element ? event.target.closest(TOGGLE_SELECTOR) : null;

            if (!button)
            {
                return;
            }

            event.preventDefault();

            if (this.isOpen())
            {
                this.#pendingSelection = null;
                this.close();

                return;
            }

            // Keyboard activation has no pointerdown; the selection is still there.
            const selection        = this.#pendingSelection ?? captureSelection(this.#root);
            this.#pendingSelection = null;

            this.open({opener: button, selection});
        });

        // Keyboard shortcuts. Capture phase, so the page's own handlers can't swallow them.
        document.addEventListener("keydown", this.#onShortcut, true);

        // Escape closes the overlay, unless something inside it (e.g. an open dropdown) handled the key.
        this.#root.addEventListener("keydown", event =>
        {
            if (event.key !== "Escape" || event.defaultPrevented || event.isComposing)
            {
                return;
            }

            const target = event.target instanceof Element ? event.target : null;

            if (target?.closest(".dropdown-menu.show") || target?.matches('[data-bs-toggle="dropdown"][aria-expanded="true"]'))
            {
                return;
            }

            event.preventDefault();
            this.close();
        });

        this.#root.querySelectorAll("[data-aitiny-sidecar-close]").forEach(button =>
        {
            button.addEventListener("click", () => this.close());
        });

        // Tabs: click, and arrow keys / Home / End (automatic activation).
        for (const [name, button] of this.#tabButtons)
        {
            button.addEventListener("click", () => this.showTab(name));
            button.addEventListener("keydown", event => this.#onTabKeyDown(event, name));
        }
    }

    /**
     * Arrow key navigation in the tab list.
     *
     * @param   {KeyboardEvent} event
     * @param   {string}        name   The tab whose button has the focus.
     * @returns {void}
     */
    #onTabKeyDown(event, name)
    {
        const names = [...this.#tabButtons.keys()];
        const index = names.indexOf(name);
        const isRtl = getComputedStyle(this.#root).direction === "rtl";
        let next    = null;

        switch (event.key)
        {
            case "ArrowRight":
                next = index + (isRtl ? -1 : 1);
                break;

            case "ArrowLeft":
                next = index + (isRtl ? 1 : -1);
                break;

            case "Home":
                next = 0;
                break;

            case "End":
                next = names.length - 1;
                break;

            default:
                return;
        }

        event.preventDefault();

        next = (next + names.length) % names.length;

        // Keep the focus on the tab list while moving through it.
        this.showTab(names[next]);
        this.#tabButtons.get(names[next])?.focus();
    }

    /**
     * Handles the keyboard shortcuts.
     *
     * The toggle shortcut works at all times. The others (tab switches, New / Delete / Options) only while the focus is
     * inside the overlay: the overlay is not modal, and a chord typed while editing the page (e.g. Delete, which
     * deletes the conversation without asking) must not act on it, nor be swallowed.
     *
     * @param   {KeyboardEvent} event
     * @returns {void}
     */
    #onShortcut = event =>
    {
        if (event.isComposing)
        {
            return;
        }

        if (matchesShortcut(this.#shortcuts.toggle, event))
        {
            event.preventDefault();
            event.stopPropagation();

            if (event.repeat)
            {
                return;
            }

            if (this.isOpen())
            {
                this.close();

                return;
            }

            this.open({selection: captureSelection(this.#root)});

            return;
        }

        if (!this.isOpen() || !this.#root.contains(document.activeElement))
        {
            return;
        }

        for (const [shortcutName, tabName] of Object.entries(TAB_SHORTCUTS))
        {
            if (matchesShortcut(this.#shortcuts[shortcutName], event) && this.tab(tabName))
            {
                event.preventDefault();
                event.stopPropagation();
                this.showTab(tabName);

                return;
            }
        }

        for (const actionName of ACTION_SHORTCUTS)
        {
            if (!matchesShortcut(this.#shortcuts[actionName], event))
            {
                continue;
            }

            event.preventDefault();
            event.stopPropagation();

            if (!event.repeat)
            {
                this.#safely(() => this.tab(this.#activeTab)?.action(actionName));
            }

            return;
        }
    };
}

