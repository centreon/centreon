// What the API answers, in the shape it answers it: JSON-LD, snake_case keys,
// every nested object with its type, null values sent as null.
type Status = [string, number, number, number | null, number | null];

const toStatus = ([
  status,
  duration,
  percentage,
  percentageOfKnownTime,
  alerts
]: Status) => ({
  '@type': 'StatusAvailabilityOutput',
  alerts,
  duration,
  percentage,
  percentage_of_known_time: percentageOfKnownTime,
  status
});

export const hostStatuses: Array<Status> = [
  ['up', 209_600, 34.66, 95.45, 1],
  ['down', 6_400, 1.06, 2.91, 2],
  ['unreachable', 3_600, 0.6, 1.64, 1],
  ['downtime', 36_000, 5.95, null, null],
  ['undetermined', 349_200, 57.74, null, null]
];

const serviceStatuses: Array<Status> = [
  ['ok', 166_400, 27.51, 96.3, 1],
  ['warning', 0, 0, 0, 0],
  ['critical', 6_400, 1.06, 3.7, 2],
  ['unknown', 0, 0, 0, 0],
  ['downtime', 0, 0, null, null],
  ['undetermined', 432_000, 71.43, null, null]
];

const period = {
  '@type': 'ReportingPeriodOutput',
  end: '2026-11-09T00:00:00+00:00',
  preset: null,
  reported_duration: 604_800,
  start: '2026-11-02T00:00:00+00:00',
  timezone: 'UTC'
};

export const hostId = 14;
export const serviceId = 26;
export const hostGroupId = 3;
export const serviceGroupId = 5;

// A name that must show as text, never as markup.
export const xssName = '<img src=x onerror=alert(1)>';

export const hostReport = {
  '@id': `/centreon/api/reporting/availability/hosts/${hostId}`,
  '@type': 'HostAvailability',
  id: hostId,
  name: 'web-01',
  period,
  services: {
    '@type': 'MembersAvailabilityOutput',
    count: 3,
    statuses: [
      ['ok', 55_467, 9.17, 64.2, 1],
      ['warning', 28_800, 4.76, 33.33, 3],
      ['critical', 2_133, 0.35, 2.47, 2],
      ['unknown', 0, 0, 0, 0],
      ['downtime', 0, 0, null, null],
      ['undetermined', 518_400, 85.71, null, null]
    ].map((status) => toStatus(status as Status)),
    total_alerts: 6
  },
  statuses: hostStatuses.map(toStatus),
  total_alerts: 4
};

export const serviceReport = {
  '@type': 'ServiceAvailability',
  host: { '@type': 'ResourceReferenceOutput', id: hostId, name: 'web-01' },
  id: serviceId,
  name: 'Ping',
  period,
  statuses: serviceStatuses.map(toStatus),
  total_alerts: 3
};

export const hostGroupReport = {
  '@type': 'HostGroupAvailability',
  id: hostGroupId,
  member_count: 2,
  name: 'hg-web',
  period,
  statuses: hostStatuses.map(toStatus),
  total_alerts: 4
};

export const serviceGroupReport = {
  '@type': 'ServiceGroupAvailability',
  id: serviceGroupId,
  member_count: 2,
  name: 'sg-main',
  period,
  statuses: serviceStatuses.map(toStatus),
  total_alerts: 3
};

const toCollection = (member: Array<object>, totalItems = member.length) => ({
  '@type': 'Collection',
  member,
  totalItems
});

export const hostServices = toCollection([
  {
    '@type': 'ServiceAvailabilityRowOutput',
    host: { id: hostId, name: 'web-01' },
    id: serviceId,
    name: 'Ping',
    statuses: serviceStatuses.map(toStatus),
    total_alerts: 3
  },
  {
    '@type': 'ServiceAvailabilityRowOutput',
    host: { id: hostId, name: 'web-01' },
    id: 27,
    name: xssName,
    statuses: serviceStatuses.map(toStatus),
    total_alerts: 0
  }
]);

export const hostGroupHosts = toCollection(
  [
    {
      '@type': 'HostAvailabilityRowOutput',
      id: hostId,
      name: 'web-01',
      statuses: hostStatuses.map(toStatus),
      total_alerts: 4
    },
    {
      '@type': 'HostAvailabilityRowOutput',
      id: 15,
      name: 'web-02',
      statuses: [
        ['up', 0, 0, 0, 0],
        ['down', 0, 0, 0, 0],
        ['unreachable', 0, 0, 0, 0],
        ['downtime', 0, 0, null, null],
        ['undetermined', 604_800, 100, null, null]
      ].map((status) => toStatus(status as Status)),
      total_alerts: 0
    }
  ],
  12
);

export const serviceGroupServices = toCollection([
  {
    '@type': 'ServiceAvailabilityRowOutput',
    host: { id: 16, name: 'db-01' },
    id: 30,
    name: 'Load',
    statuses: serviceStatuses.map(toStatus),
    total_alerts: 4
  },
  {
    '@type': 'ServiceAvailabilityRowOutput',
    host: { id: hostId, name: 'web-01' },
    id: serviceId,
    name: 'Ping',
    statuses: serviceStatuses.map(toStatus),
    total_alerts: 3
  }
]);

export const days = toCollection([
  {
    '@type': 'DailyAvailabilityOutput',
    date: '2026-11-02',
    end: '2026-11-03T00:00:00+00:00',
    start: '2026-11-02T00:00:00+00:00',
    statuses: [
      ['up', 80_000, 92.59, 92.59, 1],
      ['down', 6_400, 7.41, 7.41, 2],
      ['unreachable', 0, 0, 0, 0],
      ['downtime', 0, 0, null, null],
      ['undetermined', 0, 0, null, null]
    ].map((status) => toStatus(status as Status)),
    total_alerts: 3
  },
  {
    '@type': 'DailyAvailabilityOutput',
    date: '2026-11-03',
    end: '2026-11-04T00:00:00+00:00',
    start: '2026-11-03T00:00:00+00:00',
    statuses: [
      ['up', 86_400, 100, 100, 0],
      ['down', 0, 0, 0, 0],
      ['unreachable', 0, 0, 0, 0],
      ['downtime', 0, 0, null, null],
      ['undetermined', 0, 0, null, null]
    ].map((status) => toStatus(status as Status)),
    total_alerts: 0
  }
]);

export const pickerOptions = (names: Array<[number, string]>) =>
  toCollection(
    names.map(([id, name]) => ({
      '@type': 'ResourceReferenceOutput',
      id,
      name
    }))
  );
