/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {sprintf} from "sprintf-js";
import {AITinyAPI} from "../api.js";
import {AITinyAttachments} from "../attachments.js";
import {createCopyMenu} from "./copy.js";
import {exportConversation} from "./export.js";
import {renderMarkdownInto} from "./markdown.js";
import {SidecarTab} from "./tab.js";
import {dataUriMime, historyContext, imageName} from "./text.js";
import {alertBox, el, fireDreamStep, formatDateTime, icon, memoryNotice, toast} from "./ui.js";

/**
 * The most images sent with a message (the server's limit).
 *
 * @type {number}
 */
const MAX_IMAGES = 10;

/**
 * Value of the model select's "Other…" option, which shows a text box for any model name.
 *
 * @type {string}
 */
const CUSTOM_MODEL = "__custom__";

/**
 * What a model name may look like (the server's rule).
 *
 * @type {RegExp}
 */
const MODEL_PATTERN = /^[A-Za-z0-9._:/@-]{1,200}$/;

/**
 * How close to the bottom of the conversation, in pixels, still counts as "at the bottom" for auto-scrolling.
 *
 * @type {number}
 */
const SCROLL_SLACK = 80;

/**
 * The choices of the Options panel (`sidecarAsk` / `options`), fetched once per page.
 *
 * @type {Promise<Object>|null}
 */
let choicesPromise = null;

/**
 * The AI overlay's Ask tab: a conversation with the AI, using the Custom action's settings.
 *
 * When conversations are saved, every message goes to the server (`send`, then `reply`, then `saveReply` for streamed
 * replies) and the conversation can be reloaded later. Otherwise, the conversation only exists in the page, and its
 * history is sent along with every message.
 */
export class AskTab extends SidecarTab
{
    /**
     * The tab's elements, by role. Missing ones are null.
     *
     * @type {Object<string, HTMLElement|null>}
     */
    #els = {};

    /**
     * Are the tab's essential elements there?
     *
     * @type {boolean}
     */
    #ready = false;

    /**
     * Are conversations saved on the server?
     *
     * @type {boolean}
     */
    #save = false;

    /**
     * Has the conversation been set up (the session's current one loaded, or a new one started)?
     *
     * @type {boolean}
     */
    #initialised = false;

    /**
     * The conversation's ID on the server; 0 for a new (or not saved) conversation.
     *
     * @type {number}
     */
    #conversationId = 0;

    /** @type {string} */
    #title = "";

    /**
     * Did the user name the conversation? Then the AI doesn't.
     *
     * @type {boolean}
     */
    #titleEdited = false;

    /**
     * The messages: {id, role, content, attachments: [{name, mime}], created}.
     *
     * @type {Array<Object>}
     */
    #messages = [];

    /**
     * Images selected on the page, sent with the next message: {dataUri, mime, name}.
     *
     * @type {Array<Object>}
     */
    #images = [];

    /**
     * The conversation's model and tone of voice; empty for the defaults.
     *
     * @type {string}
     */
    #model = "";

    /** @type {string} */
    #tone = "";

    /**
     * The choices of the Options panel, once loaded.
     *
     * @type {Object|null}
     */
    #choices = null;

    /**
     * The reply being received: {run, stopped, latest, api, conversationId}. Null when idle.
     *
     * @type {Object|null}
     */
    #job = null;

    /**
     * Incremented whenever the conversation shown changes; late results of an older run are not shown.
     *
     * @type {number}
     */
    #run = 0;

    /**
     * Is a conversation loading?
     *
     * @type {boolean}
     */
    #loading = false;

    /** @type {AITinyAttachments|null} */
    #attachments = null;

    /** @type {boolean} */
    #attachmentsEnabled = false;

    /**
     * @param {HTMLElement} panelEl
     * @param {Object}      options
     * @param {Object}      overlay
     */
    constructor(panelEl, options, overlay)
    {
        super(panelEl, options, overlay);

        this.#save  = !!this.options.save;
        this.#title = Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_NEW_CONVERSATION");

        const find = selector => this.panel.querySelector(selector);

        this.#els = {
            new:          find('[data-action="new"]'),
            export:       find('[data-action="export"]'),
            delete:       find('[data-action="delete"]'),
            options:      find('[data-action="options"]'),
            optionsPanel: find("[data-ask-options]"),
            model:        find("[data-ask-model]"),
            modelWrapper: find("[data-ask-model-custom-wrapper]"),
            modelCustom:  find("[data-ask-model-custom]"),
            tone:         find("[data-ask-tone]"),
            optionsState: find("[data-ask-options-status]"),
            titleView:    find("[data-ask-title-view]"),
            title:        find("[data-ask-title]"),
            rename:       find("[data-ask-rename]"),
            titleForm:    find("[data-ask-title-form]"),
            titleInput:   find("[data-ask-title-input]"),
            titleCancel:  find("[data-ask-title-cancel]"),
            scroll:       find("[data-ask-scroll]"),
            warning:      find("[data-ask-warning]"),
            notices:      find("[data-ask-notices]"),
            messages:     find("[data-ask-messages]"),
            errors:       find("[data-ask-errors]"),
            form:         find("[data-ask-form]"),
            images:       find("[data-ask-images]"),
            input:        find("[data-ask-input]"),
            attach:       find("[data-ask-attach]"),
            send:         find("[data-ask-send]"),
            sendIcon:     find("[data-ask-send-icon]"),
            sendLabel:    find("[data-ask-send-label]"),
        };

