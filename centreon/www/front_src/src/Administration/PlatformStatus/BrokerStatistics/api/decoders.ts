import { JsonDecoder } from 'ts.data.json';

import { nullable } from '../../api/decoders';
import {
  type Broker,
  type BrokerConnection,
  type BrokerEndpoint,
  type BrokerModule,
  type BrokerStatistics,
  type ConnectionState,
  connectionStates,
  type Direction,
  type Failure
} from '../models';

const eventTypesDecoder = JsonDecoder.array(JsonDecoder.string, 'Event types');

const connectionDecoder = JsonDecoder.object<BrokerConnection>(
  {
    eventsPerSecond: JsonDecoder.number,
    hasQueueFile: JsonDecoder.boolean,
    lastConnectionAttemptAt: nullable(JsonDecoder.string),
    lastConnectionSuccessAt: nullable(JsonDecoder.string),
    lastEventAt: nullable(JsonDecoder.string),
    memoryFile: nullable(JsonDecoder.string),
    name: JsonDecoder.string,
    queuedEvents: JsonDecoder.number,
    queueFile: nullable(JsonDecoder.string),
    readFilters: eventTypesDecoder,
    state: JsonDecoder.oneOf<ConnectionState>(
      connectionStates.map((state) => JsonDecoder.isExactly(state)),
      'Connection state'
    ),
    status: JsonDecoder.string,
    unacknowledgedEvents: JsonDecoder.number,
    writeFilters: eventTypesDecoder
  },
  'Broker connection',
  {
    eventsPerSecond: 'events_per_second',
    hasQueueFile: 'has_queue_file',
    lastConnectionAttemptAt: 'last_connection_attempt_at',
    lastConnectionSuccessAt: 'last_connection_success_at',
    lastEventAt: 'last_event_at',
    memoryFile: 'memory_file',
    queuedEvents: 'queued_events',
    queueFile: 'queue_file',
    readFilters: 'read_filters',
    unacknowledgedEvents: 'unacknowledged_events',
    writeFilters: 'write_filters'
  }
);

const endpointDecoder = JsonDecoder.object<BrokerEndpoint>(
  {
    clients: JsonDecoder.array(connectionDecoder, 'Clients'),
    connection: connectionDecoder,
    direction: nullable(
      JsonDecoder.oneOf<Direction>(
        [JsonDecoder.isExactly('input'), JsonDecoder.isExactly('output')],
        'Direction'
      )
    ),
    failover: nullable(connectionDecoder),
    isOnePeerRetention: nullable(JsonDecoder.boolean),
    peers: JsonDecoder.array(JsonDecoder.string, 'Peers')
  },
  'Broker endpoint',
  { isOnePeerRetention: 'is_one_peer_retention' }
);

const moduleDecoder = JsonDecoder.object<BrokerModule>(
  { isLoaded: JsonDecoder.boolean, name: JsonDecoder.string },
  'Broker module',
  { isLoaded: 'is_loaded' }
);

const brokerDecoder = JsonDecoder.object<Broker>(
  {
    endpoints: JsonDecoder.array(endpointDecoder, 'Endpoints'),
    failure: nullable(
      JsonDecoder.oneOf<Failure>(
        [
          JsonDecoder.isExactly('not_published'),
          JsonDecoder.isExactly('not_collected'),
          JsonDecoder.isExactly('unreadable')
        ],
        'Failure'
      )
    ),
    isOutdated: JsonDecoder.boolean,
    measuredAt: nullable(JsonDecoder.string),
    modules: JsonDecoder.array(moduleDecoder, 'Modules'),
    name: JsonDecoder.string,
    version: nullable(JsonDecoder.string)
  },
  'Broker',
  { isOutdated: 'is_outdated', measuredAt: 'measured_at' }
);

export const brokerStatisticsDecoder = JsonDecoder.object<BrokerStatistics>(
  {
    brokers: JsonDecoder.array(brokerDecoder, 'Brokers'),
    isCollectionEnabled: JsonDecoder.boolean,
    isLocal: JsonDecoder.boolean,
    pollerId: JsonDecoder.number,
    pollerName: JsonDecoder.string
  },
  'Broker statistics',
  {
    isCollectionEnabled: 'is_collection_enabled',
    isLocal: 'is_local',
    pollerId: 'poller_id',
    pollerName: 'poller_name'
  }
);
