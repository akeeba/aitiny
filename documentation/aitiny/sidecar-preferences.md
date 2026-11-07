# AI Preferences

Not everyone has the same attitude towards AI. Some people love it, some people hate it, and many value their privacy
more than convenience. While most sites using AITiny only have one or two people using the backend, larger sites can
have many people with very different preferences.

AITiny controls who can use the [AI Assistant](sidecar.md) and its features at two levels:

* **User groups**. The Super User decides which user groups can use the AI Assistant, saved conversations, the memory
  file and Dream, in the plugin options. See [How user groups are handled](user-groups.md#overlay).
* **AI Preferences**. Each user can turn these features on or off for themselves, within what the Super User allows.

## <a id="tab"></a>The AI Preferences tab

AITiny adds an **AI Preferences** tab to the backend user edit page. You can find your own by clicking on your user menu
at the top right of the backend and choosing **Edit Account**, or by editing your user in **Users**, **Manage**.

The tab is only shown when the user being edited is allowed to use at least one of the AI Assistant's features, or when
you are editing your own user and you have a memory file. Each option is only shown when the user being edited is
allowed to use that feature, ignoring their own preferences.

> [!NOTE]
> Other administrators, Super Users included, who edit a user in the backend only see that user's **Use the AI
> Assistant** and **Show the AI button** preferences. The privacy-related preferences –**Save conversations**,
> **Memory**, **Send site details with the memory** and **Dream**– and the memory file are only shown to the user
> themselves, when they edit their own account. This works the same way as Joomla's Multi-factor Authentication
> settings: nobody can opt a user in to, or out of, having their data stored on their behalf.

The options in the **AI Assistant** section of the tab are:

**Use the AI Assistant**

Show the AI Assistant, its button and its keyboard shortcuts on backend pages. When set to No, none of the settings
below apply, and the AI Assistant is not shown to this user at all.

Default: Yes.

**Show the AI button**

Show the **AI Assistant** button, which opens the AI Assistant, in the header of backend pages. The keyboard shortcut
works either way. **Use Global** follows the **Show the AI button** option of the plugin.

Default: Use Global.

**Save conversations**

Save the AI Assistant's conversations in the database, unencrypted, so they can be continued later in the
[Conversations](sidecar-conversations.md) tab. Only shown when saving conversations is enabled in the plugin options and
allowed for the user's groups. Only shown to the user themselves.

Choosing No deletes all your conversations already saved when you save your profile.

Default: Use Global (which means Yes, since the option is only shown when the plugin saves conversations).

**Memory**

Send a short [memory file](memory.md) (name, language, preferences) to the AI service with every question asked in the
AI Assistant. Only shown when Memory is enabled in the plugin options and allowed for the user's groups. Only shown to
the user themselves.

Choosing No deletes your memory file and its history when you save your profile. This is the only way for a user to opt
out of the memory file: deleting the memory file alone is not enough, as a new one is created the next time they ask the
AI a question.

Default: Use Global (which means Yes).

**Send site details with the memory**

Send the Joomla, database, and PHP versions of the site with the memory file, so the AI's answers fit the site. For
example: `Joomla! 5.4.2, MySQL 8.0.36, PHP 8.3.6`. These details are worked out every time you send a message, so they
are never out of date. Only shown to the user themselves, when Memory is not set to No.

Default: Yes.

**Dream (experimental)**

Let the AI read saved conversations after they have gone quiet, and update the memory file with what it learns. See
[Dream](memory.md#dream). Only shown when Dream is enabled in the plugin options and allowed for the user's groups, and
neither Save conversations nor Memory are set to No. Only shown to the user themselves.

Default: Use Global (which means Yes, since the option is only shown when Dream is enabled).

## <a id="memory-file"></a>My memory file

Below the preferences, you can see and change **your own** memory file. This section only appears when you edit your own
user, and either you have a memory file, or Memory is enabled for you. Nobody else can see it, not even Super Users;
this works the same way as Joomla's Multi-factor Authentication settings.

If you have a memory file, it is always shown to you, even if you are no longer allowed to use any AI feature. This way
you can always see, and delete, what AITiny keeps about you.

**Memory file**

Your memory file, in Markdown, in a code editor. It can have up to 4,000 characters; you can't save a longer one.

Lines ending with a date such as `(2026-11)` were written or last confirmed by Dream in that month. Dream may remove
them when they get old. Lines without a date are kept as they are. See [Date tags and how memories
expire](memory.md#tags).

Emptying the editor does not delete your memory file; use the **Delete my memory file** option below.

**Start over**

Click **Reset** to replace the text in the editor with a fresh memory file, which only has your name and language.
Nothing changes until you save the form.

**History**

AITiny keeps the last 10 versions of your memory file. Each one is listed with its date, how it was made (created
automatically, edited by you, updated by Dream, or restored), and its first line. Select a version to restore it when
you save the form. **Keep the current version** leaves your memory file as it is.

Restoring a version is the way to undo a change you, or Dream, made. Restoring adds a new version; it doesn't remove the
newer ones.

**Delete my memory file**

Deletes your memory file and all its history when you save the form. While Memory is enabled for you, a new memory file
is created the next time you ask the AI Assistant a question. To stop that, set **Memory** to No as well.

When you save the form, AITiny applies these in the following order: delete; restore a version; save the text in the
editor (only if you changed it).

> [!TIP]
> Whoever saves last wins. If Dream updates your memory file while you are editing it, saving the form replaces Dream's
> version with yours. If Dream overwrites something you just wrote, use the History to restore your version.

## <a id="deleted-users"></a>When a user is deleted

When you delete a user, AITiny deletes all their saved conversations, their memory file and its history, Dream's record
of when it last ran for them, and any images they generated in the Image tab but have not saved. Nothing is left behind.
Images they saved to the Media Manager are not deleted; they are part of your site's media, like any other image.
