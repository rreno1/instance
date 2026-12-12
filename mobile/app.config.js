// The same static app config is used for verification without Expo credentials.
module.exports = ({ config }) => {
  const projectId = process.env.TABO_EXPO_PROJECT_ID?.trim();
  if (!projectId) return config;
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(projectId)) {
    throw new Error('TABO_EXPO_PROJECT_ID must identify the existing Tabo Expo project.');
  }
  return { ...config, extra: { ...config.extra, eas: { ...config.extra?.eas, projectId } } };
};
