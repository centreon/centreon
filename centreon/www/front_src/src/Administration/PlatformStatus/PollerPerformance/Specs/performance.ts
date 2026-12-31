export const centralId = 1;
export const pollerId = 2;
export const stoppedPollerId = 3;

// The API leaves the null values out.
const node = (id: string, kind: string, name: string, values = {}): object => ({
  id,
  is_outdated: false,
  kind,
  name,
  ...values
});

const link = (
  name: string,
  source: string,
  target: string,
  values = {}
): object => ({
  events_per_second: 0,
  is_encrypted: false,
  name,
  queued_events: 0,
  source,
  state: 'connected',
  target,
  ...values
});

// A central server with its three brokers, and two pollers that send to it.
export const performance = {
  is_collection_enabled: true,
  links: [
    link('central-module-output', 'module-1', 'master', {
      events_per_second: 5.8
    }),
    link('poller-module-output', 'module-2', 'master', {
      events_per_second: 12.25,
      is_encrypted: true
    }),
    link('mobile-module-output', 'module-3', 'master', {
      queued_events: 1200,
      state: 'disconnected'
    }),
    link('master-rrd', 'master', 'rrd', { events_per_second: 9.5 }),
    link('master-sql', 'master', 'database', { events_per_second: 18.1 }),
    link('master-connector', 'master', 'connector', {
      queued_events: 40,
      state: 'connecting'
    }),
    link('graphs', 'rrd', 'graphs', { events_per_second: 9.4 }),
    link('replica', 'rrd', 'server', {
      events_per_second: undefined,
      queued_events: undefined,
      state: 'unknown'
    })
  ],
  nodes: [
    node('master', 'broker', 'central-broker-master', { poller_id: centralId }),
    node('rrd', 'broker', 'central-rrd-master', { poller_id: centralId }),
    node('module-1', 'engine', 'central-module', { poller_id: centralId }),
    node('module-2', 'engine', 'poller-module', { poller_id: pollerId }),
    node('module-3', 'engine', 'mobile-module', {
      failure: 'not_collected',
      poller_id: stoppedPollerId
    }),
    node('database', 'database', 'central-sql'),
    node('connector', 'stream_connector', 'splunk'),
    node('graphs', 'graphs', 'central-graphs'),
    node('server', 'server', '203.0.113.9:5669')
  ],
  pollers: [
    {
      host_check_latency: 0.12,
      id: centralId,
      is_local: true,
      last_alive_at: '2026-10-05T10:00:00+00:00',
      name: 'Central',
      service_check_latency: 0.254,
      started_at: '2026-10-01T08:00:00+00:00',
      state: 'running',
      version: '26.10.1'
    },
    {
      host_check_latency: 0.4,
      id: pollerId,
      is_local: false,
      last_alive_at: '2026-10-05T10:00:02+00:00',
      name: 'Paris',
      service_check_latency: 1.5,
      state: 'running',
      version: '26.10.1'
    },
    {
      id: stoppedPollerId,
      is_local: false,
      last_alive_at: '2026-09-28T03:12:00+00:00',
      name: 'Mobile',
      state: 'stopped',
      version: '26.04.2'
    }
  ]
};
