import type { SelectEntry } from '@centreon/ui';

import type { MonitoredResource, ResourceType } from '../shared/models';

// Where a downtime stands, as the API computes it from the engine's data and
// the clock. Scheduled and in progress are the active ones: only they can be
// cancelled.
export type DowntimeStatus =
  | 'scheduled'
  | 'in_progress'
  | 'finished'
  | 'cancelled';

// The API leaves an unset value out: such a field may be missing or null.
export interface Downtime extends MonitoredResource {
  actualEndTime?: string | null;
  actualStartTime?: string | null;
  author?: string | null;
  // As stored: always rendered as plain text, never as HTML.
  comment?: string | null;
  // In seconds: the window for a fixed downtime, how long a flexible one
  // lasts once started.
  duration: number;
  // The broker may leave a time unset: the API then leaves it out.
  endTime?: string | null;
  entryTime?: string | null;
  fixed: boolean;
  id: number;
  // Whether the API would cancel it: active, its poller still known, and its
  // engine id given. The user's rights are not taken into account.
  isCancellable: boolean;
  // Set by a recurrent downtime rather than by hand.
  isRecurrent: boolean;
  startTime?: string | null;
  status: DowntimeStatus;
}

// Whether the downtimes set by a recurrent downtime are kept: all of them,
// only the others, or only them.
export type RecurrenceFilter = 'all' | 'oneOff' | 'recurrent';

export interface Filters {
  author: string;
  comment: string;
  hostName: string;
  recurrence: RecurrenceFilter;
  search: string;
  serviceName: string;
  // None picked keeps every status.
  statuses: Array<DowntimeStatus>;
  types: Array<ResourceType>;
}

export type DurationUnit = 'seconds' | 'minutes' | 'hours' | 'days';

export type DowntimeKind = 'fixed' | 'flexible';

export interface DowntimeFormValues {
  comment: string;
  // Only for a flexible downtime. A whole number as typed; anything else
  // typed (empty, 1.5, 2e1) is kept as text, for the check to report it.
  duration: { unit: DurationUnit; value: number | string };
  endTime: Date | null;
  hostGroups: Array<SelectEntry>;
  hosts: Array<SelectEntry>;
  kind: DowntimeKind;
  pollers: Array<SelectEntry>;
  serviceGroups: Array<SelectEntry>;
  services: Array<SelectEntry>;
  startTime: Date | null;
  // As the form's checkbox holds it.
  withServices: { checked: boolean };
}

export interface AddDowntimesPayload {
  comment: string;
  // Flexible only: the API derives that of a fixed downtime from its window.
  duration?: number;
  end_time: string;
  fixed: boolean;
  host_group_ids: Array<number>;
  poller_ids: Array<number>;
  resources: Array<{ host_id: number; service_id?: number }>;
  service_group_ids: Array<number>;
  start_time: string;
  with_services: boolean;
}

export type SortField =
  | 'start_time'
  | 'end_time'
  | 'entry_time'
  | 'host_name'
  | 'service_name'
  | 'author';
export type SortOrder = 'asc' | 'desc';
