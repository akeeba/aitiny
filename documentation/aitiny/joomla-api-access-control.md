# Access control

The API endpoints respect AITiny's Access settings. The authenticated user must have the Joomla Access level set in the
**Access** option of the requested feature. For example, the API user must have the Access level of the **AI Generate**
feature (the [Generation](plugin-params.md#params-generation) tab) to use the `/v1/aitiny/generate` endpoint with
`useCase=gen`, and the Access level of the [Images](plugin-params.md#params-imagegen) tab to use the image endpoint.
Like everywhere else, every **Access** option defaults to Super Users, and its empty choice,
**- Default (Super Users) -**, means Super Users too.

The API application also needs the **Access** option of the System - AITiny plugin itself to be set to Public; see [The
plugin's own Access](user-groups.md#plugin-access).
