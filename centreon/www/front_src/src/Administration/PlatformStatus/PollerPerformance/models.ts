import type { ConnectionState, Failure } from '../BrokerStatistics/models';
import type { Poller } from '../models';

export const pollerStates = ['running', 'stopped', 'unknown'] as const;

export type PollerState = (typeof pollerStates)[number];

// The averages are in seconds, null when they are not measured.
export interface PollerActivity extends Poller {
  hostCheckExecutionTime: number | null;
  hostCheckLatency: number | null;
  lastAliveAt: string | null;
  serviceCheckExecutionTime: number | null;
  serviceCheckLatency: number | null;
  startedAt: string | null;
  state: PollerState;
  version: string | null;
}

export const nodeKinds = [
  'engine',
  'broker',
  'database',
  'graphs',
  'stream_connector',
  'script',
  'file',
  'server',
  'other'
] as const;

export type NodeKind = (typeof nodeKinds)[number];

export type NodeFailure = Failure | 'not_enabled';

// A place the monitoring data goes through.
export interface MapNode {
  // why its statistics are not there, null when they are
  failure: NodeFailure | null;
  id: string;
  // its statistics are too old to tell the state of its links
  isOutdated: boolean;
  kind: NodeKind;
  name: string;
  // of an engine or a broker
  pollerId: number | null;
}

// The data goes from the source to the target.
export interface MapLink {
  eventsPerSecond: number | null;
  // null when the brokers agree on it by themselves
  isEncrypted: boolean | null;
  name: string;
  queuedEvents: number | null;
  source: string;
  state: ConnectionState;
  target: string;
}

export interface DataFlow {
  links: Array<MapLink>;
  nodes: Array<MapNode>;
}

export interface PollerPerformance extends DataFlow {
  isCollectionEnabled: boolean;
  pollers: Array<PollerActivity>;
}
