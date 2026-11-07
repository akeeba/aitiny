# Memory and Dream

The [AI Assistant](sidecar.md) can remember a few things about each user, and use them in every conversation. This is
done by two features:

* **Memory**. A short, per-user Markdown document –the _memory file_– which is sent to the AI with every message in the
  [Ask](sidecar-ask.md) tab. It is created automatically, and the user can read and edit it.
* **Dream** (experimental). Reads the user's saved conversations after they have gone quiet, and updates their memory
  file with the preferences, opinions and decisions it finds in them. Many AI chat services have a similar feature.

Memory is enabled by default. Dream is **experimental** and disabled by default.

> [!IMPORTANT]
> Dream is **experimental**. Whether the memories it writes are useful depends on the AI model, the conversations, and
> the language you write in; this is something we cannot test automatically. Please tell us how it works for you.

## <a id="why"></a>Why does this make for better answers?

An AI model knows nothing about you. Every conversation starts from a blank slate, so you have to repeat the same things
over and over: which language you write in, that your site runs on Joomla 5 and not Joomla 3, that you use JCE and not
TinyMCE, that you prefer British spelling, that you never want emojis in your articles.

The memory file gives the AI that background at the start of every conversation. Because the AI knows who it's talking
to, its answers fit you and your site better on the first try, and you spend less time correcting it. With the site
details turned on, the AI also knows the Joomla, database and PHP versions of your site, so it doesn't give you
instructions for a different version.

Dream takes the busywork out of keeping the memory file up-to-date. When you tell the AI in passing that “SP Page
Builder is a hundred times easier than the core content manager”, or that you decided to stop using a certain extension,
Dream notices and writes it down, so the next conversation already knows.

## <a id="memory-file"></a>The memory file

When a user with Memory enabled sends their first message in the Ask tab, and they don't have a memory file yet, AITiny
creates one for them. It has:

* their name;
* their preferred language, as a language tag such as `el-GR` followed by the language's name in that language. AITiny
  uses the backend language set in the user's account or, failing that, their frontend language; if neither is set, the
  language most of the user's articles are written in (ignoring articles set to All languages); if there are none
  either, the site's default language;
* the empty sections _About me_, _Preferences_ and _Decisions_, for the user and Dream to fill in.

The memory file is sent to the AI with every message, as part of the system prompt, under the heading “What you know
about the user”. If the user's **Send site details with the memory** preference is Yes (the default), a line with the
Joomla, database and PHP versions follows. These versions are worked out for every message, so they are always current;
they are never stored in the memory file.

The memory file can have up to 4,000 characters. AITiny keeps its last 10 versions, so you can go back to an earlier
one.

