const path = require('node:path');

const { getDefaultConfig } = require('expo/metro-config');

const projectRoot = __dirname;
const config = getDefaultConfig(projectRoot);

// No vigilar el monorepo Laravel; solo esta app.
config.watchFolders = [projectRoot];

// Los logos de Conurbania solo van en su variante (ver src/core/brand/logos.ts).
if (process.env.APP_VARIANT && process.env.APP_VARIANT !== 'conurbania') {
  const none = path.join(projectRoot, 'src/core/brand/logos.none.ts');
  config.resolver.resolveRequest = (context, name, platform) =>
    /(^|\/)brand\/logos$/.test(name) ? { type: 'sourceFile', filePath: none } : context.resolveRequest(context, name, platform);
}

// Importante: no bloquear "**/vendor/**" — RN usa Libraries/vendor/emitter/EventEmitter.
module.exports = config;
