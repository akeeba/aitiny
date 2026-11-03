/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Browser controller for the modal file-attachment UI.
 *
 * Manages dynamic attachment rows, validates selected files against count,
 * per-file size, combined size and provider MIME constraints, and exposes the
 * current selections to the modal lifecycle.
 */
export class AITinyAttachments
{
    /**
     * The attachment card container.
     *
     * @type {HTMLElement|null}
     */
    #card = null;

    /**
     * The container that holds attachment rows.
     *
     * @type {HTMLElement|null}
     */
    #rowsContainer = null;

    /**
     * The Add Attachment button.
     *
     * @type {HTMLButtonElement|null}
     */
    #addButton = null;

    /**
     * The bound Add Attachment click handler.
     *
     * @type {Function|null}
     */
    #onAddClickHandler = null;

    /**
     * The aria-live validation announcement element.
     *
     * @type {HTMLElement|null}
     */
    #validationElement = null;

    /**
     * Whether attachments are enabled for the current modal session.
     *
     * @type {boolean}
     */
    #enabled = false;

    /**
     * Maximum number of files accepted in one batch.
     *
     * @type {number}
     */
    #maxFiles = 10;

    /**
     * Maximum allowed size for each file and for the combined batch, in bytes.
     *
     * @type {number}
     */
    #maxBytes = 0;

    /**
     * Provider-supported MIME types, lower-cased.
     *
     * @type {string[]}
     */
    #mimeTypes = [];

    /**
     * Counter used to generate unique row/input IDs.
     *
     * @type {number}
     */
    #rowCounter = 0;

    /**
     * Whether the controller is currently disabled.
     *
     * @type {boolean}
     */
    #isDisabled = false;

    /**
     * Constructor.
     *
     * Binds to the modal template elements without activating event handlers.
     *
     * @since 2.2.0
     */
    constructor()
    {
        this.#card              = document.getElementById("plg_system_aitiny_card_attachments");
        this.#rowsContainer     = document.getElementById("plg_system_aitiny_attachment_rows");
        this.#addButton         = document.getElementById("plg_system_aitiny_add_attachment");
        this.#validationElement = document.getElementById("plg_system_aitiny_attachment_validation");
        this.#onAddClickHandler = this.#onAddClick.bind(this);
    }

