/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

// Run with: npm run test:js
import {test, describe} from "node:test";
import assert from "node:assert/strict";
import {
    STORAGE_KEYS, normaliseList, pickValue, referenceFields, referenceFromPageImage,
} from "../../plugins/system/aitiny/media/src/sidecar/image.js";

describe("normaliseList", () =>
{
    test("keeps well-formed items, as strings", () =>
    {
        assert.deepEqual(
            normaliseList([{value: "", label: "Default"}, {value: "1:1", label: "Square"}, {value: 3}]),
            [{value: "", label: "Default"}, {value: "1:1", label: "Square"}, {value: "3", label: "3"}]
        );
    });

    test("drops junk", () =>
    {
        assert.deepEqual(normaliseList(null), []);
        assert.deepEqual(normaliseList({value: "x"}), []);
        assert.deepEqual(normaliseList([null, "x", {label: "no value"}]), []);
    });
});

describe("pickValue", () =>
{
    const list = [{value: ""}, {value: "photo"}, {value: "anime"}];

    test("the first candidate in the list wins", () =>
    {
        assert.equal(pickValue(list, "anime", "photo"), "anime");
        assert.equal(pickValue(list, "gone", "photo"), "photo");
        assert.equal(pickValue(list, null, ""), "");
    });

    test("falls back to the first item, or empty", () =>
    {
        assert.equal(pickValue(list, "gone", undefined), "");
        assert.equal(pickValue([{value: "a"}], null), "a");
        assert.equal(pickValue([], "a"), "");
    });
});

describe("referenceFromPageImage", () =>
{
    test("prefers the data URI", () =>
    {
        const ref = referenceFromPageImage({src: "https://example.com/a.png", dataUri: "data:image/png;base64,AAAA"});

        assert.equal(ref.kind, "dataUri");
        assert.equal(ref.value, "data:image/png;base64,AAAA");
        assert.equal(ref.owned, false);
        assert.deepEqual(referenceFields(ref), {reference_image: "data:image/png;base64,AAAA"});
    });

    test("uses the URL when the image could not be read", () =>
    {
        const ref = referenceFromPageImage({src: "https://example.com/a.png", dataUri: null});

        assert.equal(ref.kind, "path");
        assert.deepEqual(referenceFields(ref), {reference_image_path: "https://example.com/a.png"});
    });

    test("ignores a data URI which is not an image", () =>
    {
        const ref = referenceFromPageImage({src: "https://example.com/a.png", dataUri: "data:text/html,<b>"});

        assert.equal(ref.kind, "path");
    });

    test("no image, no reference", () =>
    {
        assert.equal(referenceFromPageImage(null), null);
        assert.equal(referenceFromPageImage({src: "", dataUri: null}), null);
    });
});

describe("referenceFields", () =>
{
    test("a previous result is sent by its token", () =>
    {
        assert.deepEqual(referenceFields({kind: "token", value: "0123abcd"}), {reference_token: "0123abcd"});
    });

    test("nothing to send", () =>
    {
        assert.deepEqual(referenceFields(null), {});
        assert.deepEqual(referenceFields({kind: "token", value: ""}), {});
        assert.deepEqual(referenceFields({kind: "other", value: "x"}), {});
    });
});

test("the remembered options do not share the editor image modal's keys", () =>
{
    for (const key of Object.values(STORAGE_KEYS))
    {
        assert.match(key, /^plg_system_aitiny\.sidecar\.image\./);
    }
});
