# Local development web server

If your site runs on a locally hosted web server such as MAMP, WAMPserver, XAMPP etc, on the same computer or local
network as your locally hosted AI service, you can set up the AI service very easily. It does not matter whether you
access your site over HTTP or HTTPS: AITiny contacts the AI service from your web server, not from your browser, so all
that matters is that your web server can reach the AI server. You do not need an HTTPS proxy or tunnel; that is only
needed when your site is on a [commercial host](local-ai-commercial-host.md) which cannot reach your AI server.

For example, this is the configuration required for LM Studio, assuming you are using the default LM Studio settings
(remember to start its API server from the Developer tab!):

* **AI Service**: `Custom`

* **Endpoint URL**: `http://127.0.0.1:1234/v1`

  > [!IMPORTANT]
  > Note the `/v1` at the end of the endpoint URL. LM Studio gives you an endpoint URL _without_ it, such as
  > `http://127.0.0.1:1234`. You _must_ add `/v1` yourself!

* **API Key / Token**: (leave blank)

If you are using Ollama the configuration is like above, but the endpoint URL is a bit different (again, with the
default Ollama settings):

* **Endpoint URL**: `http://localhost:11434/v1/`

If the AI server runs on a different computer of your local network, use that computer's IP address or host name
instead of `127.0.0.1` or `localhost`, e.g. `http://192.168.1.10:1234/v1`. Make sure the AI server accepts connections
from other computers; LM Studio calls this “Serve on Local Network”, Ollama needs the `OLLAMA_HOST` environment variable
set to `0.0.0.0`.

> [!NOTE]
> If your site runs in a container, e.g. with Docker, `127.0.0.1` and `localhost` refer to the container itself, not your computer. Usually you can use a special hostname, e.g. `host.docker.internal`; please refer to your containerisation software's documentation. This means that the Endpoint URL would become something like `http://host.docker.internal:1234/v1`.

For other services, please consult their documentation.
