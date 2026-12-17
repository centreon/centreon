// What the API answers, in the shape it answers it: snake_case keys, unset
// values left out.
const toCollection = (member: Array<object>, totalItems = member.length) => ({
  '@context': '/centreon/api/contexts/Downtime',
  '@id': '/centreon/api/monitoring/downtimes',
  '@type': 'Collection',
  member,
  totalItems
});

export const xssComment =
  '<img src=x onerror=alert(1)> see https://example.com/runbook';

// The dates of the downtimes, from now: fixed ones would end up in the past,
// or a different number of days away. To the minute, as the API stores them.
const minute = 60 * 1000;
const hour = 60 * minute;
const day = 24 * hour;
const now = Math.floor(Date.now() / minute) * minute;
const at = (offset: number): string =>
  new Date(now + offset).toISOString().replace('.000Z', '+00:00');

export const fixtureDates = {
  // Under way: started an hour ago, for two hours.
  inProgressEnd: at(hour),
  inProgressStart: at(-hour),
  // To come in two days and three hours, for four hours.
  scheduledEnd: at(2 * day + 7 * hour),
  scheduledStart: at(2 * day + 3 * hour)
};

export const downtimesResponse = toCollection(
  [
    {
      '@id': '/centreon/api/monitoring/downtimes/1',
      actual_start_time: fixtureDates.inProgressStart,
      author: 'admin',
      comment: 'Disk replacement',
      duration: 7200,
      end_time: fixtureDates.inProgressEnd,
      entry_time: at(-day),
      fixed: true,
      host: { id: 10, name: 'web-01' },
      id: 1,
      is_cancellable: true,
      is_recurrent: false,
      resource_type: 'host',
      start_time: fixtureDates.inProgressStart,
      status: 'in_progress'
    },
    {
      '@id': '/centreon/api/monitoring/downtimes/2',
      author: 'jdoe',
      comment: xssComment,
      duration: 1800,
      end_time: fixtureDates.scheduledEnd,
      entry_time: at(-2 * day),
      fixed: false,
      host: { id: 10, name: 'web-01' },
      id: 2,
      is_cancellable: true,
      is_recurrent: true,
      resource_type: 'service',
      service: { description: 'HTTP', id: 20, name: 'HTTP' },
      start_time: fixtureDates.scheduledStart,
      status: 'scheduled'
    },
    {
      '@id': '/centreon/api/monitoring/downtimes/3',
      actual_end_time: at(-11 * day),
      actual_start_time: at(-11 * day - hour),
      comment: 'Upgrade',
      duration: 3600,
      end_time: at(-11 * day),
      entry_time: at(-12 * day),
      fixed: true,
      host: { id: 30, name: '_Module_Meta' },
      id: 3,
      is_cancellable: false,
      is_recurrent: false,
      resource_type: 'service',
      service: { description: 'meta_1', id: 40, name: 'Global latency' },
      start_time: at(-11 * day - hour),
      status: 'finished'
    },
    {
      '@id': '/centreon/api/monitoring/downtimes/4',
      author: 'admin',
      comment: 'Postponed',
      duration: 3600,
      end_time: at(7 * day + hour),
      entry_time: at(-10 * day),
      fixed: true,
      host: { id: 11, name: 'db-01' },
      id: 4,
      is_cancellable: false,
      is_recurrent: false,
      resource_type: 'host',
      start_time: at(7 * day),
      status: 'cancelled'
    }
  ],
  42
);

// Times the broker left unset, or that cannot be read.
export const odditiesResponse = toCollection([
  {
    '@id': '/centreon/api/monitoring/downtimes/5',
    comment: 'Odd times',
    duration: 3600,
    fixed: true,
    host: { id: 12, name: 'app-01' },
    id: 5,
    is_cancellable: true,
    is_recurrent: false,
    resource_type: 'host',
    start_time: 'not a date',
    status: 'scheduled'
  }
]);

export const emptyDowntimesResponse = toCollection([]);

export const hostChoicesResponse = toCollection([
  { id: 10, name: 'web-01' },
  { id: 11, name: 'db-01' }
]);

export const serviceChoicesResponse = toCollection([
  { host_id: 10, name: 'web-01 / HTTP', service_id: 20 },
  { host_id: 11, name: 'db-01 / MySQL', service_id: 21 }
]);

export const hostGroupChoicesResponse = toCollection([
  { id: 3, name: 'Linux servers' }
]);

export const serviceGroupChoicesResponse = toCollection([
  { id: 4, name: 'Web checks' }
]);

export const pollerChoicesResponse = toCollection([
  { id: 5, name: 'Poller Paris' }
]);

export const resolvedHostResponse = toCollection([{ id: 10, name: 'web-01' }]);

export const resolvedServiceResponse = toCollection([
  { host_id: 10, name: 'web-01 / HTTP', service_id: 20 }
]);

// Active, but on a poller removed since: the API would not cancel it.
export const notCancellableResponse = toCollection([
  {
    '@id': '/centreon/api/monitoring/downtimes/6',
    comment: 'Poller gone',
    duration: 3600,
    end_time: at(2 * day),
    entry_time: at(-day),
    fixed: true,
    host: { id: 13, name: 'old-01' },
    id: 6,
    is_cancellable: false,
    is_recurrent: false,
    resource_type: 'host',
    start_time: at(day),
    status: 'scheduled'
  }
]);
