/*
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

const { CleanWebpackPlugin } = require('clean-webpack-plugin');
const path = require('path');

/**
 * Unfortunately, I cannot use this with the WebAssetManager.
 *
 * The idea is that we'd split the common code between our modules into a separate module. On the WebAssetManager side,
 * we would make this generated module a dependency for the other modules, therefore, Joomla would load it before them.
 * In practice, this didn't work.
 *
 * I will have to come back to that and see if there is any way to make it work. For now, I need to ship something
 * functional, thank you very much.
 */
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
        imagegen: path.resolve(__dirname, './plugins/system/aitiny/media/src/mediaimagegen.js'),
        imageedit: path.resolve(__dirname, './plugins/system/aitiny/media/src/mediaimageedit.js'),
        model_field: path.resolve(__dirname, './plugins/system/aitiny/media/src/fields/model_field.js'),
        metagen: path.resolve(__dirname, './plugins/system/aitiny/media/src/metagen.js'),
        jce: path.resolve(__dirname, './plugins/system/aitiny/media/src/jce.js'),
        sidecar: path.resolve(__dirname, './plugins/system/aitiny/media/src/sidecar.js'),
        memory_profile: path.resolve(__dirname, './plugins/system/aitiny/media/src/memory_profile.js'),
    },
    output: {
        filename: '[name].bundle.js',
        path: path.resolve(__dirname, './plugins/system/aitiny/media/js')
    },
    //optimization: optimisation_setup,
};