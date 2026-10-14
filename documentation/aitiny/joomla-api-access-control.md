# Access control

The API endpoints respect AITiny's access level settings. The authenticated user must belong to a Joomla user group that
has access to the requested feature. For example, if the **gen** (content generation) use case is restricted to a
specific access level, the API user must have that access level to use the `/v1/aitiny/generate` endpoint with
`useCase=gen`.
