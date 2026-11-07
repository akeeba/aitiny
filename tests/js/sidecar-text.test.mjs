/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

// Run with: npm run test:js
import {test, describe} from "node:test";
import assert from "node:assert/strict";
import {
    buildMarkdownExport, dataUriMime, historyContext, imageLink, imageName, isSafeImageSource, MAX_CONTEXT, ORDERINGS,
    pageList, parseOrdering, slugify, stripMarkdownImages,
} from "../../plugins/system/aitiny/media/src/sidecar/text.js";

describe("stripMarkdownImages", () =>
{
    test("removes inline, reference and HTML images", () =>
    {
        assert.equal(stripMarkdownImages("Before ![a cat](cat.png) after"), "Before  after");
        assert.equal(stripMarkdownImages('A ![cat](https://x.test/cat.png "Title") B'), "A  B");
        assert.equal(stripMarkdownImages("A ![cat][ref] B"), "A  B");
        assert.equal(stripMarkdownImages('A <img src="x.png" alt="x"> B'), "A  B");
        assert.equal(stripMarkdownImages("A ![x](a_(b).png) B"), "A  B");
    });

    test("removes links which only wrapped an image, keeps other links", () =>
    {
        assert.equal(stripMarkdownImages("[![logo](logo.png)](https://example.com) text"), "text");
        assert.equal(stripMarkdownImages("[Example](https://example.com)"), "[Example](https://example.com)");
    });

    test("leaves code alone", () =>
    {
        const fenced = "Text\n\n```md\n![kept](kept.png)\n```\n\n![gone](gone.png)";

        assert.equal(stripMarkdownImages(fenced), "Text\n\n```md\n![kept](kept.png)\n```");
        assert.equal(stripMarkdownImages("Use `![alt](src)` for images"), "Use `![alt](src)` for images");
        assert.equal(stripMarkdownImages("~~~\n<img src=x>\n~~~"), "~~~\n<img src=x>\n~~~");
    });

    test("tidies the lines images leave behind", () =>
    {
        assert.equal(stripMarkdownImages("One\n\n![x](x.png)\n\nTwo"), "One\n\nTwo");
        assert.equal(stripMarkdownImages("A\r\nB"), "A\nB");
    });

    test("handles non-strings and empty input", () =>
    {
        assert.equal(stripMarkdownImages(""), "");
        assert.equal(stripMarkdownImages(null), "");
        assert.equal(stripMarkdownImages(undefined), "");
    });
});

describe("slugify", () =>
{
    test("makes lower-case dashed names", () =>
    {
        assert.equal(slugify("Hello, World!"), "hello-world");
        assert.equal(slugify("  Joomla 5.4 -- upgrade notes  "), "joomla-5-4-upgrade-notes");
    });

    test("removes accents and keeps other scripts", () =>
    {
        assert.equal(slugify("Café crème"), "cafe-creme");
        assert.equal(slugify("Καλημέρα κόσμε"), "καλημερα-κοσμε");
    });

    test("falls back when nothing is left, and truncates", () =>
    {
        assert.equal(slugify("!!!"), "conversation");
        assert.equal(slugify("", "chat"), "chat");
        assert.equal(slugify("a".repeat(100)).length, 80);
        assert.equal(slugify("abc def", "x", 4), "abc");
    });
});

describe("buildMarkdownExport", () =>
{
    const labels = {user: "You", assistant: "AI", attachments: "Attachments: %s"};

    test("writes the title and one section per message", () =>
    {
        const markdown = buildMarkdownExport({
            title:      "My\nchat",
            labels,
            formatDate: iso => `<${iso}>`,
            messages:   [
                {role: "user", content: "Hi\r\nthere", created: "2026-11-06T10:00:00Z", attachments: [{name: "a.pdf"}, {name: "b.png"}]},
                {role: "assistant", content: "**Hello**\n\n", created: "2026-11-06T10:00:05Z"},
                {role: "system", content: "ignored"},
            ],
        });

        assert.equal(markdown, [
            "# My chat",
            "",
            "## You · <2026-11-06T10:00:00Z>",
            "",
            "Hi\nthere",
            "",
            "*Attachments: a.pdf, b.png*",
            "",
            "## AI · <2026-11-06T10:00:05Z>",
            "",
            "**Hello**",
            "",
        ].join("\n"));
    });

    test("leaves dates out when there is no formatter or date", () =>
    {
        const markdown = buildMarkdownExport({
            title:    "T",
            labels,
            messages: [{role: "user", content: "Q", created: null}, {role: "assistant", content: "A"}],
        });

        assert.equal(markdown, "# T\n\n## You\n\nQ\n\n## AI\n\nA\n");
    });
});

describe("historyContext", () =>
{
    test("keeps user and assistant messages with text", () =>
    {
        assert.deepEqual(
            historyContext([
                {role: "user", content: "Q"},
                {role: "assistant", content: "  "},
                {role: "system", content: "S"},
                {role: "assistant", content: "A"},
            ]),
            [{role: "user", message: "Q"}, {role: "assistant", message: "A"}]
        );
    });

    test("keeps only the newest messages", () =>
    {
        const messages = Array.from({length: MAX_CONTEXT + 5}, (_, i) => ({role: "user", content: `m${i}`}));
        const context  = historyContext(messages);

        assert.equal(context.length, MAX_CONTEXT);
        assert.equal(context[0].message, "m5");
        assert.deepEqual(historyContext(messages, 0), []);
        assert.deepEqual(historyContext(null), []);
    });
});

