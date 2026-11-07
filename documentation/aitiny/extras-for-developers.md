# Information from other extensions

Third-party extensions can give AITiny additional information about what the user is editing — text, and files — to
include in the prompts it sends to the AI service. For example, a shop extension can provide a product's specifications
and photos, so that **AI Generate** can write a description based on them.

What users see is described in [Using in your editor](using-in-tinymce.md#information-from-other-extensions). This page
is for extension developers.

## Providing the information

Add it to the page's script options under the `plg_system_aitiny_extras` key:

```php
use Joomla\CMS\Factory;

Factory::getApplication()->getDocument()->addScriptOptions(
    'plg_system_aitiny_extras',
    [
        'com_example' => [
            'title'       => 'Product data',
            'content'     => "Name: Widget\nColour: blue\nWeight: 1.2kg",
            'attachments' => [
                'images/products/widget.jpg',
                'local-images:/products/widget-side.jpg',
                JPATH_ROOT . '/media/com_example/specs/widget.pdf',
                'https://www.example.com/widget-diagram.png',
            ],
        ],
    ]
);
```

Each entry may have any of these keys:

| Key           | What it is                                                                                      |
|---------------|-------------------------------------------------------------------------------------------------|
| `title`       | A title for this piece of information. Sent as a Markdown heading before the content.           |
| `content`     | The information itself: Markdown, HTML, or plain text.                                          |
| `attachments` | An array of files to attach. See below.                                                         |

> [!IMPORTANT]
> **Use a string key for your entry**, such as your extension's element name (`com_example` above). Never add a plain
> list (`[['title' => …], …]`). Joomla merges script options with `array_replace_recursive()`, so numbered entries from
> two extensions would be blended into one another, field by field. AITiny ignores entries with numeric keys.

Add the information in your component's view, or in a plugin's `onBeforeRender` or `onBeforeCompileHead` event handler.
AITiny processes it in its own `onBeforeCompileHead` handler, which runs last; anything added after that is not seen.

## Attachments

Each attachment can be:

* a path relative to the site's root, e.g. `images/products/widget.jpg`;
* a Joomla media field value, e.g. `images/widget.jpg#joomlaImage://local-images/widget.jpg?width=800&height=600`;
* a Joomla Media Manager URI, e.g. `local-images:/products/widget.jpg`;
* an absolute path to a file on the server;
* an `http://` or `https://` URL.

Files which do not exist or cannot be read are dropped when the page is rendered. Other schemes, such as `file://` or
`phar://`, are not accepted.

AITiny never puts server paths in the page. When the page is rendered, it replaces each attachment with an encrypted,
signed token, which is only valid for the user it was issued to, for 24 hours. When the user runs an AI action, the
browser sends the tokens back, and AITiny only accepts files and URLs named in valid tokens. So, a user cannot make
AITiny send the AI service any file you have not named. Equally, **anything you name will be sent to the AI service**:
only name files which the user is allowed to see.

When the AI request is made, each file is handled according to what the site's AI service supports:

| The file is…                                                       | What happens                                    |
|--------------------------------------------------------------------|-------------------------------------------------|
| a type the AI service accepts as an attachment                     | Sent to the AI service, embedded in the request |
| a text file (`text/*`, JSON, XML, YAML) of up to 256 KiB, in UTF-8 | Added to the prompt as text                     |
| a URL to an image (OpenAI, Anthropic) or a PDF (Anthropic)         | The URL is passed to the AI service, which downloads the file itself |
| anything else                                                      | Left out; the user is told why                  |

File types are detected from the file's contents, except for URLs, whose type is guessed from the extension at the end
of their path (`.jpg`, `.jpeg`, `.png`, `.gif`, `.webp`, `.pdf`). See the [AI service reference](ai-service-reference.md)
for the file types each AI service accepts.

Files go through the same security check as uploaded attachments. They also share the same limits: at most 10 files,
and a combined size limited by PHP's memory limit, up to 32 MiB. Files the user uploads in the same request count towards
those limits. AITiny never moves, copies, or deletes your files.

## When the information is used

The information is only sent when the user runs **AI Generate**, one of the writing tools, or a custom action whose
**Include extension-specific information (if any)** option is enabled, or the **Custom…** action with its **Include
extension-specific information** checkbox checked. It is never used for alt text or meta description generation.

The information comes first in the conversation, before the user's prompt and the selected text.
