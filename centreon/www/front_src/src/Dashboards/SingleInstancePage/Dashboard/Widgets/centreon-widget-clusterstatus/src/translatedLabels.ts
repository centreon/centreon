export const labelHealthy = 'Healthy';
export const labelDegraded = 'Degraded';
export const labelCritical = 'Critical';
export const labelWarning = 'Warning';
export const labelUnknown = 'Unknown';
export const labelPending = 'Pending';
export const labelOk = 'OK';
export const labelUp = 'Up';
export const labelDown = 'Down';
export const labelUnreachable = 'Unreachable';
export const labelNoHost = 'No host';
export const labelNotCheckedYet = 'Not checked yet';
export const labelAcknowledged = 'Acknowledged';
export const labelInDowntime = 'In downtime';

export const labelHostCount = 'Hosts: {{count}}';
export const labelStatusCount = '{{status}}: {{count}}';
export const labelNotShownCount = 'Not shown: {{count}}';
export const labelClusterState = 'Cluster state: {{state}}';
export const labelServicesInProblem = 'Services in problem';
export const labelServices = 'Services';
export const labelHandledCount = '{{count}} handled';
export const labelHandledHint = 'Acknowledged or in downtime';
export const labelOpenInResourcesStatus = 'Click to open in Resources Status';
export const labelMoreProblems = 'And {{count}} more';
export const labelKnownProblem = 'Known problem: acknowledged or in downtime';
export const labelStalePoller =
  'Its poller is not running: this status may be out of date';
export const labelHostsOnStoppedPoller = 'Hosts on a stopped poller: {{count}}';
export const labelHostSquare = '{{name}}: {{severity}}';
export const labelHandledHostSquare = '{{name}}: {{status}} ({{handled}})';
export const labelAffectedServices =
  'Services in problem: {{count}} of {{total}}';
export const labelShowOtherHosts =
  'Show the {{count}} other hosts of {{name}} in Resources Status';
export const labelNoHostToDisplay = 'No host to display';
export const labelNoValidHostGroup = 'No valid host group selected';
export const labelNoHostGroupAvailable =
  'None of the selected host groups is available: they no longer exist, or you are not allowed to see them.';
export const labelUnavailableHostGroups =
  'Host groups no longer existing or not available to you: {{count}}';
export const labelThresholdsInverted =
  'The degraded threshold is above the critical threshold: the lower one is used as the degraded threshold.';
export const labelTooManyHostGroups =
  'Only the first {{count}} selected host groups are displayed.';
export const labelClusterStatusError = 'The cluster status cannot be loaded.';
export const labelClusterStatusForbidden =
  'You are not allowed to see the cluster status';
export const labelClusterStatusPublisherForbidden =
  'The publisher of this playlist can no longer see these host groups';
export const labelClusterStatusUnreachable =
  'Centreon cannot be reached or answered unexpectedly';
export const labelClusterStatusStale =
  'The cluster status could not be refreshed. Last loaded at {{time}}.';
export const labelUpdatedAt = 'Updated at {{time}}';
export const labelDashboardChanged =
  'This dashboard has changed: reload the page to see it';
