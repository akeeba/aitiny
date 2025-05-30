/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

export class AITinySessionStorage
{
    #storage    = null;
    #hasStorage = false;

    constructor()
    {
        this.#hasStorage = this.#isStorageAvailable()
    }

    /**
     * Checks if session storage is available and functional in the browser.
     *
     * @returns {boolean} - Whether the session storage is available and functional.
     * @see https://developer.mozilla.org/en-US/docs/Web/API/Web_Storage_API/Using_the_Web_Storage_API
     */
    #isStorageAvailable()
    {
        try
        {
            this.#storage = window["sessionStorage"];
            const x       = "__storage_test__";

            this.#storage.setItem(x, x);
            this.#storage.removeItem(x);

            return true;
        }
        catch (e)
        {
            return (
                e instanceof DOMException &&
                e.name === "QuotaExceededError" &&
                this.#storage &&
                this.#storage.length !== 0
            );
        }
    }

    get(key, defaultValue)
    {
        if (!this.#hasStorage)
        {
            return defaultValue;
        }

        return this.#storage.getItem(key) ?? defaultValue;
    }

    set(key, value)
    {
        if (!this.#hasStorage)
        {
            return;
        }

        this.#storage.setItem(key, value);
    }
}