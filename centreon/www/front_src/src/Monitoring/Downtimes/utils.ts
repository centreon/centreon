import dayjs from 'dayjs';
import timezonePlugin from 'dayjs/plugin/timezone';
import utcPlugin from 'dayjs/plugin/utc';

import { toResourcesPayload, toSingleLine } from '../shared/utils';
import type {
  AddDowntimesPayload,
  DowntimeFormValues,
  DowntimeStatus,
  DurationUnit,
  Filters
} from './models';

dayjs.extend(utcPlugin);
dayjs.extend(timezonePlugin);

export const filtersStorageKey = 'centreon-monitoring-downtimes-filters';
export const selectedColumnsStorageKey =
  'centreon-monitoring-downtimes-columns';

// In the order the filters and the requests list them.
export const allStatuses: Array<DowntimeStatus> = [
  'scheduled',
  'in_progress',
  'finished',
  'cancelled'
];
// What the API lists when no status is asked: the history is large, and the
// downtimes that matter are those still to end.
const activeStatuses: Array<DowntimeStatus> = ['scheduled', 'in_progress'];

export const defaultFilters: Filters = {
  author: '',
  comment: '',
  hostName: '',
  recurrence: 'all',
  search: '',
  serviceName: '',
  statuses: activeStatuses,
  types: []
};

export const defaultSelectedColumnIds = [
  'host',
  'service',
  'status',
  'start_time',
  'end_time',
  'duration',
  'type',
  'recurrent',
  'author',
  'comment',
  'actions'
];

const durationUnitSeconds: Record<DurationUnit, number> = {
  days: 24 * 3600,
  hours: 3600,
  minutes: 60,
  seconds: 1
};

// A duration in the largest unit holding it a whole number of times, as the
// form shows the default one: 7200 seconds read as 2 hours.
export const toDurationInput = (
  seconds: number
): DowntimeFormValues['duration'] => {
  const unit =
    (['days', 'hours', 'minutes'] as Array<DurationUnit>).find(
      (candidate) =>
        seconds > 0 && seconds % durationUnitSeconds[candidate] === 0
    ) ?? 'seconds';

  return { unit, value: seconds / durationUnitSeconds[unit] };
};

// NaN for a value that is not a whole number.
export const toSeconds = ({
  unit,
  value
}: DowntimeFormValues['duration']): number =>
  typeof value === 'number' ? value * durationUnitSeconds[unit] : Number.NaN;

// A duration as typed: a whole number when it reads as one, the text
// otherwise, so that 1.5 or 2e1 are reported rather than cut to 1 or 2.
export const toDurationValue = (typed: string): number | string =>
  /^\d+$/.test(typed) ? Number(typed) : typed;

// What the picker shows is to the minute: the seconds of a date taken from
// the clock are dropped.
const toMinute = (date: Date): dayjs.Dayjs =>
  dayjs(date).second(0).millisecond(0);

// The instant sent for a date, in milliseconds: to the minute, as the
// picker shows it.
export const toSentTime = (date: Date): number => toMinute(date).valueOf();

// The window between two dates, in seconds, to the minute; NaN while one is
// missing or unreadable.
export const getWindowSeconds = (
  startTime: Date | null,
  endTime: Date | null
): number => {
  if (!startTime || !endTime) {
    return Number.NaN;
  }

  return toMinute(endTime).diff(toMinute(startTime), 'second');
};

// The date as the user picked it: in their time zone, with its offset, so
// that the API reads the same instant whatever the server's own zone.
export const toIsoWithOffset = (date: Date, timezone: string): string =>
  toMinute(date).tz(timezone).format('YYYY-MM-DDTHH:mm:ssZ');

// Whether the targets hold hosts, which `with_services` extends to their
// services: hosts, host groups or pollers.
export const hasHostTargets = ({
  hostGroups,
  hosts,
  pollers
}: Pick<DowntimeFormValues, 'hostGroups' | 'hosts' | 'pollers'>): boolean =>
  hosts.length + hostGroups.length + pollers.length > 0;

const toIds = (entries: Array<{ id: number | string }>): Array<number> =>
  entries.map(({ id }) => Number(id));

interface PayloadOptions {
  // The services of the hosts are only offered with the right to schedule
  // downtimes on services: the default may ask for them all the same.
  canScheduleServices: boolean;
  timezone: string;
}