        this.#ready = !!(this.#els.form && this.#els.input && this.#els.messages && this.#els.send);

        if (!this.#ready)
        {
            console.error("AITiny overlay: the Ask tab's markup is incomplete.");

            return;
        }

        this.#setUpAttachments();
        this.#bindEvents();
        this.#updateControls();
    }

    /**
     * The conversation's ID on the server; 0 for a new or not saved conversation.
     *
     * @returns {number}
     */
    get conversationId()
    {
        return this.#conversationId;
    }

    /**
     * @inheritDoc
     */
    activate()
    {
        if (this.#ready && !this.#initialised)
        {
            this.#initialised = true;

            const current = parseInt(this.options.currentConversation ?? 0, 10) || 0;

            if (this.#save && current > 0)
            {
                this.#load(current, {initial: true});
            }
        }

        super.activate();
    }

    /**
     * @inheritDoc
     */
    receiveSelection(selection)
    {
        if (!this.#ready || !selection)
        {
            return;
        }

        const content = (typeof selection.markdown === "string" && selection.markdown.trim() !== "")
            ? selection.markdown.trim()
            : (typeof selection.text === "string" ? selection.text.trim() : "");

        if (content !== "")
        {
            const input   = this.#els.input;
            const current = input.value.replace(/\s+$/, "");

            input.value = current === "" ? content : `${current}\n\n${content}`;
            input.setSelectionRange?.(input.value.length, input.value.length);
        }

        if (Array.isArray(selection.images) && selection.images.length)
        {
            this.#addSelectedImages(selection.images).catch(e => console.error("AITiny overlay:", e));
        }
    }

    /**
     * Loads a saved conversation, makes it the session's current one, and shows it.
     *
     * @param   {number} id
     * @returns {Promise<boolean>}  False if it could not be loaded.
     */
    async loadConversation(id)
    {
        this.#initialised = true;

        return this.#load(id, {initial: false});
    }

    /**
     * Starts a new conversation.
     *
     * @param   {Object}  [args]
     * @param   {boolean} [args.notifyServer]  Make "new conversation" the session's current conversation.
     * @param   {boolean} [args.dream]         Let Dream run (the New action).
     * @returns {void}
     */
    startNew({notifyServer = true, dream = false} = {})
    {
        if (!this.#ready)
        {
            return;
        }

        this.#initialised = true;
        this.#detachReply();

        this.#conversationId = 0;
        this.#titleEdited    = false;
        this.#messages       = [];
        this.#images         = [];
        this.#model          = "";
        this.#tone           = "";
        this.#loading        = false;

        this.#setTitle(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_NEW_CONVERSATION"));
        this.#cancelRename();
        this.#els.messages.replaceChildren();
        this.#els.notices?.replaceChildren();
        this.#clearError();
        this.#els.input.value = "";
        this.#attachments?.clear();
        this.#renderImages();
        this.#syncOptionControls();
        this.#setOptionsStatus("");
        this.#updateControls();

        if (notifyServer && this.#save)
        {
            this.overlay.api.call("sidecarConversations", "setCurrent", {id: 0}).catch(() => {});
        }

        if (dream)
        {
            fireDreamStep(this.overlay, this.options);
        }
    }

    /**
     * Tells the tab a saved conversation was deleted elsewhere (the Conversations tab).
     *
     * @param   {number}  id
     * @param   {boolean} hadProcessed  Had Dream learned from it?
     * @returns {void}
     */
    conversationDeleted(id, hadProcessed = false)
    {
        if (id > 0 && id === this.#conversationId)
        {
            this.startNew({notifyServer: false});

            if (hadProcessed)
            {
                this.#els.notices?.append(memoryNotice(this.options.profileUrl));
            }
        }
    }

    /**
     * Tells the tab all saved conversations were deleted (the Conversations tab).
     *
     * @returns {void}
     */
    allConversationsDeleted()
    {
        if (this.#conversationId > 0)
        {
            this.startNew({notifyServer: false});
        }
    }

    // --- Set-up -------------------------------------------------------------------------------------------------------

    /**
     * Reuses the editor modal's attachment controller with the tab's own elements.
     *
     * @returns {void}
     */
    #setUpAttachments()
    {
        const config    = this.options.attachments ?? {};
        const mimeTypes = Array.isArray(config.mimeTypes) ? config.mimeTypes : [];
        const maxBytes  = parseInt(config.maxBytes ?? 0, 10) || 0;

        this.#attachmentsEnabled = mimeTypes.length > 0 && maxBytes > 0;

        const card = this.panel.querySelector("#aitiny-sidecar-ask-attachments");
        const rows = this.panel.querySelector("#aitiny-sidecar-ask-attachment-rows");

        if (this.#els.attach)
        {
            this.#els.attach.hidden = !this.#attachmentsEnabled;
        }

        if (!this.#attachmentsEnabled || !card || !rows || !this.#els.attach)
        {
            return;
        }

        this.#attachments = new AITinyAttachments({
            card,
            rowsContainer: rows,
            addButton:     this.#els.attach,
            validation:    this.panel.querySelector("#aitiny-sidecar-ask-attachment-validation"),
            idPrefix:      "aitiny_sidecar_ask_attachment",
        });

        this.#attachments.configure({
            enabled:  true,
            maxFiles: config.maxFiles ?? 10,
            maxBytes,
            mimeTypes,
        });
    }

    /**
     * Binds the event handlers.
     *
     * @returns {void}
     */
    #bindEvents()
    {
        const els = this.#els;

        els.new?.addEventListener("click", () =>
        {
            this.startNew({dream: true});
            els.input.focus();
        });

        els.export?.addEventListener("click", () =>
        {
            if (this.#messages.length)
            {
                exportConversation(this.#title, this.#messages);
            }
        });

        els.delete?.addEventListener("click", () => this.#delete());
        els.options?.addEventListener("click", () => this.#toggleOptions());

        els.model?.addEventListener("change", () => this.#onModelSelect());
        els.modelCustom?.addEventListener("change", () => this.#onModelCustom());
        els.tone?.addEventListener("change", () =>
        {
            this.#tone = els.tone.value;
            this.#persistOptions();
        });

        els.rename?.addEventListener("click", () => this.#startRename());
        els.titleCancel?.addEventListener("click", () => this.#cancelRename(true));
        els.titleForm?.addEventListener("submit", event =>
        {
            event.preventDefault();
            this.#rename(els.titleInput?.value ?? "");
        });
        els.titleInput?.addEventListener("keydown", event =>
        {
            if (event.key === "Escape")
            {
                // Don't close the overlay.
                event.preventDefault();
                event.stopPropagation();
                this.#cancelRename(true);
            }
        });

        els.form.addEventListener("submit", event =>
        {
            event.preventDefault();

            if (this.#job)
            {
                this.#stopReply();

                return;
            }

            this.#send();
        });

        // Enter sends; Shift+Enter (and the other modifiers) make a new line.
        els.input.addEventListener("keydown", event =>
        {
            if (event.key !== "Enter" || event.isComposing || event.shiftKey || event.ctrlKey || event.altKey
                || event.metaKey)
            {
                return;
            }

            event.preventDefault();

            if (!this.#job)
            {
                this.#send();
            }
        });
    }

    // --- Loading ------------------------------------------------------------------------------------------------------

    /**
     * Loads a saved conversation.
     *
     * @param   {number}  id
     * @param   {Object}  args
     * @param   {boolean} args.initial  The session's current conversation, on the first activation.
     * @returns {Promise<boolean>}
     */
    async #load(id, {initial})
    {
        if (!this.#ready || !this.#save || !(id > 0))
        {
            return false;
        }

        this.#detachReply();

        const run     = this.#run;
        this.#loading = true;

        this.#clearError();
        this.#els.notices?.replaceChildren();
        this.#updateControls();
        this.#els.messages.setAttribute("aria-busy", "true");

        let data = null;

        try
        {
            data = await this.overlay.api.call("sidecarConversations", "load", {id});
        }
        catch (e)
        {
            if (run !== this.#run)
            {
                return false;
            }

            this.#loading = false;
            this.#els.messages.removeAttribute("aria-busy");

            if (initial)
            {
                // Deleted elsewhere, most likely. Start afresh, quietly.
                console.warn("AITiny overlay: cannot load the current conversation.", e);

                this.startNew({notifyServer: true});
            }
            else
            {
                this.#updateControls();
                this.#showError(e.message);
            }

            return false;
        }

        if (run !== this.#run)
        {
            return false;
        }

        this.#loading = false;
        this.#els.messages.removeAttribute("aria-busy");

        const options = data?.options && typeof data.options === "object" ? data.options : {};

        this.#conversationId = parseInt(data?.id ?? id, 10) || id;
        this.#titleEdited    = false;
        this.#model          = typeof options.model === "string" ? options.model : "";
        this.#tone           = typeof options.tone === "string" ? options.tone : "";
        this.#images         = [];
        this.#messages       = (Array.isArray(data?.messages) ? data.messages : [])
            .filter(message => message && ["user", "assistant"].includes(message.role))
            .map(message => ({
                id:          message.id ?? null,
                role:        message.role,
                content:     typeof message.content === "string" ? message.content : "",
                attachments: Array.isArray(message.attachments) ? message.attachments : [],
                created:     message.created ?? null,
            }));

        this.#cancelRename();
        this.#setTitle(typeof data?.title === "string" && data.title !== ""
            ? data.title
            : Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_NEW_CONVERSATION"));
        this.#els.messages.replaceChildren(...this.#messages.map(message => this.#renderMessage(message)));
        this.#renderImages();
        this.#syncOptionControls();
        this.#setOptionsStatus("");
        this.#updateControls();
        this.#scrollToBottom(true);

        if (!initial)
        {
            this.overlay.api.call("sidecarConversations", "setCurrent", {id: this.#conversationId}).catch(() => {});
        }

        return true;
    }

    // --- Sending ------------------------------------------------------------------------------------------------------

    /**
     * Sends the typed message and gets the AI's reply.
     *
     * @returns {Promise<void>}
     */
    async #send()
    {
        if (this.#job || this.#loading)
        {
            return;
        }

        const text = this.#els.input.value;

        if (text.trim() === "")
        {
            this.#showError(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_EMPTY_MESSAGE"));
            this.#els.input.focus();

            return;
        }

        if (this.#attachments && !this.#attachments.validate())
        {
            return;
        }

        this.#clearError();

        const files       = this.#attachments?.getFiles() ?? [];
        const images      = [...this.#images];
        const attachments = [
            ...files.map(file => ({name: file.name, mime: file.type || "application/octet-stream"})),
            ...images.map(image => ({name: image.name, mime: image.mime})),
        ];
        const history     = historyContext(this.#messages);
        const firstReply  = !this.#messages.some(message => message.role === "assistant");
        const run         = ++this.#run;
        const job         = {run, stopped: false, latest: "", api: null, conversationId: this.#conversationId};

        this.#job = job;
        this.#setBusy(true);

        const userMessage = {
            id:          null,
            role:        "user",
            content:     text,
            attachments: attachments,
            created:     new Date().toISOString(),
        };

        // Saved conversations: store the message first. The reply's history comes from the database.
        if (this.#save)
        {
            try
            {
                const result = await this.overlay.api.call("sidecarAsk", "send", {
                    conversation_id: this.#conversationId,
                    message:         text,
                    attachments:     JSON.stringify(attachments),
                    model:           this.#model || null,
                    tone:            this.#tone || null,
                });

                userMessage.id = result?.message_id ?? null;

                if (this.#conversationId === 0 && result?.conversation_id > 0)
                {
                    this.#conversationId = parseInt(result.conversation_id, 10);

                    // Named before the first message: keep the user's title.
                    if (this.#titleEdited)
                    {
                        this.overlay.api.call("sidecarConversations", "rename", {
                            id:    this.#conversationId,
                            title: this.#title,
                        }).catch(() => {});
                    }
                }

                job.conversationId = this.#conversationId;
            }
            catch (e)
            {
                if (this.#job === job)
                {
                    this.#job = null;
                    this.#setBusy(false);
                    this.#showError(e.message);
                }

                return;
            }

        }

        if (run !== this.#run)
        {
            // The user moved on (New, or another conversation) while the message was being stored.
            if (this.#job === job)
            {
                this.#job = null;
                this.#setBusy(false);
            }

            return;
        }

        // The message is on its way (or stored): show it, and clear the composer.
        this.#messages.push(userMessage);
        this.#els.messages.append(this.#renderMessage(userMessage));
        this.#els.input.value = "";
        this.#images          = [];
        this.#attachments?.clear();
        this.#renderImages();
        this.#updateControls();

        // Stopped before the reply was requested.
        if (job.stopped)
        {
            this.#job = null;
            this.#setBusy(false);

            return;
        }

        const reply = {id: null, role: "assistant", content: "", attachments: [], created: null};
        const view  = this.#renderMessage(reply, {pending: true});

        this.#els.messages.append(view);
        this.#els.messages.setAttribute("aria-busy", "true");
        this.#scrollToBottom(true);

        const stream   = !!this.options.stream;
        let replyText  = "";
        let messageId  = null;
        let failure    = null;
        let frame      = null;
        const isActive = () => run === this.#run;

        const renderPartial = () =>
        {
            frame = null;

            if (isActive())
            {
                const stick = this.#isNearBottom();

                this.#renderReplyBody(view, job.latest);

                if (stick)
                {
                    this.#scrollToBottom(true);
                }
            }
        };

        job.api = new AITinyAPI(
            {
                endpoint:    this.overlay.api.streamUrl("sidecarAsk"),
                service:     String(this.options.service ?? ""),
                stream,
                extraFields: {
                    op:              "reply",
                    conversation_id: this.#save ? job.conversationId : 0,
                    model:           this.#model || null,
                    images:          images.map(image => image.dataUri),
                },
            },
            {
                streamingResponse:    text =>
                {
                    if (job.stopped)
                    {
                        // Stop as soon as the stream lets us.
                        job.api.abort();

                        return;
                    }

                    job.latest = text;

                    if (frame === null && isActive())
                    {
                        frame = requestAnimationFrame(renderPartial);
                    }
                },
                finishedStreaming:    text =>
                {
                    replyText = job.stopped ? job.latest : text;
                },
                nonStreamingResponse: data =>
                {
                    const result = Array.isArray(data) ? data[0] : data;

                    replyText = typeof result?.reply === "string" ? result.reply : "";
                    messageId = result?.message_id ?? null;
                },
            }
        );

        job.api.setCleanText(false);

        try
        {
            await job.api.generate(
                "custom",
                this.#save ? [] : [text],
                this.#save ? [] : history,
                this.#tone,
                files
            );
        }
        catch (e)
        {
            failure = e;
        }

        if (frame !== null)
        {
            cancelAnimationFrame(frame);
        }

        // A stopped non-streaming request is abandoned: whatever it returns is not shown.
        if (job.stopped && !stream)
        {
            replyText = "";
            failure   = null;
        }

        // Store a streamed reply, even a partial one, even if the user moved on.
        if (!failure && replyText.trim() !== "" && this.#save && stream && job.conversationId > 0)
        {
            try
            {
                const saved = await this.overlay.api.call("sidecarAsk", "saveReply", {
                    conversation_id: job.conversationId,
                    content:         replyText,
                });

                messageId = saved?.message_id ?? null;
            }
            catch (e)
            {
                if (isActive())
                {
                    this.#showError(e.message);
                }
            }
        }

        if (this.#job === job)
        {
            this.#job = null;
            this.#setBusy(false);
        }

        if (!isActive())
        {
            return;
        }

        this.#els.messages.removeAttribute("aria-busy");

        if (failure || replyText.trim() === "")
        {
            view.remove();

            if (failure && !(job.stopped && failure.name === "AbortError"))
            {
                this.#showError(failure.message || Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE"));
            }
            else if (!job.stopped)
            {
                this.#showError(Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_EMPTY"));
            }

            this.#updateControls();

            return;
        }

        reply.id      = messageId;
        reply.content = replyText;
        reply.created = new Date().toISOString();

        this.#messages.push(reply);
        view.replaceWith(this.#renderMessage(reply));
        this.#updateControls();

        if (this.#isNearBottom(SCROLL_SLACK * 4))
        {
            this.#scrollToBottom(true);
        }

        if (firstReply && !this.#titleEdited)
        {
            this.#generateTitle(text, replyText, run);
        }
    }

    /**
     * Stops the reply being received, if any.
     *
     * A streamed reply stops at the next chunk and keeps what arrived. A non-streaming request can't be stopped on the
     * server; its result is ignored.
     *
     * @returns {void}
     */
    #stopReply()
    {
        const job = this.#job;

        if (!job || job.stopped)
        {
            return;
        }

        job.stopped = true;
        job.api?.abort();

        // Still storing the message: #send() stops once it is stored.
        if (job.api === null)
        {
            if (this.#els.send)
            {
                this.#els.send.disabled = true;
            }

            return;
        }

        if (!this.options.stream)
        {
            this.#run++;
            this.#job = null;
            this.#setBusy(false);
            this.#els.messages.removeAttribute("aria-busy");
            this.#els.messages.querySelector(".aitiny-sidecar-msg-pending")?.remove();
            this.#updateControls();

            return;
        }

        if (this.#els.send)
        {
            this.#els.send.disabled = true;
        }
    }

    /**
     * Stops the reply being received, if any, and lets the tab move on to another conversation at once. What the
     * stopped request still does (storing the message, a partial streamed reply) is not shown.
     *
     * @returns {void}
     */
    #detachReply()
    {
        this.#stopReply();
        this.#run++;

        if (this.#job)
        {
            this.#job = null;
            this.#setBusy(false);
        }

        this.#els.messages.removeAttribute("aria-busy");
    }

    /**
     * Asks the AI for a title, in the background. Failures keep the current title.
     *
     * @param   {string} message  The first message.
     * @param   {string} reply    The first reply.
     * @param   {number} run
     * @returns {void}
     */
    #generateTitle(message, reply, run)
    {
        const conversationId = this.#conversationId;
        const data           = this.#save && conversationId > 0
            ? {conversation_id: conversationId, model: this.#model || null}
            : {message, reply, model: this.#model || null};

        this.overlay.api.call("sidecarAsk", "title", data)
            .then(result =>
            {
                if (run === this.#run && conversationId === this.#conversationId && !this.#titleEdited
                    && typeof result?.title === "string" && result.title.trim() !== "")
                {
                    this.#setTitle(result.title);
                }
            })
            .catch(() => {});
    }

    // --- Delete -------------------------------------------------------------------------------------------------------

    /**
     * Deletes the conversation (no confirmation: it's an explicit action) and starts a new one.
     *
     * @returns {Promise<void>}
     */
    async #delete()
    {
        this.#stopReply();

        if (!this.#save || this.#conversationId <= 0)
        {
            this.startNew();
            this.#els.input.focus();

            return;
        }

        const id = this.#conversationId;
        let result;

        try
        {
            result = await this.overlay.api.call("sidecarConversations", "delete", {id});
        }
        catch (e)
        {
            this.#showError(e.message);

            return;
        }

        if (id !== this.#conversationId)
        {
            return;
        }

        this.startNew();
        toast(this.overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DELETED"), "success");

        if (result?.hadProcessed)
        {
            this.#els.notices?.append(memoryNotice(this.options.profileUrl));
        }

        this.#els.input.focus();
    }

    // --- Title --------------------------------------------------------------------------------------------------------

    /**
     * @param   {string} title
     * @returns {void}
     */
    #setTitle(title)
    {
        this.#title = title;

        if (this.#els.title)
        {
            this.#els.title.textContent = title;
        }
    }

    /**
     * Shows the title editor.
     *
     * @returns {void}
     */
    #startRename()
    {
        const {titleView, titleForm, titleInput} = this.#els;

        if (!titleForm || !titleInput)
        {
            return;
        }

        titleInput.value = this.#title;

        if (titleView)
        {
            titleView.hidden = true;
        }

        titleForm.hidden = false;
        titleInput.focus();
        titleInput.select();
    }

    /**
     * Hides the title editor.
     *
     * @param   {boolean} [focus]  Move the focus back to the pencil button.
     * @returns {void}
     */
    #cancelRename(focus = false)
    {
        if (this.#els.titleForm)
        {
            this.#els.titleForm.hidden = true;
        }

        if (this.#els.titleView)
        {
            this.#els.titleView.hidden = false;
        }

        if (focus)
        {
            this.#els.rename?.focus();
        }
    }

    /**
     * Renames the conversation.
     *
     * @param   {string} title
     * @returns {Promise<void>}
     */
    async #rename(title)
    {
        title = String(title).replace(/\s+/g, " ").trim().slice(0, 255);

        if (title === "" || title === this.#title)
        {
            this.#cancelRename(true);

            return;
        }

        if (this.#save && this.#conversationId > 0)
        {
            const id = this.#conversationId;

            try
            {
                const result = await this.overlay.api.call("sidecarConversations", "rename", {id, title});

                if (id === this.#conversationId)
                {
                    this.#titleEdited = true;
                    this.#setTitle(typeof result?.title === "string" && result.title !== "" ? result.title : title);
                }
            }
            catch (e)
            {
                toast(this.overlay, e.message, "danger");

                return;
            }
        }
        else
        {
            // Not saved yet (or never): keep it here. A conversation created later gets this title.
            this.#titleEdited = true;
            this.#setTitle(title);
        }

        this.#cancelRename(true);
    }

    // --- Options ------------------------------------------------------------------------------------------------------

    /**
     * Shows or hides the Options panel.
     *
     * @returns {void}
     */
    #toggleOptions()
    {
        const {options: button, optionsPanel} = this.#els;

        if (!optionsPanel)
        {
            return;
        }

        const show          = optionsPanel.hidden;
        optionsPanel.hidden = !show;
        button?.setAttribute("aria-expanded", show ? "true" : "false");

        if (show)
        {
            this.#loadChoices();
            this.#els.model?.focus();
        }
    }

    /**
     * Loads the model and tone choices (once per page) and fills the selects.
     *
     * @returns {Promise<void>}
     */
    async #loadChoices()
    {
        if (this.#choices)
        {
            return;
        }

        if (!choicesPromise)
        {
            choicesPromise = this.overlay.api.call("sidecarAsk", "options");
            choicesPromise.catch(() =>
            {
                choicesPromise = null;
            });
        }

        this.#setOptionsStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_LOADING"), "muted");

        try
        {
            const choices = await choicesPromise;

            this.#choices = {
                models:       Array.isArray(choices?.models) ? choices.models.filter(m => typeof m === "string") : [],
                tones:        choices?.tones && typeof choices.tones === "object" ? choices.tones : {},
                defaultModel: typeof choices?.defaultModel === "string" ? choices.defaultModel : "",
                defaultTone:  typeof choices?.defaultTone === "string" ? choices.defaultTone : "",
            };

            this.#setOptionsStatus("");
        }
        catch (e)
        {
            this.#choices = null;
            this.#setOptionsStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_OPTIONS"));
        }

        this.#fillChoices();
        this.#syncOptionControls();
    }

    /**
     * Fills the model and tone selects.
     *
     * @returns {void}
     */
    #fillChoices()
    {
        const {model, tone} = this.#els;
        const choices       = this.#choices ?? {models: [], tones: {}, defaultModel: "", defaultTone: ""};
        const option        = (value, label) => el("option", {text: label, attrs: {value}});
        const defaultLabel  = name => name
            ? sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DEFAULT_NAMED"), name)
            : Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_DEFAULT");

        model?.replaceChildren(
            option("", defaultLabel(choices.defaultModel)),
            ...choices.models.map(name => option(name, name)),
            option(CUSTOM_MODEL, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_OTHER_MODEL"))
        );

        tone?.replaceChildren(
            option("", defaultLabel(choices.tones[choices.defaultTone] ?? "")),
            ...Object.entries(choices.tones).map(([key, label]) => option(key, String(label)))
        );
    }

    /**
     * Shows the conversation's model and tone in the Options panel.
     *
     * @returns {void}
     */
    #syncOptionControls()
    {
        const {model, modelWrapper, modelCustom, tone} = this.#els;

        if (model)
        {
            const known  = [...model.options].some(item => item.value === this.#model && item.value !== CUSTOM_MODEL);
            const custom = this.#model !== "" && !known;

            // Without the list (not loaded, or failed), any model is typed in.
            if (custom && ![...model.options].some(item => item.value === CUSTOM_MODEL))
            {
                model.append(el("option", {
                    text:  Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_OTHER_MODEL"),
                    attrs: {value: CUSTOM_MODEL},
                }));
            }

            model.value = custom ? CUSTOM_MODEL : this.#model;

            if (modelCustom)
            {
                modelCustom.value = custom ? this.#model : "";
            }

            if (modelWrapper)
            {
                modelWrapper.hidden = !custom;
            }
        }

        if (tone)
        {
            const known = [...tone.options].some(item => item.value === this.#tone);

            tone.value = known ? this.#tone : "";
        }
    }

    /**
     * The model select changed.
     *
     * @returns {void}
     */
    #onModelSelect()
    {
        const {model, modelWrapper, modelCustom} = this.#els;

        if (model.value === CUSTOM_MODEL)
        {
            if (modelWrapper)
            {
                modelWrapper.hidden = false;
            }

            modelCustom?.focus();

            // Saved when a valid name is typed.
            return;
        }

        if (modelWrapper)
        {
            modelWrapper.hidden = true;
        }

        this.#model = model.value;
        this.#setOptionsStatus("");
        this.#persistOptions();
    }

    /**
     * A model name was typed.
     *
     * @returns {void}
     */
    #onModelCustom()
    {
        const value = (this.#els.modelCustom?.value ?? "").trim();

        if (value !== "" && !MODEL_PATTERN.test(value))
        {
            this.#setOptionsStatus(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ERR_MODEL"));

            return;
        }

        this.#setOptionsStatus("");
        this.#model = value;
        this.#persistOptions();
    }

    /**
     * Saves the model and tone of a saved conversation. Unsaved conversations keep them in the page; a conversation
     * created later gets them with its first message.
     *
     * @returns {void}
     */
    #persistOptions()
    {
        if (!this.#save || this.#conversationId <= 0)
        {
            return;
        }

        this.overlay.api.call("sidecarAsk", "setOptions", {
            conversation_id: this.#conversationId,
            model:           this.#model || null,
            tone:            this.#tone || null,
        }).catch(e => this.#setOptionsStatus(e.message));
    }

    /**
     * @param   {string} message
     * @param   {string} [type]   `danger` or `muted`.
     * @returns {void}
     */
    #setOptionsStatus(message, type = "danger")
    {
        const status = this.#els.optionsState;

        if (!status)
        {
            return;
        }

        status.textContent = message;
        status.classList.toggle("text-danger", type === "danger");
        status.classList.toggle("text-body-secondary", type !== "danger");
    }

    // --- Selected images ----------------------------------------------------------------------------------------------

    /**
     * Adds images selected on the page, as data URIs, if the AI service takes their type.
     *
     * @param   {Array<{src: string, dataUri: string|null}>} images
     * @returns {Promise<void>}
     */
    async #addSelectedImages(images)
    {
        const mimeTypes = (Array.isArray(this.options.attachments?.mimeTypes) ? this.options.attachments.mimeTypes : [])
            .map(type => String(type).toLowerCase())
            .filter(type => type.startsWith("image/"));

        if (!mimeTypes.length)
        {
            toast(this.overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGES_UNSUPPORTED"), "warning");

            return;
        }

        const run    = this.#run;
        let failed   = 0;
        let tooMany  = false;

        for (const image of images)
        {
            if (this.#images.length >= MAX_IMAGES)
            {
                tooMany = true;

                break;
            }

            const src     = typeof image?.src === "string" ? image.src : "";
            const dataUri = typeof image?.dataUri === "string" && image.dataUri.startsWith("data:image/")
                ? image.dataUri
                : await this.#downloadImage(src);
            const mime    = dataUri ? dataUriMime(dataUri) : "";

            if (run !== this.#run)
            {
                return;
            }

            if (!dataUri || !mimeTypes.includes(mime))
            {
                failed++;

                continue;
            }

            this.#images.push({dataUri, mime, name: imageName(src, this.#images.length + 1, mime)});
        }

        this.#renderImages();

        if (failed)
        {
            toast(this.overlay, Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGES_FAILED"), "warning");
        }

        if (tooMany)
        {
            toast(this.overlay, sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGES_TOO_MANY"), MAX_IMAGES), "warning");
        }
    }

    /**
     * Downloads an image (same origin, or allowed by CORS) as a data URI.
     *
     * @param   {string} src
     * @returns {Promise<string|null>}
     */
    async #downloadImage(src)
    {
        if (!src)
        {
            return null;
        }

        try
        {
            const response = await fetch(new URL(src, document.baseURI).href, {credentials: "same-origin"});
            const blob     = response.ok ? await response.blob() : null;

            if (!blob || !blob.type.startsWith("image/"))
            {
                return null;
            }

            return await new Promise((resolve, reject) =>
            {
                const reader   = new FileReader();
                reader.onload  = () => resolve(String(reader.result));
                reader.onerror = () => reject(reader.error);
                reader.readAsDataURL(blob);
            });
        }
        catch (e)
        {
            return null;
        }
    }

    /**
     * Shows the images which go with the next message.
     *
     * @returns {void}
     */
    #renderImages()
    {
        const list = this.#els.images;

        if (!list)
        {
            return;
        }

        list.replaceChildren(...this.#images.map((image, index) =>
        {
            const thumbnail = el("img", {attrs: {alt: image.name, width: 48, height: 48}});
            const remove    = el("button", {
                className: "btn btn-sm btn-danger aitiny-sidecar-ask-image-remove",
                attrs:     {
                    type:         "button",
                    title:        sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_REMOVE_IMAGE"), image.name),
                    "aria-label": sprintf(Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_REMOVE_IMAGE"), image.name),
                },
            }, [icon("xmark")]);

            // Only data:image/ URIs get here.
            thumbnail.src = image.dataUri;

            remove.addEventListener("click", () =>
            {
                this.#images.splice(index, 1);
                this.#renderImages();
                this.#els.input.focus();
            });

            return el("li", {className: "aitiny-sidecar-ask-image"}, [thumbnail, remove]);
        }));

        list.hidden = this.#images.length === 0;
    }

    // --- Rendering ----------------------------------------------------------------------------------------------------

    /**
     * Renders a message. User messages are text; replies are Markdown, rendered through marked and DOMPurify.
     *
     * @param   {Object}  message
     * @param   {Object}  [args]
     * @param   {boolean} [args.pending]  A reply still being written.
     * @returns {HTMLElement}
     */
    #renderMessage(message, {pending = false} = {})
    {
        const isUser = message.role === "user";
        const author = Joomla.Text._(isUser ? "PLG_SYSTEM_AITINY_SIDECAR_JS_YOU" : "PLG_SYSTEM_AITINY_SIDECAR_JS_AI");
        const header = el("div", {className: "aitiny-sidecar-msg-header"}, [
            el("span", {className: "aitiny-sidecar-msg-author", text: author}),
        ]);
        const when   = formatDateTime(message.created);

        if (when)
        {
            header.append(el("time", {
                className: "aitiny-sidecar-msg-time",
                text:      when,
                attrs:     {datetime: message.created},
            }));
        }

        const body    = el("div", {className: "aitiny-sidecar-msg-body"});
        const article = el("article", {
            className: `aitiny-sidecar-msg aitiny-sidecar-msg-${isUser ? "user" : "assistant"}`
                       + (pending ? " aitiny-sidecar-msg-pending" : ""),
        }, [header, body]);

        if (isUser)
        {
            body.textContent = message.content;

            const attachments = (Array.isArray(message.attachments) ? message.attachments : [])
                .filter(item => item && typeof item.name === "string" && item.name !== "");

            if (attachments.length)
            {
                article.append(el("ul", {
                    className: "aitiny-sidecar-msg-attachments list-unstyled",
                    attrs:     {"aria-label": Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_ATTACHMENTS_LABEL")},
                }, attachments.map(item => el("li", {}, [
                    icon(String(item.mime ?? "").startsWith("image/") ? "image" : "paperclip"),
                    el("span", {text: item.name}),
                ]))));
            }

            return article;
        }

        if (pending)
        {
            body.append(el("span", {className: "aitiny-sidecar-msg-thinking"}, [
                el("span", {className: "spinner-border spinner-border-sm", attrs: {"aria-hidden": "true"}}),
                el("span", {text: Joomla.Text._("PLG_SYSTEM_AITINY_SIDECAR_JS_THINKING")}),
            ]));

            return article;
        }

        renderMarkdownInto(body, message.content);
        header.append(createCopyMenu(() => message.content, this.overlay));

        return article;
    }

    /**
     * Updates a reply still being written.
     *
     * @param   {HTMLElement} view
     * @param   {string}      markdown
     * @returns {void}
     */
    #renderReplyBody(view, markdown)
    {
        const body = view.querySelector(".aitiny-sidecar-msg-body");

        if (body && markdown !== "")
        {
            renderMarkdownInto(body, markdown);
        }
    }

    /**
     * @param   {number} [slack]
     * @returns {boolean}  Is the conversation scrolled (nearly) to the bottom?
     */
    #isNearBottom(slack = SCROLL_SLACK)
    {
        const scroll = this.#els.scroll;

        return !scroll || scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < slack;
    }

    /**
     * @param   {boolean} [force]
     * @returns {void}
     */
    #scrollToBottom(force = false)
    {
        const scroll = this.#els.scroll;

        if (scroll && (force || this.#isNearBottom()))
        {
            scroll.scrollTop = scroll.scrollHeight;
        }
    }

    /**
     * Shows an error under the conversation.
     *
     * @param   {string} message
     * @returns {void}
     */
    #showError(message)
    {
        if (!this.#els.errors)
        {
            toast(this.overlay, message, "danger");

            return;
        }

        this.#els.errors.replaceChildren(alertBox(message || Joomla.Text._("PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE")));
        this.#scrollToBottom(true);
    }

    /**
     * @returns {void}
     */
    #clearError()
    {
        this.#els.errors?.replaceChildren();
    }

    /**
     * Switches the Send button between Send and Stop.
     *
     * @param   {boolean} busy
     * @returns {void}
     */
    #setBusy(busy)
    {
        const {send, sendIcon, sendLabel} = this.#els;

        send.disabled = false;
        send.classList.toggle("btn-primary", !busy);
        send.classList.toggle("btn-danger", busy);

        if (sendIcon)
        {
            sendIcon.className = `fa fa-fw ${busy ? "fa-stop" : "fa-paper-plane"}`;
        }

        const label = Joomla.Text._(busy ? "PLG_SYSTEM_AITINY_SIDECAR_JS_STOP" : "PLG_SYSTEM_AITINY_SIDECAR_JS_SEND");

        if (sendLabel)
        {
            sendLabel.textContent = label;
        }
        else
        {
            send.textContent = label;
        }

        this.#attachments?.setDisabled(busy);
        this.#updateControls();
    }

    /**
     * Enables / disables the toolbar and shows / hides the warning, as the conversation's state requires.
     *
     * @returns {void}
     */
    #updateControls()
    {
        const {export: exportButton, delete: deleteButton, warning, send} = this.#els;
        const hasMessages = this.#messages.length > 0;

        if (exportButton)
        {
            exportButton.disabled = !hasMessages;
        }

        if (deleteButton)
        {
            deleteButton.disabled = !hasMessages && this.#conversationId <= 0;
        }

        // The full warning is there until the first message.
        if (warning)
        {
            warning.hidden = hasMessages;
        }

        if (send && !this.#job)
        {
            send.disabled = this.#loading;
        }
    }
}
