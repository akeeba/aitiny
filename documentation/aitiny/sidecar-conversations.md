# The Conversations tab

The Conversations tab of the [AI Assistant](sidecar.md) lists the conversations you had in the [Ask](sidecar-ask.md)
tab, so you can find them, continue them, or delete them. Each user only ever sees their own conversations; not even
Super Users can see the conversations of other users through the AI Assistant.

The Conversations tab is only shown when your site saves conversations for you. That is, when ALL of the following are
true:

* **Save conversations** is set to Yes in the [Conversations](plugin-params.md#params-conversations) tab of the plugin
  options. This is the default.
* You belong to one of the Conversations feature's **Allowed user groups**, and to none of its **Denied user groups**.
  By default, only Super Users are allowed. See [How user groups are handled](user-groups.md#overlay).
* You can use the Ask tab.
* You have not set **Save conversations** to No in your [AI Preferences](sidecar-preferences.md).

## Finding a conversation

Conversations are listed with their title, and below it the date and time of their last message and of their creation.
By default, the conversation with the most recent message is on top. You can change the order to:

* Last message, newest first (default)
* Last message, oldest first
* Created, newest first
* Created, oldest first
* Title, A to Z
* Title, Z to A

To search, type in the search box and click the search (magnifying glass) button, or press `Enter`. The search looks for
the text you typed anywhere in the title or in any message of a conversation, ignoring upper and lower case. Clear the
search box and search again to see all conversations.

The list is split into pages. The number of conversations per page is the **Default List Limit** of your site's Global
Configuration (20, unless you have changed it).

## Continuing a conversation

Click a conversation to open it in the Ask tab. You can then continue it as if you had never left; its model and tone of
voice options are restored, too.

## Deleting conversations

Click the red trashcan button next to a conversation to delete it. There is no confirmation.

Click **Delete all** to delete all your saved conversations. Since you cannot undo this, AITiny asks you to confirm
first.

When you delete a conversation, all its messages are deleted from the database. If [Dream](memory.md#dream)
(experimental) had already read some of its messages, what the AI learned from them stays in your memory file; AITiny
tells you so and gives you a link to review your memory file. See [Deleting conversations](memory.md#deleting).

## <a id="retention"></a>How long are conversations kept?

Saved conversations are kept until they are deleted. This happens when:

* the user deletes them, in the Ask tab or the Conversations tab;
* the user sets **Save conversations** to No in their [AI Preferences](sidecar-preferences.md), and saves their profile:
  all their saved conversations are deleted;
* the Super User sets **Save conversations** to No in the plugin options: everyone's conversations are deleted;
* a user starts a new conversation while there are already as many conversations as the limits allow (see below);
* the user account is deleted, or a com_privacy removal request for the user is completed. See [Privacy and the AI
  Assistant](security-considerations.md#overlay-privacy).

The [Conversations](plugin-params.md#params-conversations) tab of the plugin options has two limits:

* **Maximum conversations per user**, 100 by default. When a user starts a new conversation and has more conversations
  than that, their oldest conversations are deleted.
* **Maximum conversations in total**, 0 (no limit) by default. When anyone starts a new conversation and the site has
  more conversations than that, the oldest conversations of any user are deleted.

“Oldest” means the conversations whose last message is the oldest, not the ones created first. A conversation you keep
coming back to is never the oldest.

> [!NOTE]
> These limits can delete conversations [Dream](memory.md#dream) has not read yet. See [The idle rule, and conversations
> Dream never reads](memory.md#idle).
