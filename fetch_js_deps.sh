#!/usr/bin/env bash

#
# @package   AITiny
# @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
# @license   GNU General Public License version 3, or later
#

# Showdown — https://github.com/showdownjs/showdown
wget "https://unpkg.com/showdown/dist/showdown.min.js" -O $(pwd)/plugins/system/aitiny/media/js/showdown.min.js

# sprintf-js — https://github.com/alexei/sprintf.js?utm_source=cdnjs&utm_medium=cdnjs_link&utm_campaign=cdnjs_library
wget "https://cdnjs.cloudflare.com/ajax/libs/sprintf/1.1.3/sprintf.min.js" -O $(pwd)/plugins/system/aitiny/media/js/sprintf.min.js