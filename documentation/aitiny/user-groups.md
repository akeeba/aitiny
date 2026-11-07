# How user groups are handled

AITiny controls who can use each of its features in two different ways:

* The AI features of the **editor** and of the **article edit page** –Generate, the Writing Tools, custom actions, ALT
  text generation, image generation and editing, Auto-fill Meta– use Joomla's **Access levels**. See [Editor
  features](#editor) below.
* The features of the **[AI Assistant](sidecar.md)** –the AI Assistant itself, saved conversations, the memory file and
  Dream– use **allowed and denied user groups**. See [AI Assistant features](#overlay) below.

> [!CAUTION]
> NEVER SELECT THE Public OR Guest USER GROUPS, OR THE Public OR Guest ACCESS LEVELS, IN THE OPTIONS OF AITINY'S
> FEATURES. Giving non-logged-in users access to AITiny is extremely inadvisable, and can result in exorbitant charges.
>
> Using commercial AI services is expensive. Even if you only intend to use AI for very specific use cases, it is still
> possible for a malicious user to write content in a way that subverts the AI service integration for generic AI
> queries at your expense, or simply run a multitude of AI queries to cause financial harm to you. It is, therefore,
> strongly recommended that you only allow use of AITiny to a small number of **trusted** users. We also strongly
> recommend that you monitor the use of your AI service closely and apply reasonable spending limits to avoid mishaps.
> An ounce of caution is worth a pound of cure.

## <a id="plugin-access"></a>The plugin's own Access

> [!IMPORTANT]
> The **Access** option of the System - AITiny plugin itself MUST ALWAYS be set to **Public**. This has always been the
> case. Control who can use AITiny with the feature options described below, never with the plugin's own Access.

Like every Joomla plugin, the System - AITiny plugin has an **Access** option, in the sidebar of its options page. This is
not the same as the Access options of AITiny's features, and the caution above about never selecting Public does not
apply to it.

Joomla only loads a plugin for users who have the plugin's Access level, and AITiny has to be loaded in places where
there is no logged-in user, or before Joomla knows who the user is:

* Joomla's command line application (`cli/joomla.php`), including AITiny's [image commands](cli-integration.md).
* Joomla's Scheduled Tasks, including the [Dream tasks](memory.md#triggers), whether they run from the command line, a
  web cron or the Lazy Scheduler. They run as a guest.
* The Joomla API application, which AITiny's [Joomla API](joomla-api.md) endpoints use.
* Deleting users from the command line (`user:delete`), which must also delete their AI conversations and memory file.

With any Access level other than Public, AITiny silently does nothing in these places. Opening AITiny to everyone is not
what the plugin's Access does: every AITiny feature still checks its own Access level or user groups, and refuses users
who don't have them.

AITiny warns you when its Access is not Public. Users who can use AITiny or edit plugins see a notice on backend pages;
those who can edit plugins also get a **Set the Access to Public** button in it, which fixes the setting with one click,
and everyone else is asked to contact an administrator. The plugin's options page shows the same warning at the top.

## <a id="editor"></a>Editor features

Each AI feature of the editor and the article edit page has an **Access** option in its own tab of the plugin options:
AI Generate, each writing tool (Proofread, Friendly, Professional, Concise and Custom…), each custom action, the ALT
Generator, Images (image generation and editing) and the Meta Generator (Auto-fill Meta). Only users who have that
Access level can use the feature. There is no user group option for these features, and no option which applies to
all of them at once.

By default, every **Access** option is set to the Super Users Access level. The empty choice at the top of the list,
**- Default (Super Users) -**, also means Super Users only, as does an option which was never saved.

If you want to give, for example, your site's editors access to the Writing Tools, create an Access level in **Users**,
**Access Levels** which includes their user group (and the Super Users group), and select it in the **Access** option of
each writing tool.

## <a id="overlay"></a>AI Assistant features

The AI Assistant and three of its features each have two user group options in the plugin options:

| Feature | Plugin options tab | What it controls |
| --- | --- | --- |
| AI Assistant | [AI Assistant](plugin-params.md#params-sidecar) | Who sees the AI Assistant at all. |
| Conversations | [Conversations](plugin-params.md#params-conversations) | Whose conversations are saved. |
| Memory | [Memory](plugin-params.md#params-memory) | Who has a memory file. |
| Dream (experimental) | [Dream](plugin-params.md#params-dream) | Whose memory file Dream updates. |

**Allowed user groups**. Members of these groups can use the feature. Default: Super Users.

**Denied user groups**. Members of these groups can NOT use the feature. Default: none.

The rules are:

* A user can use a feature when they belong to **at least one** of its allowed groups, and to **none** of its denied
  groups.
* **Deny wins.** A user who is in both an allowed and a denied group can't use the feature.
* **Child groups are included.** Selecting a group also selects all of its child groups, as everywhere else in Joomla.
  Selecting Manager allows Administrator too, since Administrator is a child group of Manager in a default Joomla
  installation. The same goes for denied groups.
* If you select no allowed group at all, only Super Users are allowed.
* It's about groups, not permissions. A user who has the Super User permission through a group other than Super Users is
  not allowed unless you select that group too. Likewise, putting a Super User in a denied group denies them the
  feature.
* The features depend on each other. Conversations, Memory and Dream are only available to users who can use the AI
  Assistant. Dream is only available to users who can also save conversations and have a memory file.

On top of that, the AI Assistant is only ever shown to users who can log into the backend, and only if they can use the
Ask tab (the **Custom…** writing tool's Access) or the Image tab (the **Images** tab's Access).

> [!WARNING]
> Do not select the Public user group in the allowed groups. In a default Joomla installation every other group,
> including Super Users, is one of its child groups, so this allows everyone who can log into the backend.

### Example: keeping one person away from AI

A site has five administrators. One of them, John, is very much against AI, and does not want to see anything to do with
it. Instead of showing John the AI Assistant and letting him turn it off in his AI Preferences, create a user group,
e.g. “No AI”, add John to it, and select it in the **Denied user groups** of the AI Assistant tab. John will never see
the AI Assistant, its button, or the AI Preferences tab. Let John live happily in the Stone Age; he's a damn good
illustration artist.

### Groups and AI Preferences

The user groups decide what each user **may** use. Within that, each user can turn the AI Assistant, saved
conversations, Memory and Dream off for themselves, in their [AI Preferences](sidecar-preferences.md). A user can never
turn on a feature their groups don't allow.
