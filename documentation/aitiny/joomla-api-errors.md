# Error handling

Errors are returned as JSON API error responses with appropriate HTTP status codes:

* **401 Unauthorized** — The API token is missing or invalid.
* **403 Forbidden** — The authenticated user does not have the [Access Web Services](joomla-api-access-control.md#joomla-api-web-services)
  permission (Joomla 5.4.11+ and 6.2.1+), or does not have access to the requested feature.
* **404 Not Found** — The requested endpoint does not exist.
* **500 Internal Server Error** — An error occurred while communicating with the AI service (e.g. invalid API key,
  service unavailable, etc.).
