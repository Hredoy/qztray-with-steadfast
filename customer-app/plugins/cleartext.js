// Release builds are HTTPS only. A test build aimed at a local http:// server is the one exception.
const { withAndroidManifest } = require('expo/config-plugins');

module.exports = (config) =>
  withAndroidManifest(config, (cfg) => {
    if ((process.env.EXPO_PUBLIC_API_URL || '').startsWith('http://')) {
      cfg.modResults.manifest.application[0].$['android:usesCleartextTraffic'] = 'true';
    }
    return cfg;
  });