// A fixed downtime lasts its whole window: no duration is sent for it, the API
// derives it.
export const toAddDowntimesPayload = (
  values: DowntimeFormValues,
  { canScheduleServices, timezone }: PayloadOptions
): AddDowntimesPayload => {
  const startTime = values.startTime as Date;
  const endTime = values.endTime as Date;
  const fixed = values.kind === 'fixed';

  return {
    comment: toSingleLine(values.comment),
    ...(fixed ? {} : { duration: toSeconds(values.duration) }),
    end_time: toIsoWithOffset(endTime, timezone),
    fixed,
    host_group_ids: toIds(values.hostGroups),
    poller_ids: toIds(values.pollers),
    resources: toResourcesPayload(values),
    service_group_ids: toIds(values.serviceGroups),
    start_time: toIsoWithOffset(startTime, timezone),
    with_services:
      canScheduleServices &&
      hasHostTargets(values) &&
      values.withServices.checked
  };
};

interface WallTime {
  day: number;
  hour: number;
  minute: number;
  // From 0, as in Date.
  month: number;
  year: number;
}

const toWallTime = (instant: number, timezone: string): WallTime => {
  const date = dayjs(instant).tz(timezone);

  return {
    day: date.date(),
    hour: date.hour(),
    minute: date.minute(),
    month: date.month(),
    year: date.year()
  };
};

const sameWallTime = (left: WallTime, right: WallTime): boolean =>
  left.year === right.year &&
  left.month === right.month &&
  left.day === right.day &&
  left.hour === right.hour &&
  left.minute === right.minute;

const dayMs = 24 * 3600 * 1000;

// The instant a wall-clock time stands for in a time zone, resolved as
// JavaScript's Temporal does by default ("compatible"): a time the clocks
// skip, such as 02:30 when they go from 02:00 to 03:00, is read with the
// offset before the change, so lands as far after it (03:30); a time they
// repeat, when they go back, is the earlier of the two.
export const resolveWallTime = (wall: WallTime, timezone: string): Date => {
  const wallAsUtc = Date.UTC(
    wall.year,
    wall.month,
    wall.day,
    wall.hour,
    wall.minute
  );
  // The offsets a day before and a day after, in minutes. This assumes a zone
  // changes its offset at most once within two days, which holds for the
  // zones in use today.
  const offsetBefore = dayjs(wallAsUtc - dayMs)
    .tz(timezone)
    .utcOffset();
  const offsetAfter = dayjs(wallAsUtc + dayMs)
    .tz(timezone)
    .utcOffset();

  const matching = [offsetBefore, offsetAfter]
    .map((offset) => wallAsUtc - offset * 60 * 1000)
    .filter((instant) => sameWallTime(toWallTime(instant, timezone), wall))
    .sort((left, right) => left - right);

  return new Date(matching[0] ?? wallAsUtc - offsetBefore * 60 * 1000);
};

// The form fields an API property is shown on. The resources picked are
// hosts and services alike: shown on both, whichever the user is offered.
const violationFields: Record<string, Array<keyof DowntimeFormValues>> = {
  comment: ['comment'],
  duration: ['duration'],
  end_time: ['endTime'],
  host_group_ids: ['hostGroups'],
  poller_ids: ['pollers'],
  resources: ['hosts', 'services'],
  service_group_ids: ['serviceGroups'],
  start_time: ['startTime']
};

// The violations of a 422, one per line as `[property] message`: those of a
// property the form shows go on its fields, the first for each; the others,
// or lines naming no property, are kept as text.
export const toFieldViolations = (
  message: string
): {
  fields: Partial<Record<keyof DowntimeFormValues, string>>;
  others: Array<string>;
} => {
  const fields: Partial<Record<keyof DowntimeFormValues, string>> = {};
  const others: Array<string> = [];

  message
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => line !== '')
    .forEach((line) => {
      // The property may hold indexes: `[resources[0].host_id]`.
      const match = /^\[([\w.]+(?:\[\d+\][\w.]*)*)\]\s*(.*)$/.exec(line);
      if (!match) {
        others.push(line);

        return;
      }

      // `resources[0].host_id` is about the resources.
      const property = match[1].split(/[[.]/)[0];
      const text = match[2];
      const targets = violationFields[property];

      if (!targets) {
        others.push(text);

        return;
      }

      targets.forEach((field) => {
        fields[field] ??= text;
      });
    });

  return { fields, others };
};
