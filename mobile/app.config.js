// Verification without a linked project never contacts Expo Update.
module.exports = ({ config }) => {
  const projectId = process.env.TABO_EXPO_PROJECT_ID?.trim();
  if (!projectId) return { ...config, updates: { enabled: false } };
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(projectId)) {
    throw new Error('TABO_EXPO_PROJECT_ID must identify the existing Tabo Expo project.');
  }
  return {
    ...config,
    extra: { ...config.extra, eas: { ...config.extra?.eas, projectId } },
    runtimeVersion: { policy: 'fingerprint' },
    updates: {
      url: 'https://u.expo.dev/' + projectId,
      enabled: true,
      checkAutomatically: 'ON_LOAD',
      fallbackToCacheTimeout: 0,
      useEmbeddedUpdate: true
    }
  };
};
