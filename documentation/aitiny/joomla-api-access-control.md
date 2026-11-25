# Access control

The API endpoints respect AITiny's Access settings. The authenticated user must have the Joomla Access level set in the
**Access** option of the requested feature. For example, the API user must have the Access level of the **AI Generate**
feature (the [Generation](plugin-params.md#params-generation) tab) to use the `/v1/aitiny/generate` endpoint with
`useCase=gen`, and the Access level of the [Images](plugin-params.md#params-imagegen) tab to use the image endpoint.
Like everywhere else, every **Access** option defaults to Super Users, and its empty choice,
**- Default (Super Users) -**, means Super Users too.

The API application also needs the **Access** option of the System - AITiny plugin itself to be set to Public; see [The
plugin's own Access](user-groups.md#plugin-access).

## <a id="joomla-api-web-services"></a>Access Web Services (Joomla 5.4.11 and later)

On Joomla 5.4.11 and later 5.4 releases, and on Joomla 6.2.1 and later, the API user also needs Joomla's **Access Web
Services** permission. AITiny is a plugin, not a component, so it has no permissions of its own: set it in **System**,
**Global Configuration**, **Permissions**. A user without it gets a **403** reply. Earlier Joomla versions don't have
this permission, and AITiny doesn't check it there.

What users have it depends on how the site came to run Joomla 5.4.11 / 6.2.1:

* **New installation:** only Super Users.
* **Updated site:** the groups which had **Access Administration Interface** in the Global Configuration (Administrator,
  unless you changed it), because Joomla's update copies that permission to Access Web Services.

> [!WARNING]
> Granting Access Web Services in the Global Configuration grants it, through inheritance, for every component on the
> site which doesn't set it otherwise. If a group must use AITiny's API but no other part of the Joomla API, set Access
> Web Services to **Denied** for that group in the **Permissions** of the other components.

The API user also needs everything every Joomla API user needs, whatever the Joomla version:

* the **Web Services Login** permission, in the Global Configuration's **Permissions**;
* the **API Authentication - Web Services Joomla Token** and **User - Joomla API Token** plugins enabled;
* their user group in the **Allowed User Groups** of the **User - Joomla API Token** plugin, which allows only Super
  Users by default;
* an enabled API token, in the **Joomla API Token** tab of their user account.
