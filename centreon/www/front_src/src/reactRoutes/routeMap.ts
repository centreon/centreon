const routeMap = {
  about: '/administration/about',
  additionalConnectorConfiguration:
    '/configuration/additional-connector-configurations',
  agentConfigurations: '/configuration/pollers/agent-configurations',
  authentication: '/administration/authentication',
  authenticationDenied: '/authentication-denied',
  authTokens: '/administration/authentication-token',
  brokerStatistics: '/administration/platform-status/broker-statistics',
  cloudNotificationConfiguration: '/configuration/notifications',
  commands: '/configuration/commands',
  dashboard: '/home/dashboards/library/:dashboardId',
  dashboards: '/home/dashboards/library',
  databases: '/administration/platform-status/databases',
  engineStatistics: '/administration/platform-status/engine-statistics',
  extensionsManagerPage: '/administration/extensions/manager',
  hostGroups: '/configuration/hosts/groups',
  install: '/install/install.php',
  login: '/login',
  logout: '/logout',
  notAllowedPage: '/not-allowed',
  pollerList: '/main.php?p=60901',
  pollerPerformance: '/administration/platform-status/poller-performance',
  pollerWizard: '/poller-wizard/1',
  publicPages: '/public/*',
  resetPassword: '/reset-password',
  resourceAccessManagement: '/administration/resource-access/rules',
  resources: '/monitoring/resources',
  upgrade: '/install/upgrade.php',
  vaultConfiguration: '/administration/parameters/vault'
};

export default routeMap;
