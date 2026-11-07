# AI service reference

## <a id="service-custom"></a>Custom

This option allows you to use any kind of third party AI service –commercial or self-hosted– which uses the _OpenAI
API_.

Before you get started you need to know the endpoint URL for the OpenAI-compatible API of the service you are using.
This is usually something like `https://www.example.com/api/v1`.

> [!WARNING]
> If you have a self-hosted service which is hosted on your computer, local network, or generally speaking any network
> that your web server cannot connect to directly you'll have to [do some additional work](local-ai.md) to make the
> service available in a way that your web server can connect to.

Moreover, you need to know whether the service you are using needs an API Key or API Token, or if it can be accessed
without one (e.g. a self-hosted service on your computer or local network).

## Attachments

File attachments are only supported by text-generation providers that explicitly opt in. If the configured provider
does not support attachments, the attachment controls in the editor modal are hidden.

The following table shows which providers accept attachments and which MIME types they accept.

| Provider   | Supported MIME types                                                       |
| ---------- | -------------------------------------------------------------------------- |
| Anthropic  | `image/jpeg`, `image/png`, `image/gif`, `image/webp`, `application/pdf`    |
| OpenAI     | `image/jpeg`, `image/png`, `image/gif`, `image/webp`                       |
| Google     | `image/jpeg`, `image/png`, `image/webp`, `image/heic`, `image/heif`        |
| Custom     | `image/jpeg`, `image/png`, `image/gif`, `image/webp`                       |
| All others | none — attachment controls are hidden                                      |

OpenAI, Google, and Custom send images using the OpenAI-compatible image message format. Anthropic sends images using
its native image format and PDFs using a native `document` content block. No other providers accept attachments in this
version.

### Attachments given by URL

Files which [other extensions](extras-for-developers.md) provide as `http://` or `https://` URLs are not downloaded by
your site. Their URL is passed to the AI service, which downloads the file itself; the file must therefore be publicly
reachable. Only these providers accept files by URL:

| Provider   | File types accepted by URL                                                 |
| ---------- | -------------------------------------------------------------------------- |
| Anthropic  | `image/jpeg`, `image/png`, `image/gif`, `image/webp`, `application/pdf`    |
| OpenAI     | `image/jpeg`, `image/png`, `image/gif`, `image/webp`                       |
| All others | none — such files are left out, and the user is told so                    |
