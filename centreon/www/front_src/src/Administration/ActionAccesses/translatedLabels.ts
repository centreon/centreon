import { ActionCategory } from './models';

// Page
export const labelActionAccess = 'Action access';
export const labelActionAccessDescription =
  'Define what the access rules allow users to do';
export const labelWelcomeToActionAccess = 'Welcome to the Action access page';
export const labelWelcomeDescription =
  'An action access lists what users can do: acknowledge, check, deploy... Link it to access rules to give it to their members.';
export const labelAddActionAccess = 'Add an action access';

// Listing
export const labelName = 'Name';
export const labelDescription = 'Description';
export const labelStatus = 'Status';
export const labelRules = 'Rules';

// Deletion
export const labelLosesActionsWarning =
  'Linked to {{count}} access rule: its members will no longer be able to do these actions.';
export const labelLosesActionsFromRulesWarning =
  'Linked to {{count}} access rules: their members will no longer be able to do these actions.';
export const labelSomeLoseActionsWarning =
  'Some of these action accesses are linked to access rules, whose members will no longer be able to do their actions.';

// Form
export const labelGeneralInformation = 'General information';
export const labelAllowedActions = 'Allowed actions';
export const labelSearchAction = 'Search an action';
export const labelNoActionFound = 'No action found';
export const labelActionsNotLoaded = 'The actions could not be loaded';
export const labelExpandCategory = 'Expand {{name}}';
export const labelCollapseCategory = 'Collapse {{name}}';

export const categoryLabels: Record<ActionCategory, string> = {
  [ActionCategory.Administration]: 'Administration',
  [ActionCategory.Command]: 'Commands',
  [ActionCategory.Engine]: 'Monitoring engine',
  [ActionCategory.Global]: 'Interface',
  [ActionCategory.Host]: 'Hosts',
  [ActionCategory.Poller]: 'Pollers',
  [ActionCategory.Service]: 'Services'
};

export const actionLabels: Record<string, string> = {
  create_edit_poller_cfg: 'Create and edit pollers',
  delete_poller_cfg: 'Delete pollers',
  generate_cfg: 'Deploy configuration',
  generate_trap: 'Generate SNMP Trap configuration',
  global_event_handler: 'Enable/Disable Event Handlers',
  global_flap_detection: 'Enable/Disable Flap Detection',
  global_host_checks: 'Enable/Disable host checks',
  global_host_obsess: 'Enable/Disable Obsessive host checks',
  global_host_passive_checks: 'Enable/Disable passive host checks',
  global_notifications: 'Enable/Disable notifications',
  global_perf_data: 'Enable/Disable Performance Data',
  global_restart: 'Restart Monitoring Engine',
  global_service_checks: 'Enable/Disable service checks',
  global_service_obsess: 'Enable/Disable Obsessive service checks',
  global_service_passive_checks: 'Enable/Disable passive service checks',
  global_shutdown: 'Shutdown Monitoring Engine',
  host_acknowledgement: 'Acknowledge a host',
  host_checks: 'Enable/Disable Checks for a host',
  host_checks_for_services: 'Enable/Disable Checks services of a host',
  host_comment: 'Add/Delete a comment for a host',
  host_disacknowledgement: 'Disacknowledge a host',
  host_event_handler: 'Enable/Disable Event Handler for a host',
  host_flap_detection: 'Enable/Disable Flap Detection for a host',
  host_notifications: 'Enable/Disable Notifications for a host',
  host_notifications_for_services:
    'Enable/Disable Notifications services of a host',
  host_schedule_check: 'Schedule the check for a host',
  host_schedule_downtime: 'Schedule downtime for a host',
  host_schedule_forced_check: 'Schedule the check for a host (Forced)',
  host_submit_result: 'Submit result for a host',
  manage_check_commands: 'Manage check commands',
  manage_discovery_commands: 'Manage discovery commands',
  manage_miscellaneous_commands: 'Manage miscellaneous commands',
  manage_notification_commands: 'Manage notification commands',
  manage_tokens: 'Manage API tokens',
  poller_listing: 'Display Poller Listing',
  poller_stats: 'Display Top Counter pollers statistics',
  see_check_commands: 'See check commands',
  see_discovery_commands: 'See discovery commands',
  see_miscellaneous_commands: 'See miscellaneous commands',
  see_notification_commands: 'See notification commands',
  service_acknowledgement: 'Acknowledge a service',
  service_checks: 'Enable/Disable Checks for a service',
  service_comment: 'Add/Delete a comment for a service',
  service_disacknowledgement: 'Disacknowledge a service',
  service_display_command: 'Display executed command by monitoring engine',
  service_event_handler: 'Enable/Disable Event Handler for a service',
  service_flap_detection: 'Enable/Disable Flap Detection of a service',
  service_notifications: 'Enable/Disable Notifications for a service',
  service_passive_checks: 'Enable/Disable passive checks of a service',
  service_schedule_check: 'Re-schedule the next check for a service',
  service_schedule_downtime: 'Schedule downtime for a service',
  service_schedule_forced_check:
    'Re-schedule the next check for a service (Forced)',
  service_submit_result: 'Submit result for a service',
  top_counter: 'Display Top Counter'
};

// Validation
export const labelRequired = 'Required';
export const labelMaxLength = 'At most {{max}} characters';
export const labelForbiddenCharacters =
  'Must not contain <, >, control characters nor HTML entities';
