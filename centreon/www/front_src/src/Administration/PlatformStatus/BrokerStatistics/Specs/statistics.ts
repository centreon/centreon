// The API leaves the null values out.
const connection = (name: string, values: object = {}): object => ({
  events_per_second: 0,
  has_queue_file: false,
  last_connection_attempt_at: '2026-10-05T08:00:00+00:00',
  last_connection_success_at: '2026-10-05T08:00:01+00:00',
  last_event_at: '2026-10-05T10:00:00+00:00',
  name,
  queued_events: 0,
  read_filters: ['all'],
  state: 'connected',
  status: 'reading event from multiplexing engine',
  unacknowledged_events: 0,
  write_filters: [],
  ...values
});

const endpoint = (value: object, values: object = {}): object => ({
  clients: [],
  connection: value,
  peers: [],
  ...values
});

export const centralId = 1;
export const pollerId = 2;

export const masterBroker = {
  endpoints: [
    endpoint(
      connection('central-broker-master-input', {
        last_connection_attempt_at: undefined,
        last_connection_success_at: undefined,
        state: 'listening',
        status: ''
      }),
      {
        clients: [
          connection('central-broker-master-input-1', { status: '' }),
          // waits in a file the broker does not name
          connection('central-broker-master-input-365', {
            events_per_second: 3.63,
            has_queue_file: true,
            status: '',
            unacknowledged_events: 36
          })
        ],
        direction: 'input',
        is_one_peer_retention: false,
        peers: ['127.0.0.1:38734', '192.0.2.11:53341']
      }
    ),
    endpoint(
      connection('central-broker-master-sql', {
        events_per_second: 5.8,
        queued_events: 1200,
        read_filters: ['Host', 'Service'],
        write_filters: ['Host']
      }),
      { direction: 'output' }
    ),
    endpoint(
      connection('central-broker-master-rrd', {
        has_queue_file: true,
        last_connection_success_at: undefined,
        memory_file: '/var/lib/centreon-broker/master.memory.rrd',
        queue_file: '/var/lib/centreon-broker/master.queue.rrd',
        queued_events: 34,
        state: 'disconnected'
      }),
      { direction: 'output', failover: connection('rrd-failover') }
    )
  ],
  is_outdated: false,
  measured_at: '2026-10-05T10:00:05+00:00',
  modules: [
    { is_loaded: true, name: 'neb' },
    { is_loaded: true, name: 'unified_sql' },
    { is_loaded: false, name: "l'tls" }
  ],
  name: 'central-broker-master',
  version: '26.10.1'
};

export const centralStatistics = {
  brokers: [
    masterBroker,
    {
      endpoints: [],
      failure: 'not_published',
      is_outdated: false,
      modules: [],
      name: 'central-rrd-master'
    }
  ],
  is_collection_enabled: true,
  is_local: true,
  poller_id: centralId,
  poller_name: 'Central'
};

export const pollerStatistics = {
  brokers: [
    {
      endpoints: [],
      failure: 'not_collected',
      is_outdated: false,
      modules: [],
      name: 'poller-module'
    }
  ],
  is_collection_enabled: false,
  is_local: false,
  poller_id: pollerId,
  poller_name: 'Paris'
};
