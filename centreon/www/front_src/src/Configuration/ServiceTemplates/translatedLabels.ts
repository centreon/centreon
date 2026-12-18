export {
  labelAlias,
  labelName
} from '../ConfigurationBase/translatedLabels';

export const labelServiceTemplates = 'Service templates';
export const labelScheduling = 'Scheduling';
export const labelTemplate = 'Template';
// The legacy listing's wording for the same checkbox.
export const labelLockedElements = 'Locked elements';

// An interval, in the unit it falls on.
export const labelDurationInMinutes = '{{count}} min';
export const labelDurationInSeconds = '{{count}} sec';

export const labelWelcomeToServiceTemplates =
  'Welcome to the Service templates interface!';
export const labelCreateServiceTemplate = 'Create a service template';

// Form sections, in the order of the design. Each section's own labels go
// under its heading below.
export const labelGeneralInformation = 'General information';
export const labelServiceMonitoringProperties = 'Service monitoring properties';
export const labelRelations = 'Relations';
export const labelMonitoringEngineSchedulingOptions =
  'Monitoring engine / Scheduling options';
export const labelNotifications = 'Notifications';
export const labelAdvanced = 'Advanced';

// General information
export const labelServiceTemplateBasicInformation =
  'Service template basic information';

// Service monitoring properties

// Relations
export const labelLinkedHostTemplates = 'Linked host templates';
// The Services msgids, so both forms read the same.
export {
  labelServiceCategories,
  labelServiceGraphTemplate as labelGraphTemplate,
  labelServiceSeverity,
  labelServiceTraps
} from '../Services/translatedLabels';

// Monitoring engine / Scheduling options
export const labelMonitoringEngine = 'Monitoring engine';
export const labelSchedulingOptions = 'Scheduling options';

// Notifications
// The services' notification types, same msgids.
export const labelRecovery = 'Recovery';
export const labelFlapping = 'Flapping';
export const labelDowntimeScheduled = 'Downtime Scheduled';

// Advanced
// Same msgid as the Services form's flap thresholds.
export { labelMustBeIntegerBetweenZeroAndOneHundred } from '../Services/translatedLabels';

// Mass change
export const labelReplacementOverwritesLists =
  "Lists set to Replace will overwrite the corresponding lists of all selected service templates. If you leave a list set to Replace blank, its existing entries will be deleted from all selected service templates. Entries you don't have access to are unaffected.";
export const labelNoneNeedsReplacement =
  '"None" can\'t be combined with other options. Set this list to Replace, or service templates with other options won\'t be updated.';
