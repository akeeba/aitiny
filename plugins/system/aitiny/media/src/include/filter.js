/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

import {showdown} from 'showdown';

export class PlgSystemAITinyFilter
{
    static #END_TOKENS = ["<|end|>", "<end_of_turn>", '<|end_of_text|>', '<|eot_id|>', '<|eom_id|>', '<|endoftext|>',
                          '<|im_end|>', '<|END_OF_TURN_TOKEN|>', '<| end▁of▁sentence |>', '<|im_sep|>',
    ]

    static clean(text)
    {
        text = this.#unmarkdown(text);
        text = this.#removeStopToken(text);
        text = this.#unwrapBody(text);

        return text;
    }

    static #unmarkdown(text)
    {
        const converter = new showdown.Converter();

        return converter.makeHtml(text);
    }

    static #removeStopToken(text)
    {
        this.#END_TOKENS.forEach(token => {
            const tokenLength = token.length;

            if (text.endsWith(token))
            {
                return text.slice(0, -tokenLength);
            }
        })

        return text;
    }

    static #unwrapBody(content)
    {
        try
        {
            let myHtml = new DOMParser().parseFromString(content, "text/html");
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
    }
}