    /**
     * Configure the controller with the current capability and limits.
     *
     * @param {Object} config
     * @param {boolean} config.enabled  Whether the attachment card should be shown.
     * @param {number}  config.maxFiles Maximum number of files accepted.
     * @param {number}  config.maxBytes Maximum byte limit for each file and the batch.
     * @param {string[]} config.mimeTypes Allowed MIME types.
     *
     * @returns {void}
     * @since 2.2.0
     */
    configure({enabled = false, maxFiles = 10, maxBytes = 0, mimeTypes = []} = {})
    {
        this.#enabled  = !!enabled;
        this.#maxFiles = Math.max(1, parseInt(maxFiles, 10) || 10);
        this.#maxBytes = Math.max(0, parseInt(maxBytes, 10) || 0);
        this.#mimeTypes = Array.isArray(mimeTypes)
            ? mimeTypes.map(type => String(type).toLowerCase().trim()).filter(Boolean)
            : [];

        if (this.#addButton)
        {
            this.#addButton.removeEventListener("click", this.#onAddClickHandler);
            this.#addButton.addEventListener("click", this.#onAddClickHandler);
        }

        this.#updateVisibility();
        this.#updateAddButton();
    }

    /**
     * Remove the Add Attachment click handler when the modal closes.
     *
     * @returns {void}
     * @since 2.2.0
     */
    unbind()
    {
        if (this.#addButton)
        {
            this.#addButton.removeEventListener("click", this.#onAddClickHandler);
        }
    }

    /**
     * Remove all rows and clear validation.
     *
     * @returns {void}
     * @since 2.2.0
     */
    clear()
    {
        if (this.#rowsContainer)
        {
            this.#rowsContainer.innerHTML = "";
        }

        this.#rowCounter = 0;
        this.#setValidation("");
        this.#updateAddButton();
    }

    /**
     * Return the currently selected non-empty files.
     *
     * @returns {File[]}
     * @since 2.2.0
     */
    getFiles()
    {
        if (!this.#rowsContainer)
        {
            return [];
        }

        const files  = [];
        const inputs = this.#rowsContainer.querySelectorAll('input[type="file"]');

        inputs.forEach(input =>
        {
            if (input.files && input.files.length > 0)
            {
                files.push(input.files[0]);
            }
        });

        return files;
    }

    /**
     * Validate the current selection and announce any error.
     *
     * @returns {boolean}
     * @since 2.2.0
     */
    validate()
    {
        this.#setValidation("");

        const files = this.getFiles();

        if (files.length === 0)
        {
            return true;
        }

        if (files.length > this.#maxFiles)
        {
            this.#setValidation(
                this.#formatMessage("PLG_SYSTEM_AITINY_ERR_ATTACHMENT_COUNT", this.#maxFiles)
            );

            return false;
        }

        let totalSize = 0;

        for (const file of files)
        {
            if (file.size > this.#maxBytes)
            {
                this.#setValidation(
                    this.#formatMessage(
                        "PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE",
                        file.name,
                        this.#formatBytes(this.#maxBytes)
                    )
                );

                return false;
            }

            totalSize += file.size;

            if (totalSize > this.#maxBytes)
            {
                this.#setValidation(
                    this.#formatMessage(
                        "PLG_SYSTEM_AITINY_ERR_ATTACHMENT_TOTAL_SIZE",
                        this.#formatBytes(this.#maxBytes)
                    )
                );

                return false;
            }

            const fileType = String(file.type).toLowerCase();

            if (this.#mimeTypes.length > 0 && fileType !== "" && !this.#mimeTypes.includes(fileType))
            {
                this.#setValidation(
                    this.#formatMessage(
                        "PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME",
                        file.name,
                        file.type,
                        this.#mimeTypes.join(", ")
                    )
                );

                return false;
            }
        }

        return true;
    }

    /**
     * Enable or disable all attachment controls.
     *
     * @param {boolean} disabled
     *
     * @returns {void}
     * @since 2.2.0
     */
    setDisabled(disabled)
    {
        this.#isDisabled = !!disabled;

        if (this.#addButton)
        {
            this.#addButton.disabled = this.#isDisabled;
        }

        if (this.#rowsContainer)
        {
            const controls = this.#rowsContainer.querySelectorAll('input[type="file"], button');

            controls.forEach(control =>
            {
                control.disabled = this.#isDisabled;
            });
        }

        this.#updateAddButton();
    }

    /**
     * Handle clicks on the Add Attachment button.
     *
     * @private
     * @since 2.2.0
     */
    #onAddClick()
    {
        if (this.#isDisabled)
        {
            return;
        }

        const rowCount = this.#rowsContainer
            ? this.#rowsContainer.querySelectorAll('.plg_system_aitiny_attachment_row').length
            : 0;

        if (rowCount >= this.#maxFiles)
        {
            return;
        }

        this.#addRow();
        this.#updateAddButton();
    }

    /**
     * Create a new empty attachment row.
     *
     * @private
     * @since 2.2.0
     */
    #addRow()
    {
        this.#rowCounter++;

        const rowId   = `plg_system_aitiny_attachment_row_${this.#rowCounter}`;
        const inputId = `plg_system_aitiny_attachment_file_${this.#rowCounter}`;

        const row = document.createElement("div");
        row.className = "plg_system_aitiny_attachment_row";
        row.id        = rowId;

        const label = document.createElement("label");
        label.htmlFor = inputId;
        label.textContent = `${Joomla.Text._("PLG_SYSTEM_AITINY_MODAL_ATTACHMENT")} ${this.#rowCounter}`;

        const input = document.createElement("input");
        input.type    = "file";
        input.id      = inputId;
        input.accept  = this.#mimeTypes.join(",");
        input.disabled = this.#isDisabled;
        input.addEventListener("change", this.#onSelectionChange.bind(this));

        const removeButton = document.createElement("button");
        removeButton.type     = "button";
        removeButton.textContent = Joomla.Text._("PLG_SYSTEM_AITINY_MODAL_REMOVE_ATTACHMENT");
        removeButton.disabled = this.#isDisabled;
        removeButton.addEventListener("click", () => this.#removeRow(row));

        row.appendChild(label);
        row.appendChild(input);
        row.appendChild(removeButton);

        this.#rowsContainer.appendChild(row);
    }

    /**
     * Remove an attachment row and revalidate.
     *
     * @private
     * @param {HTMLElement} row
     * @since 2.2.0
     */
    #removeRow(row)
    {
        if (this.#isDisabled)
        {
            return;
        }

        row.remove();
        this.#setValidation("");
        this.#recompute();
    }

    /**
     * Handle file selection changes.
     *
     * @private
     * @since 2.2.0
     */
    #onSelectionChange()
    {
        this.#setValidation("");
        this.#recompute();
    }

    /**
     * Recompute UI state after a selection or removal.
     *
     * @private
     * @since 2.2.0
     */
    #recompute()
    {
        this.#updateAddButton();
        this.validate();
    }

    /**
     * Show or hide the attachment card.
     *
     * @private
     * @since 2.2.0
     */
    #updateVisibility()
    {
        if (this.#card)
        {
            this.#card.style.display = (this.#enabled && this.#mimeTypes.length > 0) ? "block" : "none";
        }
    }

    /**
     * Enable or disable the Add Attachment button based on the row count.
     *
     * @private
     * @since 2.2.0
     */
    #updateAddButton()
    {
        if (!this.#addButton)
        {
            return;
        }

        const rowCount = this.#rowsContainer
            ? this.#rowsContainer.querySelectorAll('.plg_system_aitiny_attachment_row').length
            : 0;

        this.#addButton.disabled = this.#isDisabled || rowCount >= this.#maxFiles;
    }

    /**
     * Set the validation announcement text.
     *
     * @private
     * @param {string} message
     * @since 2.2.0
     */
    #setValidation(message)
    {
        if (this.#validationElement)
        {
            this.#validationElement.textContent = message;
        }
    }

    /**
     * Format a translation key, replacing placeholders in order.
     *
     * @private
     * @param {string} key
     * @param {...*}   args
     * @returns {string}
     * @since 2.2.0
     */
    #formatMessage(key, ...args)
    {
        let message = Joomla.Text._(key) || key;

        args.forEach(arg =>
        {
            message = message.replace(/%[sd]/, String(arg));
        });

        return message;
    }

    /**
     * Format a byte value as a human-readable string.
     *
     * @private
     * @param {number} bytes
     * @returns {string}
     * @since 2.2.0
     */
    #formatBytes(bytes)
    {
        if (bytes <= 0)
        {
            return "0 B";
        }

        const units = ["B", "KB", "MB", "GB"];
        const i     = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
        const value = bytes / Math.pow(1024, i);

        return `${value.toFixed(2)} ${units[i]}`;
    }
}
