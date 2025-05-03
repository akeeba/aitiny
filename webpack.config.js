/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

const path = require('path');

module.exports = {
	entry: {
		plugin: './plugins/system/aitiny/media/src/plugin.js',
		jconfig: './plugins/system/aitiny/media/src/jconfig.js',
	},
	optimization: {
		minimize: true,
	},
	output: {
		path: path.resolve(__dirname, 'plugins/system/aitiny/media/js'),
		filename: '[name].js',
		clean: true,
	},
};