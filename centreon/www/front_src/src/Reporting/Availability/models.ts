export type HostStatus = 'up' | 'down' | 'unreachable';
export type ServiceStatus = 'ok' | 'warning' | 'critical' | 'unknown';
export type AvailabilityStatus =
  | HostStatus
  | ServiceStatus
  | 'downtime'
  | 'undetermined';

export type ResourceType = 'host' | 'service';

// The time a resource spent in a status over the period.
export interface StatusAvailability {
  // null for the downtime and undetermined statuses, which raise none
  alerts: number | null;
  // seconds; for a group, the average of its members
  duration: number;
  // the share of the period
  percentage: number;
  // the share of the time spent in a known status, outside downtimes; null
  // for the downtime and undetermined statuses
  percentageOfKnownTime: number | null;
  status: AvailabilityStatus;
}

export interface ReportingPeriod {
  end: string;
  preset: PeriodPreset | null;
  // the time counted: the reporting hours of the reporting days, in seconds
  reportedDuration: number;
  start: string;
  timezone: string;
}

export interface NamedResource {
  id: number;
  name: string;
}

export interface MembersAvailability {
  count: number;
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}

export interface Report {
  host?: NamedResource;
  id: number;
  // the members a group counts, the services of a host averaged
  memberCount?: number;
  name: string;
  period: ReportingPeriod;
  services?: MembersAvailability;
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}

export interface MemberAvailability {
  host?: NamedResource;
  id: number;
  name: string;
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}

export interface DayAvailability {
  date: string;
  end: string;
  start: string;
  statuses: Array<StatusAvailability>;
  totalAlerts: number;
}

export const periodPresets = [
  'yesterday',
  'this_week',
  'last_7_days',
  'this_month',
  'last_30_days',
  'last_month',
  'this_year',
  'last_year'
] as const;

export type PeriodPreset = (typeof periodPresets)[number];

// The period asked for: a preset, or whole days, both included, YYYY-MM-DD.
export type PeriodQuery =
  | { preset: PeriodPreset }
  | { end: string; start: string };

export type SortOrder = 'asc' | 'desc';

// What is reported on, also the parameter of the URL that holds its id.
export type ReportType = 'host' | 'service' | 'hostGroup' | 'serviceGroup';
