/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

const { CleanWebpackPlugin } = require('clean-webpack-plugin');
const path = require('path');

module.exports = {
    resolve: {
        fallback: {
            "process": require.resolve("process/browser")
        }
    },
    plugins: [
        new CleanWebpackPlugin(),
    ],
    entry: {
        main: path.resolve(__dirname, './plugins/system/aitiny/media/src/app.js'),
    },
    output: {
        filename: '[name].bundle.js',
        path: path.resolve(__dirname, './plugins/system/aitiny/media/js')
    },
    module: {
        rules: [
            {
                test: /\.js$/,
                exclude: /node_modules/,
                use: {
                    loader: 'babel-loader',
                    options: {
                        presets: [
                            [
                                "@babel/preset-env",
                                {
                                    "useBuiltIns": "entry",
                                    "corejs": {
                                        "version": "3.9",
                                        "proposals": true
                                    },
                                    "targets": {
                                        "chrome": "50",
                                        "edge": "17",
                                        "firefox": "44",
                                        "opera": "42"
                                    }
                                }
                            ],
                            [
                                "minify",
                                {
                                    "builtIns": false,
                                    "removeConsole": false
                                }
                            ]
                        ]
                    }
                }
            },
        ]
    },
};