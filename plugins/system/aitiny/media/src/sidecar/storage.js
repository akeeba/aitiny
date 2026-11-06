/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Safe access to `localStorage`.
 *
 * Every call is wrapped in try/catch: storage can be disabled, full, or blocked by the browser's privacy settings.
 * Then reads return the fallback and writes do nothing.
 */

/**
 * Reads a value.
 *
 * @param   {string} key       The storage key, e.g. `plg_system_aitiny.sidecar.tab`.
 * @param   {*}      fallback  Returned when the key is missing or storage is unavailable.
 * @returns {string|*}
 */
export function getItem(key, fallback = null)
{
    try
    {
        return window.localStorage.getItem(key) ?? fallback;
    }
    catch (e)
    {
        return fallback;
    }
}

/**
 * Writes a value.
 *
 * @param   {string} key
 * @param   {string} value
 * @returns {void}
 */
export function setItem(key, value)
{
    try
    {
        window.localStorage.setItem(key, String(value));
    }
    catch (e)
    {
        // Storage unavailable or full; nothing to do.
    }
}

/**
 * Removes a value.
 *
 * @param   {string} key
 * @returns {void}
 */
export function removeItem(key)
{
    try
    {
        window.localStorage.removeItem(key);
    }
    catch (e)
    {
        // Storage unavailable; nothing to do.
    }
}
