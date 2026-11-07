/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

((window, document) =>
{
    /**
     * Shows a loading overlay to block the interface during async operations
     * @param {string} message Optional loading message. Defaults to "Loading..."
     */
    const blockInterface = (message = "Loading...") =>
    {
        // Create an overlay if it doesn't exist
        let overlay = document.getElementById("aitiny-loading-overlay");

        if (!overlay)
        {
            overlay           = document.createElement("div");
            overlay.id        = "aitiny-loading-overlay";
            overlay.innerHTML = `
            <div class="loading-content">
                <div class="loading-spinner"></div>
                <div class="loading-message"></div>
            </div>`;

            // Add styles
            const style       = document.createElement("style");
            style.textContent = `
            #aitiny-loading-overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(255, 255, 255, 0.8);
                display: flex;
                justify-content: center;
                align-items: center;
                z-index: 10000;
            }
            #aitiny-loading-overlay .loading-content {
                text-align: center;
            }
            #aitiny-loading-overlay .loading-spinner {
                width: 40px;
                height: 40px;
                border: 4px solid #f3f3f3;
                border-top: 4px solid #3498db;
                border-radius: 50%;
                animation: spin 1s linear infinite;
                margin: 0 auto 10px;
            }
            #aitiny-loading-overlay .loading-message {
                color: #333;
                font-size: 16px;
            }
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            
            html[data-color-scheme="dark"] #aitiny-loading-overlay {
                background-color: rgba(0, 0, 0, 0.8);
            }
            
            html[data-color-scheme="dark"] #aitiny-loading-overlay .loading-content {
                color: #fff;
            }
            
            html[data-color-scheme="dark"] #aitiny-loading-overlay .loading-message {
                color: #fff;
            }
            
            html[data-color-scheme="dark"] #aitiny-loading-overlay .loading-spinner {
                border: 4px solid #333;
                border-top: 4px solid #fff;
            }
            `;
            document.head.appendChild(style);
            document.body.appendChild(overlay);
        }

        // Update message
        overlay.querySelector(".loading-message").textContent = message;

        overlay.style.display = "flex";
    };

    /**
     * Removes the loading overlay to unblock the interface
     */
    const unblockInterface = () =>
    {
        const overlay = document.getElementById("aitiny-loading-overlay");
        if (overlay)
        {
            overlay.style.display = "none";
        }
    };

    /**
     * Returns the value of a plugin option on the plugin configuration page.
     *
     * @param   {string}  name  The option name, e.g. "service".
     * @returns {string}
     */
    const getParam = (name) =>
        document.forms["adminForm"]
            ?.querySelector(`[name="jform[params][${name}]"]`)
            ?.value ?? "";

    /**
     * Returns the AI service a Reload button lists the models of: the options named by its data-servicefield,
     * data-endpointfield and data-apikeyfield attributes (AIModelField). An empty service of a field with its own
     * service (e.g. Dream's "Same as the main AI service") means the main service, endpoint and API key.
     *
     * @param   {HTMLElement}  button  The Reload button.
     * @returns {{service: string, endpoint: string, apikey: string}}
     */
    const getSource = (button) =>
    {
        let fields = {
            service:  button.dataset.servicefield || "service",
            endpoint: button.dataset.endpointfield || "endpoint",
            apikey:   button.dataset.apikeyfield || "apikey",
        };

        if (fields.service !== "service" && getParam(fields.service).trim() === "")
        {
            fields = {service: "service", endpoint: "endpoint", apikey: "apikey"};
        }

        const service = getParam(fields.service).trim();

        return {
            service,
            // Only the Custom service has an endpoint, as in AIModelField.
            endpoint: service.toLowerCase() === "custom" ? getParam(fields.endpoint) : "",
            apikey:   getParam(fields.apikey),
        };
    };

    const sameSource = (a, b) => a.service === b.service && a.endpoint === b.endpoint && a.apikey === b.apikey;

    /**
     * Replaces the options of a model SELECT, keeping its empty option ("Use Default" or "Select a Model") and its
     * selection.
     *
     * @param   {HTMLSelectElement}       elSelect  The model drop-down.
     * @param   {Object<string, string>}  models    Model ID => description.
     */
    const replaceOptions = (elSelect, models) =>
    {
        const selected = elSelect.value;
        const empty    = elSelect.querySelector("option[value=\"\"]");

        elSelect.replaceChildren();

        if (empty)
        {
            elSelect.appendChild(empty);
        }

        // Keep a selected model the service does not list: without its option, saving would lose it.
        const entries = Object.entries(models);

        if (selected !== "" && !Object.prototype.hasOwnProperty.call(models, selected))
        {
            entries.push([selected, selected]);
        }

        entries.forEach(([id, description]) =>
        {
            const option       = document.createElement("option");
            option.value       = id;
            option.textContent = description;
            elSelect.appendChild(option);
        });

        elSelect.value = selected;
    };

    const onModelReloadButtonClick = async (button) =>
    {
        // Get the necessary AI service connection information from the plugin configuration page
        const source = getSource(button);

        // Construct the POST data
        const formData = new FormData();
        formData.append("service", source.service);
        formData.append("endpoint", source.endpoint);
        formData.append("apikey", source.apikey);
        formData.append(Joomla.getOptions("csrf.token"), 1);

        // Block the interface
        blockInterface(Joomla.Text._("PLG_SYSTEM_AITINY_FIELD_MODEL_LOADING") || "Loading...");

        // Make an async request to the plugin through com_ajax
        window.fetch(
            `${Joomla.getOptions(
                "system.paths").baseFull}index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=models`,
            {
                method: "POST",
                cache:  "no-store",
                body:   formData,
            }
        )
              .then(response => response.json())
              .then(incoming =>
              {
                  // Make sure we actually got data.
                  if (!incoming.data)
                  {
                      throw new Error(Joomla.Text._("PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_NO_RESPONSE"));
                  }

                  const models = incoming.data[0] ?? {};

                  // Update the model drop-downs of the same service only: e.g. Dream's model may use another one.
                  [].slice.call(document.querySelectorAll("button.aitinybtn-modelreload"))
                    .filter(other => sameSource(getSource(other), source))
                    .forEach(other =>
                    {
                        const elSelect = other.closest(".input-group")?.querySelector("select");

                        if (elSelect)
                        {
                            replaceOptions(elSelect, models);
                        }
                    });
              })
              .catch(error =>
              {
                  Joomla.renderMessages({
                      error: [Joomla.Text._("PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_CANNOT_LOAD") + error.message]
                  })
              })
              .finally(() =>
              {
                  // Unblock the interface
                  unblockInterface();
              })
    };

    // Initialise (always run after DOM is loaded since it's loaded deferred). Delegated, so that the buttons of
    // subform rows added later work too.
    document.addEventListener("click", (event) =>
    {
        const button = event.target.closest?.("button.aitinybtn-modelreload");

        if (button)
        {
            onModelReloadButtonClick(button);
        }
    });
})(window, document);
