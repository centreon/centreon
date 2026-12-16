export const baseEndpoint = './api/latest';

// The prefix of the endpoints served by the new kernel, which never get an
// `/api/latest` alias.
export const newKernelBaseEndpoint = './api';

export const platformInstallationStatusEndpoint = `${baseEndpoint}/platform/installation/status`;
export const userEndpoint = `${baseEndpoint}/configuration/users/current/parameters`;
export const logoutEndpoint = `${baseEndpoint}/authentication/logout`;
export const platformVersionsEndpoint = `${baseEndpoint}/platform/versions`;
export const platformFeaturesEndpoint = `${baseEndpoint}/platform/features`;
