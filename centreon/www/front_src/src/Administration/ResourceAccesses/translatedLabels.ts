// Page
export const labelResourceAccess = 'Resource access';
export const labelResourceAccessDescription =
  'Define which resources the access rules let users see';
export const labelWelcomeToResourceAccess =
  'Welcome to the Resource access page';
export const labelWelcomeDescription =
  'A resource access lists what users can see: hosts, services, image folders... Link it to access rules to give it to their members.';
export const labelAddResourceAccess = 'Add a resource access';

// Listing
export const labelName = 'Name';
export const labelDescription = 'Description';
export const labelStatus = 'Status';
export const labelRules = 'Rules';
export const labelWholeTypes = 'Fully included';

// Deletion
export const labelHidesResourcesWarning =
  'Linked to {{count}} access rule: its members will no longer see these resources.';
export const labelHidesResourcesFromRulesWarning =
  'Linked to {{count}} access rules: their members will no longer see these resources.';
export const labelSomeHideResourcesWarning =
  'Some of these resource accesses are linked to access rules, whose members will no longer see their resources.';

// Form
export const labelGeneralInformation = 'General information';
export const labelComments = 'Comments';
export const labelHosts = 'Hosts';
export const labelAllHosts = 'All hosts';
export const labelHostGroups = 'Host groups';
export const labelAllHostGroups = 'All host groups';
export const labelExcludedHosts = 'Hosts to exclude from the host groups';
export const labelServices = 'Services';
export const labelServiceGroups = 'Service groups';
export const labelAllServiceGroups = 'All service groups';
export const labelMetaServices = 'Meta services';
export const labelImageFolders = 'Image folders';
export const labelAllImageFolders = 'All image folders';
export const labelFilters = 'Filters';
export const labelFiltersHelper =
  'Narrows the hosts and the services chosen above: only those that match every filter stay visible. An empty filter narrows nothing. The filters do not apply to meta services.';
export const labelPollers = 'Pollers';
export const labelHostCategories = 'Host categories';
export const labelServiceCategories = 'Service categories';

// By type, as the API names those included as a whole.
export const wholeTypeLabels: Record<string, string> = {
  host_groups: labelAllHostGroups,
  hosts: labelAllHosts,
  image_folders: labelAllImageFolders,
  service_groups: labelAllServiceGroups
};

// Validation
export const labelRequired = 'Required';
export const labelMaxLength = 'At most {{max}} characters';
export const labelForbiddenCharacters =
  'Must not contain <, >, control characters nor HTML entities';