describe("pageList", () =>
{
    test("lists every page when there are few", () =>
    {
        assert.deepEqual(pageList(1, 1), [1]);
        assert.deepEqual(pageList(2, 4), [1, 2, 3, 4]);
        assert.deepEqual(pageList(1, 0), []);
    });

    test("puts gaps around the current page", () =>
    {
        assert.deepEqual(pageList(1, 10), [1, 2, null, 10]);
        assert.deepEqual(pageList(5, 10), [1, null, 4, 5, 6, null, 10]);
        assert.deepEqual(pageList(10, 10), [1, null, 9, 10]);
    });

    test("shows a single missing page instead of a gap", () =>
    {
        assert.deepEqual(pageList(4, 10), [1, 2, 3, 4, 5, null, 10]);
    });

    test("clamps the current page", () =>
    {
        assert.deepEqual(pageList(99, 3), [1, 2, 3]);
        assert.deepEqual(pageList(-1, 3), [1, 2, 3]);
    });
});

describe("parseOrdering", () =>
{
    test("has six orderings, newest message first by default", () =>
    {
        assert.equal(ORDERINGS.length, 6);
        assert.deepEqual(ORDERINGS[0], {ordering: "modified", direction: "desc"});
    });

    test("parses known values and defaults the rest", () =>
    {
        assert.deepEqual(parseOrdering("title:asc"), {ordering: "title", direction: "asc"});
        assert.deepEqual(parseOrdering("created:desc"), {ordering: "created", direction: "desc"});
        assert.deepEqual(parseOrdering("id:asc"), {ordering: "modified", direction: "desc"});
        assert.deepEqual(parseOrdering(undefined), {ordering: "modified", direction: "desc"});
    });
});

describe("dataUriMime and imageName", () =>
{
    test("reads the MIME type of data URIs", () =>
    {
        assert.equal(dataUriMime("data:image/PNG;base64,AAAA"), "image/png");
        assert.equal(dataUriMime("data:image/jpg;base64,AAAA"), "image/jpeg");
        assert.equal(dataUriMime("https://example.com/a.png"), "");
    });

    test("names images after their URL, or by position", () =>
    {
        assert.equal(imageName("https://example.com/images/My%20cat.JPG?x=1", 1, "image/jpeg"), "My cat.JPG");
        assert.equal(imageName("data:image/webp;base64,AAAA", 2, "image/webp"), "image-2.webp");
        assert.equal(imageName("https://example.com/render", 3, "image/png"), "image-3.png");
        assert.equal(imageName("", 4), "image-4.png");
    });
});

describe("isSafeImageSource", () =>
{
    const page = "https://www.example.com/administrator/index.php?option=com_content";

    test("allows data: images and images on the page's origin", () =>
    {
        assert.equal(isSafeImageSource("data:image/png;base64,iVBORw0KGgo=", page), true);
        assert.equal(isSafeImageSource("DATA:image/webp;base64,AAAA", page), true);
        assert.equal(isSafeImageSource("/images/cat.png", page), true);
        assert.equal(isSafeImageSource("../images/cat.png", page), true);
        assert.equal(isSafeImageSource("images/cat.png", page), true);
        assert.equal(isSafeImageSource("https://www.example.com/images/cat.png", page), true);
        assert.equal(isSafeImageSource("  /images/cat.png  ", page), true);
    });

    test("refuses other origins, which could receive data in the URL", () =>
    {
        assert.equal(isSafeImageSource("https://evil.example/p.png?d=secret", page), false);
        assert.equal(isSafeImageSource("//evil.example/p.png", page), false);
        assert.equal(isSafeImageSource("/\\evil.example/p.png", page), false);
        assert.equal(isSafeImageSource("http://www.example.com/images/cat.png", page), false, "another scheme");
        assert.equal(isSafeImageSource("https://www.example.com:8443/cat.png", page), false, "another port");
        assert.equal(isSafeImageSource("https://example.com/cat.png", page), false, "another host");
        assert.equal(isSafeImageSource("https://www.example.com.evil.example/cat.png", page), false);
    });

    test("refuses other schemes and empty or broken values", () =>
    {
        assert.equal(isSafeImageSource("data:text/html,<b>x</b>", page), false);
        assert.equal(isSafeImageSource("javascript:alert(1)", page), false);
        assert.equal(isSafeImageSource("ftp://www.example.com/cat.png", page), false);
        assert.equal(isSafeImageSource("", page), false);
        assert.equal(isSafeImageSource(null, page), false);
        assert.equal(isSafeImageSource("/cat.png", "not a URL"), false);
    });

    test("resolves against the base URL, compares with the page's origin", () =>
    {
        assert.equal(isSafeImageSource("cat.png", "https://cdn.example.net/", "https://www.example.com"), false);
        assert.equal(isSafeImageSource("cat.png", "https://www.example.com/sub/", "https://www.example.com"), true);
    });
});

describe("imageLink", () =>
{
    const page = "https://www.example.com/administrator/";

    test("links to the image, with its alternative text", () =>
    {
        assert.deepEqual(
            imageLink("https://evil.example/p.png?d=1", "A chart", page),
            {href: "https://evil.example/p.png?d=1", text: "A chart"}
        );
    });

    test("uses the URL as the text when there is no alternative text", () =>
    {
        assert.deepEqual(
            imageLink("//cdn.example.net/x.png", "  ", page),
            {href: "https://cdn.example.net/x.png", text: "https://cdn.example.net/x.png"}
        );
    });

    test("has no link for URLs which are not http(s)", () =>
    {
        assert.deepEqual(imageLink("ftp://example.net/x.png", "X", page), {href: null, text: "X"});
        assert.deepEqual(imageLink("", "", page), {href: null, text: ""});
        assert.deepEqual(imageLink("", "Alt", page), {href: null, text: "Alt"});
    });
});
