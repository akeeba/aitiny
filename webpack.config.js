/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

const { CleanWebpackPlugin } = require('clean-webpack-plugin');
const path = require('path');

// Read further on; this is not used any more.
const babel_setup = {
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
};

const optimisation_setup = {
    splitChunks: {
        cacheGroups: {
            commons: {
                name: 'common',
                chunks: 'initial',
                minChunks: 2,
                minSize: 0,
            }
        }
    },
    chunkIds: 'named',
};

module.exports = {
    /**
     * 🧙🏼‍♂️ This nonsense is necessary so that we can import the external JoomlaEditor module export from mediaaltgen.js.
     * The `externals` tells WebPack that `editor-api` in our code really means we are importing from the `editor-api`
     * module in the environment (can't make that stuff up). However, if it was all we did, that wouldn't work, because
     * the default type of externals is `window` which does not work with what Joomla does. Hence, the `externalsType`
     * which tells WebPack our external module definition is, well, a module. But this is not available unless you
     * enable experimental features, hence the `experiments` definition.
     *
     * You will find none of that online, and AI assistants are useless when it comes to producing this kind of black
     * magic tricks.
     */
    experiments: {
        outputModule: true,
    },
    externalsType: 'module-import',
    externals: {
        'editor-api': 'editor-api',
    },
    // --- END OF SORCERY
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
        altgen: path.resolve(__dirname, './plugins/system/aitiny/media/src/mediaaltgen.js'),
    },
    output: {
        filename: '[name].bundle.js',
        path: path.resolve(__dirname, './plugins/system/aitiny/media/js')
    },
    /**
     * Right. This does not work with WebAssetManager in Joomla. Ah, well.
     */
    //optimization: optimisation_setup,
    /**
     * Ah, here we are. Commenting out the Babel configuration. There were two reasons for this.
     *
     * Before I realised I had to output a module to use JoomlaEditor, I just had a run-of-the-mill situation with two
     * entry points in this here WebPack configuration file. WebPack generated the output files… and Babel couldn't find
     * one of them. Which one was unreadable varied randomly on each execution. No rhyme. No reason.
     *
     * And then I realised I have to output a module to use JoomlaEditor anyway. So what's the point of using Babel to
     * make the output compatible with browsers which don't support modules WHEN JOOMLA ITSELF REQUIRES ME TO USE
     * MODULES SINCE VERSION 6?
     *
     * The second problem made me uninterested in solving the first problem, so I just shoved it to the side and
     * shrugged it off as yet another thing that makes zero sense with the state of modern web dev.
     *
     * Damn kids, get off my lawn!
     */
    //module: babel_bollocks,
};