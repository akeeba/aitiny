/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import DOMPurify from "dompurify";
import {marked} from "marked";

/**
 * Cleans and processes a given piece of text.
 *
 * This function performs the following operations on the input text:
 * 1. Converts Markdown-formatted text to HTML using a Markdown parser.
 * 2. Removes specified stop tokens that signify the end of sentences or content from the text.
 * 3. Attempts to unwrap the body of HTML content for cleaner text formatting.
 *
 * @param {string} text - The input text to be cleaned and processed.
 * @returns {string} The cleaned and processed text, with Markdown converted, stop tokens removed, and body
 *     unwrapped if applicable.
 * @since   1.0.0
 */
export const cleanText = (text) =>
{
    const END_TOKENS = [
        "<|end|>",
        "<end_of_turn>",
        "<|end_of_text|>",
        "<|eot_id|>",
        "<|eom_id|>",
        "<|endoftext|>",
        "<|im_end|>",
        "<|END_OF_TURN_TOKEN|>",
        "<| end▁of▁sentence |>",
        "<|im_sep|>",
    ]

    const unwrap = (newResponse) =>
    {
        if (newResponse.startsWith("```") && newResponse.match(/^```[a-zA-Z_\-]+\n/))
        {
            newResponse = newResponse.substring(newResponse.indexOf("\n"), newResponse.length);

            if (newResponse.match(/```\n?$/))
            {
                newResponse = newResponse.substring(0, newResponse.lastIndexOf("```"));
            }
        }

        return newResponse;
    };

    const unmarkdown = (text) =>
    {
        return DOMPurify.sanitize(marked(text));
    }

    const removeStopToken = (text) =>
    {
        END_TOKENS.forEach(token =>
        {
            const tokenLength = token.length;

            if (text.endsWith(token))
            {
                return text.slice(0, -tokenLength);
            }
        })

        return text;
    }

    const unwrapBody = (content) =>
    {
        let myHtml = null;

        try
        {
            myHtml = new DOMParser().parseFromString(content, "text/html");
        }
        catch (e)
        {
            return content;
        }

        let ret = myHtml.body.innerHTML || null;

        if (ret === "")
        {
            return content;
        }

        return ret;
    }

    text = unwrap(text);
    text = unmarkdown(text);
    text = removeStopToken(text);
    text = unwrapBody(text);

    return text;
}