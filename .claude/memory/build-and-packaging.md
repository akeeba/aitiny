# Build, configuration and packaging

Read before setting up dependencies, bundling the frontend or building a package.

## Build & Configuration Instructions

AITiny consists of a PHP-based Joomla plugin and a set of JavaScript-based TinyMCE and JCE plugins.

#### Prerequisites
- **PHP 8.1+**
- **Node.js & npm**
- **Composer**
- **Phing** (for packaging)

#### Frontend Development (TinyMCE and JCE Plugins)
The frontend assets are located in `plugins/system/aitiny/media/src`. We use Webpack for bundling.

- **Install dependencies**: `npm install`
- **Development build**: `npm run dev` (bundles in development mode)
- **Production build**: `npm run build` (bundles and minifies, then runs `npm run build:css`)
- **AI overlay CSS**: `npm run build:css` compiles `media/scss/sidecar.scss` → `media/css/sidecar.css` (Dart Sass)
- **JavaScript tests**: `npm run test:js` (`node --test`, files in `tests/js/`)

The output is generated into `plugins/system/aitiny/media/js`.

#### PHP Development (Joomla Plugin)
Dependencies are managed via Composer.

- **Install dependencies**: `composer install`
- **Autoloading**: The project uses PSR-4 autoloading mapped to `Akeeba\Plugin\System\AITiny\` in `plugins/system/aitiny/src`.

#### Packaging
The project uses Phing for creating distribution packages.
- **Build package**: `phing git`
  Note: This requires a sibling directory `../buildfiles/` containing shared Phing build scripts as defined in `build.xml`. For anyone outside Akeeba (the repo is public), that directory is a clone of https://github.com/akeeba/buildfiles-public — the README's "Building from source" section says so. Upload/deploy Phing targets only work with Akeeba's internal buildfiles and credentials.
