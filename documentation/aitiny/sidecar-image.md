# The Image tab

The Image tab of the [AI overlay](sidecar.md) lets you create a new image from a text description, or edit an existing
image, and save the result to the Media Manager. It works like the [image generation](image-generation.md) and [image
editing](image-editing.md) features of the editor, but you can use it on any backend page.

The Image tab is only available to users who can use the **AI Image** action: **Show “AI Image“ action** must be set to
Yes, and the user must have the Access level set in the [Image generation](plugin-params.md#params-imagegen) tab of the
plugin options. The Image tab uses the image service, model and default options of that tab.

## Creating an image

The cursor moves to the prompt box when you open the Image tab. Describe the image you want, then click **Generate**, or
press `Ctrl`+`Enter` (`⌘`+`Enter` on macOS). `Enter` on its own starts a new line. Generating an image can take a
minute; click **Stop** if you change your mind.

The toolbar has two buttons:

**New**

Starts over: throws away the image you have not saved, and clears the prompt.

**Options**

Shows or hides the image options: **Style**, **Aspect Ratio** and **Image Size**. They start with the defaults set in
the plugin options. Not all models support all aspect ratios and sizes; the Image Size is not shown when your model
doesn't take one.

## When the image is ready

The image you generate is first stored in a temporary file, on your server, which only you can see. Nothing is added to
the Media Manager until you save it. You can now:

**Save**

Saves the image to the Media Manager, in the **Image Save Location** and **Image Save Subdirectory** set in the plugin
options, in the **Image Format** set there. You can type a file name (without extension) first; leave it empty for a
random name. AITiny never overwrites an existing file; if a file with that name already exists, it adds a number to the
name, e.g. `my-image-2.png`.

After saving, the tab shows the image's **Media URI** –the value you can paste into a Joomla media field– and its
**URL**, each with a button to copy it to the clipboard.

**Discard**

Throws the image away and starts over, clearing the prompt. The same as **New**.

**Try Again**

Throws the image away and generates a new one with the same prompt and options. Image generation is not deterministic;
the same prompt gives a different image every time.

**Edit**

Only shown when your image service can edit images. Keeps the image as the reference image and clears the prompt, so you
can describe the changes you want: “make the sky darker”, “remove the person on the left”, and so on. This is useful
when an image is almost perfect, but not quite. You can edit the result again, as many times as you need.

> [!NOTE]
> Images you don't save are deleted after 24 hours. AITiny deletes the temporary images of all users once they are older
> than that. A user's temporary images are also deleted right away when the user is deleted, or when a privacy removal
> request for them is completed. The temporary files are kept in a folder named `aitiny_sidecar` inside Joomla's
> temporary directory (the **Path to Temp Folder** in your Global Configuration).

## Editing an image on the page

If your image service can edit images and you had selected an image on the page when you opened the overlay, the Image
tab starts in edit mode: the selected image is the reference image, and you describe the changes you want. Click the
close button next to “Editing an image” to stop editing it and create a new image instead.

AITiny reads the selected image in your browser. If the browser is not allowed to read it –for example, an image on
another site which does not allow it– AITiny sends the image's URL instead, and your server fetches it. See [Reference
image URLs](security-considerations.md#reference-image-urls).
