import { JsonDecoder } from 'ts.data.json';

import {
  type AvailabilityStatus,
  type DayAvailability,
  type MemberAvailability,
  type MembersAvailability,
  type NamedResource,
  type PeriodPreset,
  periodPresets,
  type Report,
  type ReportingPeriod,
  type StatusAvailability
} from '../models';

const statuses: Array<AvailabilityStatus> = [
  'up',
  'down',
  'unreachable',
  'ok',
  'warning',
  'critical',
  'unknown',
  'downtime',
  'undetermined'
];

const statusDecoder = JsonDecoder.oneOf<AvailabilityStatus>(
  statuses.map((status) => JsonDecoder.isExactly(status)),
  'Availability status'
);

const presetDecoder = JsonDecoder.oneOf<PeriodPreset>(
  periodPresets.map((preset) => JsonDecoder.isExactly(preset)),
  'Period preset'
);

// The API sends null rather than leaving a value out.
const nullable = <T>(
  decoder: JsonDecoder.Decoder<T>
): JsonDecoder.Decoder<T | null> =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder)).map(
    (value) => value ?? null
  );

export const statusAvailabilityDecoder = JsonDecoder.object<StatusAvailability>(
  {
    alerts: nullable(JsonDecoder.number),
    duration: JsonDecoder.number,
    percentage: JsonDecoder.number,
    percentageOfKnownTime: nullable(JsonDecoder.number),
    status: statusDecoder
  },
  'Status availability',
  { percentageOfKnownTime: 'percentage_of_known_time' }
);

const statusesDecoder = JsonDecoder.array(
  statusAvailabilityDecoder,
  'Statuses'
);

export const namedResourceDecoder = JsonDecoder.object<NamedResource>(
  { id: JsonDecoder.number, name: JsonDecoder.string },
  'Resource'
);

const periodDecoder = JsonDecoder.object<ReportingPeriod>(
  {
    end: JsonDecoder.string,
    preset: nullable(presetDecoder),
    reportedDuration: JsonDecoder.number,
    start: JsonDecoder.string,
    timezone: JsonDecoder.string
  },
  'Reporting period',
  { reportedDuration: 'reported_duration' }
);

const membersAvailabilityDecoder = JsonDecoder.object<MembersAvailability>(
  {
    count: JsonDecoder.number,
    statuses: statusesDecoder,
    totalAlerts: JsonDecoder.number
  },
  'Members availability',
  { totalAlerts: 'total_alerts' }
);

// A report of a host, a service, a host group or a service group.
export const reportDecoder = JsonDecoder.object<Report>(
  {
    host: JsonDecoder.optional(namedResourceDecoder),
    id: JsonDecoder.number,
    memberCount: JsonDecoder.optional(JsonDecoder.number),
    name: JsonDecoder.string,
    period: periodDecoder,
    services: JsonDecoder.optional(membersAvailabilityDecoder),
    statuses: statusesDecoder,
    totalAlerts: JsonDecoder.number
  },
  'Availability report',
  { memberCount: 'member_count', totalAlerts: 'total_alerts' }
);

export const memberDecoder = JsonDecoder.object<MemberAvailability>(
  {
    host: JsonDecoder.optional(namedResourceDecoder),
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    statuses: statusesDecoder,
    totalAlerts: JsonDecoder.number
  },
  'Member availability',
  { totalAlerts: 'total_alerts' }
);

export interface MembersPage {
  members: Array<MemberAvailability>;
  total: number;
}

// A page of members, in Hydra.
export const membersPageDecoder = JsonDecoder.object<MembersPage>(
  {
    members: JsonDecoder.array(memberDecoder, 'Members'),
    total: JsonDecoder.number
  },
  'Members page',
  { members: 'member', total: 'totalItems' }
);

export const dayDecoder = JsonDecoder.object<DayAvailability>(
  {
    date: JsonDecoder.string,
    end: JsonDecoder.string,
    start: JsonDecoder.string,
    statuses: statusesDecoder,
    totalAlerts: JsonDecoder.number
  },
  'Day availability',
  { totalAlerts: 'total_alerts' }
);

export const daysDecoder = JsonDecoder.object<{
  days: Array<DayAvailability>;
}>({ days: JsonDecoder.array(dayDecoder, 'Days') }, 'Days', { days: 'member' });

// A picker's options, in Hydra, as the autocomplete reads them.
export const pickerOptionsDecoder = JsonDecoder.object(
  {
    member: JsonDecoder.array(namedResourceDecoder, 'Options'),
    totalItems: JsonDecoder.number
  },
  'Picker options'
).map(({ member, totalItems }) => ({
  meta: { limit: 30, page: 1, total: totalItems },
  result: member
}));
