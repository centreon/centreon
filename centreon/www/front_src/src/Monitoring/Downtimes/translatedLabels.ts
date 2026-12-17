export const labelDowntimes = 'Downtimes';
export const labelDowntimesDescription =
  'Scheduled maintenance windows: alerts and notifications are suspended on the hosts and services while they last';

export const labelNoDowntime = 'No downtime scheduled';
export const labelNoDowntimeDescription =
  'Schedule a downtime before a maintenance: the alerts and notifications of the hosts and services it covers are suspended while it lasts';
export const labelScheduleDowntime = 'Schedule a downtime';
export const labelShowPastDowntimes = 'Show finished and cancelled downtimes';

export const labelHostGroups = 'Host groups';
export const labelServiceGroups = 'Service groups';
export const labelPollers = 'Pollers';
export const labelStatus = 'Status';
export const labelStart = 'Start';
export const labelEnd = 'End';
export const labelDuration = 'Duration';
export const labelType = 'Type';
export const labelRecurrent = 'Recurrent';

export const labelScheduled = 'Scheduled';
export const labelInProgress = 'In progress';
export const labelFinished = 'Finished';
export const labelCancelled = 'Cancelled';
export const labelScheduledDescription =
  'Not started yet: alerts and notifications will be suspended once it starts';
export const labelInProgressDescription =
  'Under way: alerts and notifications are suspended';
export const labelFinishedDescription =
  'Over: alerts and notifications are no longer suspended';
export const labelCancelledDescription =
  'Cancelled: alerts and notifications are no longer suspended';

export const labelFixed = 'Fixed';
export const labelFlexible = 'Flexible';
export const labelFixedDescription = 'Starts and ends at the times set';
export const labelFlexibleDescription =
  'Starts when the resource goes down within the window, then lasts its duration';
export const labelFlexibleDuration =
  'Lasts {{duration}} from when the resource goes down, within the window';
export const labelFromRecurrentSchedule = 'Set by a recurrent downtime';

export const labelRecurrence = 'Recurrence';
export const labelAll = 'All';
export const labelOneOffOnly = 'One-off only';
export const labelRecurrentOnly = 'Recurrent only';

export const labelCancelDowntime = 'Cancel downtime';
export const labelCancelSelection = 'Cancel ({{count}})';
export const labelCancelDowntimeTitle = 'Cancel downtime?';
export const labelCancelDowntimesTitle = 'Cancel {{count}} downtimes?';
export const labelCancelDowntimeConfirmation =
  'The downtime on {{resource}} will be cancelled: alerts and notifications will no longer be suspended.';
export const labelCancelDowntimesConfirmation =
  'The {{count}} selected downtimes will be cancelled: alerts and notifications will no longer be suspended.';
export const labelCancelDowntimes = 'Cancel downtimes';
export const labelKeep = 'Keep';
export const labelCancellationRequested =
  'Cancellation requested: the list will update once the monitoring engine has applied it';
export const labelSomeCancellationsFailed =
  '{{failed}} of the {{count}} downtimes could not be cancelled: {{reason}}';
export const labelNoCancellationDone =
  'None of the {{count}} downtimes could be cancelled: {{reason}}';
export const labelLoadFailed = 'The downtimes could not be loaded';
export const labelNoLongerVisible =
  'No longer visible to you, nothing was sent';
export const labelLoadingFailed =
  'The downtimes could not be loaded: what is shown may be out of date';

export const labelNewDowntime = 'New downtime';
export const labelSchedule = 'Schedule';
export const labelResources = 'Resources';
export const labelResourcesHelp =
  'Groups and pollers stand for the hosts and services they hold when the downtime is scheduled.';
export const labelWithServices =
  'Also put the services of these hosts in maintenance';
export const labelMaintenanceWindow = 'Maintenance window';
export const labelFixedHelp =
  'Alerts and notifications are suspended from the start to the end ({{duration}}).';
export const labelFlexibleHelp =
  'Alerts and notifications are suspended for the duration below, from when a resource goes down between the start and the end.';
export const labelSeconds = 'Seconds';
export const labelMinutes = 'Minutes';
export const labelHours = 'Hours';
export const labelDays = 'Days';
export const labelUnit = 'Unit';
export const labelDowntimeSetBy = 'Downtime set by {{alias}}';
export const labelTargetsRequired = 'Select at least one resource';
export const labelInvalidDate = 'Invalid date';
export const labelEndAfterStart = 'The end must be after the start';
export const labelEndInFuture = 'The end must be in the future';
export const labelEndBefore2100 = 'The end must be before 2100';
export const labelDurationPositive =
  'The duration must be a whole number greater than 0';
export const labelDurationFitsWindow =
  'The duration must fit between the start and the end';
export const labelDowntimeRequested =
  'Downtime requested: the list will update once the monitoring engine has applied it';
export const labelDiscardChangesTitle = 'Discard the downtime?';
export const labelDiscardChangesDescription =
  'The downtime you started will be lost.';

export const labelNotAllowedToScheduleDowntime =
  'You are not allowed to schedule a downtime on this resource';
export const labelInvalidDowntimeLink =
  'The link does not name a resource a downtime can be scheduled on';
