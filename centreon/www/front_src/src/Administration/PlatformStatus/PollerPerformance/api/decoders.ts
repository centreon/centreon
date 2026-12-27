import { JsonDecoder } from 'ts.data.json';

import { nullable } from '../../api/decoders';
import {
  type ConnectionState,
  connectionStates
} from '../../BrokerStatistics/models';
import {
  type MapLink,
  type MapNode,
  type NodeFailure,
  type NodeKind,
  nodeKinds,
  type PollerActivity,
  type PollerPerformance,
  type PollerState,
  pollerStates
} from '../models';

const pollerDecoder = JsonDecoder.object<PollerActivity>(
  {
    hostCheckExecutionTime: nullable(JsonDecoder.number),
    hostCheckLatency: nullable(JsonDecoder.number),
    id: JsonDecoder.number,
    isLocal: JsonDecoder.boolean,
    lastAliveAt: nullable(JsonDecoder.string),
    name: JsonDecoder.string,
    serviceCheckExecutionTime: nullable(JsonDecoder.number),
    serviceCheckLatency: nullable(JsonDecoder.number),
    startedAt: nullable(JsonDecoder.string),
    state: JsonDecoder.oneOf<PollerState>(
      pollerStates.map((state) => JsonDecoder.isExactly(state)),
      'Poller state'
    ),
    version: nullable(JsonDecoder.string)
  },
  'Poller activity',
  {
    hostCheckExecutionTime: 'host_check_execution_time',
    hostCheckLatency: 'host_check_latency',
    isLocal: 'is_local',
    lastAliveAt: 'last_alive_at',
    serviceCheckExecutionTime: 'service_check_execution_time',
    serviceCheckLatency: 'service_check_latency',
    startedAt: 'started_at'
  }
);

const nodeDecoder = JsonDecoder.object<MapNode>(
  {
    failure: nullable(
      JsonDecoder.oneOf<NodeFailure>(
        [
          JsonDecoder.isExactly('not_enabled'),
          JsonDecoder.isExactly('not_published'),
          JsonDecoder.isExactly('not_collected'),
          JsonDecoder.isExactly('unreadable')
        ],
        'Failure'
      )
    ),
    id: JsonDecoder.string,
    isOutdated: JsonDecoder.boolean,
    kind: JsonDecoder.oneOf<NodeKind>(
      nodeKinds.map((kind) => JsonDecoder.isExactly(kind)),
      'Node kind'
    ),
    name: JsonDecoder.string,
    pollerId: nullable(JsonDecoder.number)
  },
  'Map node',
  { isOutdated: 'is_outdated', pollerId: 'poller_id' }
);

const linkDecoder = JsonDecoder.object<MapLink>(
  {
    eventsPerSecond: nullable(JsonDecoder.number),
    isEncrypted: nullable(JsonDecoder.boolean),
    name: JsonDecoder.string,
    queuedEvents: nullable(JsonDecoder.number),
    source: JsonDecoder.string,
    state: JsonDecoder.oneOf<ConnectionState>(
      connectionStates.map((state) => JsonDecoder.isExactly(state)),
      'Connection state'
    ),
    target: JsonDecoder.string
  },
  'Map link',
  {
    eventsPerSecond: 'events_per_second',
    isEncrypted: 'is_encrypted',
    queuedEvents: 'queued_events'
  }
);

export const pollerPerformanceDecoder = JsonDecoder.object<PollerPerformance>(
  {
    isCollectionEnabled: JsonDecoder.boolean,
    links: JsonDecoder.array(linkDecoder, 'Map links'),
    nodes: JsonDecoder.array(nodeDecoder, 'Map nodes'),
    pollers: JsonDecoder.array(pollerDecoder, 'Poller activities')
  },
  'Poller performance',
  { isCollectionEnabled: 'is_collection_enabled' }
);
