// Expo SDK stays local; Expo services are optional and only used for OTA.
module.exports = ({ config }) => {
  const versionCode = process.env.TABO_ANDROID_VERSION_CODE;
  if (versionCode) {
    const value = Number(versionCode);
    if (!Number.isInteger(value) || value < 1 || value > 2100000000) throw new Error('Invalid Android versionCode');
    config = { ...config, android: { ...config.android, versionCode: value } };
  }
  const projectId = process.env.TABO_EXPO_PROJECT_ID?.trim();
  if (!projectId) return { ...config, updates: { enabled: false } };
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(projectId)) {
    throw new Error('TABO_EXPO_PROJECT_ID must identify the existing Tabo Expo project.');
  }
  const channel = process.env.TABO_OTA_CHANNEL || 'preview';
  if (!['preview', 'production'].includes(channel)) throw new Error('Invalid Tabo update channel');
  return {
    ...config,
    extra: { ...config.extra, eas: { ...config.extra?.eas, projectId } },
    runtimeVersion: { policy: 'fingerprint' },
    updates: {
      url: 'https://u.expo.dev/' + projectId,
      enabled: true,
      requestHeaders: { 'expo-channel-name': channel },
      checkAutomatically: 'ON_LOAD',
      fallbackToCacheTimeout: 0,
      useEmbeddedUpdate: true
    }
  };
};