Only the user can see and change their own memory file, in the **AI Preferences** tab of their user account. Super Users
and other administrators can't see it in the user edit page. It is, however, stored unencrypted in the database, and it
is included in privacy exports; see [Privacy and the AI Assistant](security-considerations.md#overlay-privacy). See [My
memory file](sidecar-preferences.md#memory-file) for the controls: editing, resetting, restoring an earlier version, and
deleting it.

## <a id="dream"></a>Dream (experimental)

Dream reads the new messages of a user's saved conversations and rewrites their memory file to include what it learned.

### What Dream records, and what it never records

Dream only records durable preferences, opinions and decisions of the user about working with their site and its tools:
writing style, tone, language, formatting, editors, extensions, workflows, conventions, likes and dislikes. For example,
“Prefers TinyMCE over JCE”, or “Writes article titles in sentence case”. It does not record one-off requests, the
content of the articles the user worked on, or anything temporary.

Dream is instructed to **never** record the following, even when the user says it about themselves: political opinions;
health, including mental health and disabilities; religious or philosophical beliefs; trade-union membership; sex life
or sexual orientation; racial or ethnic origin; genetic or biometric data. These are the special categories of personal
data of the GDPR. It is also told never to record passwords, API keys or other secrets, or personal information about
other people.

> [!NOTE]
> These are instructions to an AI model, not guarantees. A model can make mistakes. That's one more reason to follow the
> warning shown in the Ask tab and not send personal or sensitive information to the AI in the first place. Users can
> always read and edit their memory file.

Only what the **user** wrote –typed or pasted– can create or confirm a memory. The AI's replies are only used to
understand what the user was replying to; they never create or confirm a memory. Otherwise, the AI would repeat
something from the memory file in a reply, Dream would read that reply as a confirmation, and the memory would never
expire.

The prompts Dream uses are fixed, and can't be changed in the plugin options. You can read them in the file
`plugins/system/aitiny/src/dream.json` on your site.

### How a Dream run works

Every time Dream runs, it does the same _step_, for one user, with one request to the AI service:

1. It takes a lock for that user, so that no other Dream run works on the same user at the same time. If another run
   holds the lock, it gives up. A lock lasts at most 15 minutes, so a run which crashed can't block a user forever.
2. It picks the user's conversations which have been idle for long enough (see [The idle rule](#idle)), oldest first,
   and their messages which Dream has not read yet: up to 30 messages in total.
3. It marks those messages as read, **before** asking the AI anything. Messages which arrive while Dream is working are
   left for the next run.
4. It sends the AI the current memory file and the new messages, each conversation's new messages preceded by the two
   messages before them, for context. Very long messages are shortened: the user's messages to 4,000 characters, the
   AI's to 1,500.
5. It asks the AI for the complete, updated memory file.
6. It checks the result (see [Date tags](#tags)). If the result breaks the rules, it is thrown away and the memory file
   stays as it was.
7. It removes expired entries, and makes sure the memory file is not over 4,000 characters.
8. It saves the memory file, if anything changed, as a new version “updated by Dream”, and releases the lock.

Each conversation records the last message Dream read. Dream only ever reads messages which arrived after that, with a
little context before them; it never reads a whole conversation again. This also means that if you remove an entry from
your memory file, Dream won't put it back by reading the same old conversation again. It will only come back if you say
it again in a new message.

Since the messages are marked as read before the AI is asked, a failed request –the AI service is down, out of credits,
or the model name is wrong– means those messages are skipped, not retried. The same happens when the AI's result is
thrown away. This is intentional: it prevents paying again and again for a request which keeps failing.

## <a id="tags"></a>Date tags and how memories expire

Every line Dream writes, or confirms, ends with a _date tag_: a space, and the year and month in parentheses. For
example:

```markdown
- Prefers TinyMCE over JCE. (2026-11)
```

The rules are:

* **Lines without a date tag are permanent.** They were written by the user (or are part of the memory file AITiny
  created), and Dream must keep them exactly as they are, word for word, even when a conversation contradicts them.
  AITiny checks this: if a single line without a date tag is changed or missing in Dream's result, the result is thrown
  away and the memory file stays as it was.
* When a newer message contradicts a line with a date tag, Dream replaces that line with the new information, tagged
  with the current month.
* When a newer message confirms a line with a date tag, Dream changes its date tag to the current month.
* New lines Dream adds without a date tag get the current month's date tag automatically. Date tags in the future are
  changed to the current month.
* **Expiry.** At the end of every run, lines whose date tag is more than **Forget after (months)** months old (12 by
  default) are removed. With the default, in November 2026 a line tagged `(2025-11)` is kept, but one tagged `(2025-10)`
  is removed.
* **Size cap.** If the memory file is still longer than 4,000 characters, the lines with the oldest date tags are
  removed first, until it fits. Lines without a date tag are never removed this way.
* Headings and empty lines are structure; they never have date tags, and never expire.

Dream's result is also thrown away if it's empty, longer than 4,000 characters, or less than half the length of the
previous version when that was 400 characters or longer. A sudden, drastic shrink is much more likely to be an accident
than a decision.

Expiry and the size cap are applied by AITiny, not by the AI model, so they work the same with every model.

> [!TIP]
> You decide what is permanent. Remove the date tag from a line Dream wrote, and it becomes your line: Dream will never
> change or remove it. Add a date tag to one of your lines, and Dream may update it, and it will expire when it gets
> old. To remove a line without a date tag, edit your memory file yourself.

## <a id="triggers"></a>When does Dream run?

There are three ways to run Dream. They all run the same step described above.

### When the AI Assistant opens

This is the default (**Run Dream**: _When the AI Assistant opens_). When a user opens the AI Assistant, or clicks
**New** in the Ask tab, their browser asks the server, in the background, to run one Dream step **for that user's own
conversations**. The server only does so if Dream is enabled for that user, the **Minutes between runs** (15 by default)
have passed since Dream last ran for them, and no other run is working on them. Nothing is shown to the user, nothing
waits for it, and any problems are only written to AITiny's log file, when its **Debug Log** option is enabled.

* **Pros.** It needs no setup at all. It works on any site.
* **Cons.** It adds load to your server at the moment someone opens the AI Assistant or starts a new conversation: a PHP
  process stays busy for as long as the AI takes to reply. It only processes the conversations of users who keep using
  the AI Assistant; the last conversations of someone who stops using it are never read. It processes at most 30
  messages per run.
* **Overlapping runs.** Opening several backend pages at about the same time –for example, opening a few links in new
  browser tabs– can send several of these requests at once. Only one of them can work on the same user at a time: the
  others find the user locked, and stop right away.

### Scheduled Tasks

AITiny adds two task types to Joomla's Scheduled Tasks. Create one in **System**, **Manage**, **Scheduled Tasks**,
**New**:

**AITiny - Dream (experimental)**

Runs as many steps as fit in its **Time budget (seconds)** (10 by default), for as many users as there is work for. It
starts no new step after 80% of that time. When there is work left, it tells Joomla it will resume, and Joomla runs it
again soon, until there is nothing left to do.

It works with every way of running Scheduled Tasks: the Lazy Scheduler, web cron, and the command line. Keep the time
budget low with the Lazy Scheduler and web cron; these run tasks in a web request, which is subject to your server's
time limits. One step is one AI request, which can take longer than the time budget.

**AITiny - Dream, command line only (experimental)**

Processes all the work, for all users, in one go. It only runs from the command line, for example with a CRON job like
this:

```bash
php /path/to/your/site/cli/joomla.php scheduler:run
```

When you save a task of this type, AITiny makes it “CLI exclusive”, so the Lazy Scheduler and web cron skip it. The
**Run Test** button of the Scheduled Tasks page does not work for this task type: it runs in a web request, so the task
refuses to run.

* **Pros.** You decide when the work happens, e.g. at night. It processes the conversations of all users, including the
  ones who no longer open the AI Assistant. It adds no load when people use the AI Assistant. The command line task can
  process a backlog of any size in one go, without web server time limits.
* **Cons.** You have to set it up. The command line task needs CRON access on your server.

Scheduled Tasks run Dream whatever you choose in **Run Dream**. That option only decides whether opening the AI
Assistant runs Dream too. Choose _With Scheduled Tasks only_ if you've set up a Scheduled Task and don't want the AI
Assistant to add load to your server. If you choose that and create no Scheduled Task, Dream never runs.

> [!IMPORTANT]
> Joomla only loads plugins the current user has access to. Scheduled Tasks running from the command line, web cron or
> the Lazy Scheduler run as a guest. The Access of the System - AITiny plugin (in the plugin's sidebar) must always be
> Public; otherwise Joomla won't load AITiny and the Dream tasks can't run. See
> [The plugin's own Access](user-groups.md#plugin-access).

## <a id="idle"></a>The idle rule, and conversations Dream never reads

Dream does not read a conversation which had a new message in the last **Idle time** minutes (60 by default). There are
two reasons for this:

* A conversation which is still going on is not finished; what the user says at the end often changes what they said at
  the beginning.
* It gives users time to delete a conversation before Dream reads it, if they regret something they wrote.

The limits on how many conversations are kept (**Maximum conversations per user** and **Maximum conversations in
total**, see [Saved conversations](sidecar-conversations.md#retention)) delete the conversations with the oldest last
message when a new one is started. Those can be conversations Dream has not read yet, for example if Dream runs only
when the AI Assistant opens and a user rarely opens it, or if the limits are very low. This is an accepted trade-off:
the limits are there to keep your database small, and they take precedence. If you want Dream to read every
conversation, run it from a Scheduled Task, and keep the limits generous.

## <a id="deleting"></a>Deleting conversations

Deleting a conversation does **not** remove from the memory file what Dream had already learned from it. Dream writes
summaries of preferences, not quotes, and it can't know which conversation a line came from; a line can also have been
confirmed by several conversations.

When you delete a conversation which Dream had read, at least in part, the AI Assistant tells you so, and gives you a
link to your memory file so you can review it and remove anything you don't want there.

## <a id="models"></a>Which AI model should Dream use?

A cheap one. Dream's job is to read a few short messages and rewrite a short document following a few clear rules.
Small, fast, cheap models do this perfectly well, e.g. the latest GPT mini model (OpenAI), the latest Haiku (Anthropic),
or the latest Gemini Flash (Google). You don't need a large, or a reasoning, model. The important rules –keeping your
own lines, expiry, and the size cap– are checked by AITiny, not left to the model.

In the [Dream](plugin-params.md#params-dream) tab of the plugin options you can choose a different AI service and model
for Dream than for the rest of AITiny:

* With **AI Service** set to “Same as the main AI service”, Dream uses the main service's endpoint and API key. Leave
  **Model** empty to use the main model, or type the ID of a cheaper model of the same service.
* With a different **AI Service**, enter its API key (and its Endpoint URL, for Custom) and **always** type a model ID
  in **Model**. Dream does not fall back to the main service's model for a different service.

## <a id="cost"></a>What does it cost?

Memory and Dream use your AI service, with **your site's API key**. Every user's usage is billed to the account of that
key. AITiny has no per-user budget, so keep an eye on your AI service's usage and spending limits.

* **Memory**. The memory file –up to 4,000 characters, about 1,000 tokens– and the optional site details are sent with
  **every** message in the Ask tab. That is a fixed extra cost per message, whether or not the AI needs them.
* **Dream**. Every step is one AI request. Its input is Dream's instructions, the memory file, and up to 30 new messages
  with a little context; its output is the whole memory file. That's usually a few thousand tokens, and up to a few tens
  of thousands when users write long messages. With the AI Assistant trigger there is at most one step per user every
  **Minutes between runs**; with Scheduled Tasks, as many steps as there are conversations to read.
* **Titles**. Unrelated to memory, but worth knowing: the Ask tab asks the AI for a title after the first reply of every
  new conversation. That's one more small request per conversation.

## <a id="providers"></a>Changing AI providers

Saved conversations and memory files were written while talking to a specific AI provider. If you later change the **AI
Service** of the plugin, or Dream's, everything sent from then on goes to the new provider: memory files, which contain
what was learned from past conversations; the whole history of a past conversation a user continues; and the messages
Dream reads. Setting a different AI service for Dream means conversations are also sent to a second provider.

Whether that is acceptable is a policy decision for you, the Super User, which may depend on your privacy policy, your
agreements with the AI providers, and the law that applies to you. AITiny does not ask users about it. If it's not
acceptable, tell your users before switching, or delete the stored data first: setting **Save conversations** or
**Enable memory** to No in the plugin options deletes all conversations, or all memory files, respectively.

## <a id="turning-off"></a>Turning Memory and Dream off

* Setting **Enable memory** to No in the plugin options deletes all memory files and their history, for all users, as
  soon as you save the plugin options.
* Setting **Enable Dream** to No stops Dream. Memory files are kept as they are, including the lines Dream wrote.
* Each user can turn Memory and Dream off for themselves in their [AI Preferences](sidecar-preferences.md). Turning
  Memory off deletes that user's memory file and its history.
* You can allow or deny Memory and Dream per user group. See [How user groups are handled](user-groups.md#overlay).

Dream needs both Memory and saved conversations: a user for whom either is off, for any reason, is never processed by
Dream.
