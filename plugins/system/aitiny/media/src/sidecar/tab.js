/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Elements that can receive keyboard focus.
 *
 * @type {string}
 */
export const FOCUSABLE = [
    "a[href]", "button:not([disabled])", "input:not([disabled]):not([type=hidden])", "select:not([disabled])",
    "textarea:not([disabled])", "[tabindex]:not([tabindex='-1'])", "[contenteditable='true']",
].join(",");

/**
 * Base class of the AI overlay's tabs.
 *
 * The overlay creates one instance per tab panel (`<section class="aitiny-sidecar-tab" data-tab="…">`) present in the
 * page. Subclasses override what they need.
 */
export class SidecarTab
{
    /**
     * @param {HTMLElement} panelEl  The tab's panel, a `<section role="tabpanel">`.
     * @param {Object}      options  The `plg_system_aitiny_sidecar` script options.
     * @param {Object}      overlay  The overlay: showTab(name), tab(name), close(), isOpen(), api, toast(message, type).
     */
    constructor(panelEl, options, overlay)
    {
        this.panel   = panelEl;
        this.options = options ?? {};
        this.overlay = overlay;
    }

    /**
     * The tab's name: `ask`, `image` or `conversations`.
     *
     * @returns {string}
     */
    get name()
    {
        return this.panel?.dataset?.tab ?? "";
    }

    /**
     * Called when the tab becomes visible. Must move the focus into the tab.
     *
     * Focuses the first element with `data-autofocus`, else the first focusable element, else the panel itself.
     */
    activate()
    {
        const target = this.panel.querySelector("[data-autofocus]:not([disabled])")
                       ?? [...this.panel.querySelectorAll(FOCUSABLE)].find(el => this.isVisible(el))
                       ?? this.panel;

        target.focus({preventScroll: false});
    }

    /**
     * Called when another tab becomes visible, or the overlay closes.
     */
    deactivate()
    {
    }

    /**
     * Receives what was selected on the page when the overlay opened.
     *
     * @param {{markdown: string, text: string, images: Array<{src: string, dataUri: string|null}>}} selection
     */
    receiveSelection(selection)
    {
    }

    /**
     * Runs a toolbar action from a keyboard shortcut: clicks the tab's `[data-action="<name>"]` button when it exists,
     * is enabled and is visible.
     *
     * @param   {string} name  `new`, `delete` or `options`.
     * @returns {boolean}  True if handled.
     */
    action(name)
    {
        const button = this.panel.querySelector(`[data-action="${CSS.escape(name)}"]`);

        if (!button || button.disabled || button.getAttribute("aria-disabled") === "true" || !this.isVisible(button))
        {
            return false;
        }

        button.click();

        return true;
    }

    /**
     * Is an element rendered (not hidden by `hidden`, `display: none` or a hidden ancestor)?
     *
     * @param   {HTMLElement} el
     * @returns {boolean}
     */
    isVisible(el)
    {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }
}
