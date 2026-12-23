import type { Dispatch, SetStateAction } from 'react';

export enum ListingVariant {
  compact = 'compact',
  extended = 'extended'
}

export enum DashboardGlobalRole {
  administrator = 'administrator',
  creator = 'creator',
  viewer = 'viewer'
}

export interface DashboardRolesAndPermissions {
  createDashboards: boolean;
  globalUserRole: DashboardGlobalRole;
  manageAllDashboards: boolean;
  viewDashboards: boolean;
}

export interface User {
  alias: string;
  canManageApiTokens: boolean;
  dashboard?: DashboardRolesAndPermissions | null;
  default_page?: string | null;
  id?: number;
  isAdmin?: boolean;
  isExportButtonEnabled: boolean;
  locale: string | null;
  name: string;
  themeMode?: ThemeMode;
  timezone: string;
  use_deprecated_pages: boolean;
  user_interface_density: ListingVariant;
}

export enum ThemeMode {
  dark = 'dark',
  light = 'light'
}

export interface CloudServices {
  areCloudServicesEnabled: boolean;
  setAreCloudServicesEnabled: Dispatch<SetStateAction<boolean>>;
}

export interface Acknowledgement {
  force_active_checks: boolean;
  notify: boolean;
  persistent: boolean;
  sticky: boolean;
  with_services: boolean;
}

export type UserContext = {
  acknowledgement: Acknowledgement;
  acl: Acl;
  cloudServices: CloudServices | undefined;
  downtime: Downtime;
  refreshInterval: number;
  resourceStorageOptimizationMode: boolean;
} & User;

export interface ActionAcl {
  acknowledgement: boolean;
  check: boolean;
  comment: boolean;
  downtime: boolean;
  submit_status: boolean;
}

export interface Actions {
  host: ActionAcl;
  service: ActionAcl;
}

export interface Acl {
  actions: Actions;
}

export interface Downtime {
  duration: number;
  fixed: boolean;
  with_services: boolean;
}

export interface FeatureFlags {
  adExclusionPeriods?: boolean;
  notification?: boolean;
  vault?: boolean;
  mapVisxViewer?: boolean;
}

export interface PlatformFeatures {
  featureFlags: FeatureFlags;
  isCloudPlatform: boolean;
}

export interface AdditionalResource {
  baseEndpoint: string;
  defaultMonitoringParameter?: Record<string, boolean | number | string>;
  label: string;
  resourceType: string;
}

interface FederatedComponentsConfiguration {
  federatedComponents: Array<string>;
  panelMinHeight?: number;
  panelMinWidth?: number;
  path: string;
  title?: string;
}

interface PageComponent {
  children?: string;
  component: string;
  featureFlag?: string;
  route: string;
}

export interface FederatedModule {
  federatedComponentsConfiguration: Array<FederatedComponentsConfiguration>;
  federatedPages: Array<PageComponent>;
  moduleFederationName: string;
  moduleName: string;
  preloadScript?: string;
  remoteEntry: string;
  remoteUrl?: string;
}

interface Version {
  fix: string;
  major: string;
  minor: string;
  version: string;
}

export interface PlatformVersions {
  modules: Record<string, Version>;
  web: Version;
  widgets: Record<string, Version | null>;
}

export interface UserPermissions {
  top_counter: boolean;
  poller_statistics: boolean;
  configuration_host_group_write: boolean;
  configuration_host_write: boolean;
  configuration_host_template_write: boolean;
  configuration_service_write: boolean;
  configuration_service_template_write: boolean;
  configuration_service_group_write: boolean;
  administration_access_group_write: boolean;
  administration_menu_access_write: boolean;
  administration_action_access_write: boolean;
  administration_resource_access_write: boolean;
  administration_access_rules_reload_write: boolean;
  see_check_commands: boolean;
  manage_check_commands: boolean;
  see_notification_commands: boolean;
  manage_notification_commands: boolean;
  see_discovery_commands: boolean;
  manage_discovery_commands: boolean;
  see_miscellaneous_commands: boolean;
  manage_miscellaneous_commands: boolean;
  create_edit_poller_cfg: boolean;
}
