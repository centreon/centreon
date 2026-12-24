export const connectionStates = [
  'connected',
  'connecting',
  'listening',
  'disconnected',
  'blocked',
  'sleeping',
  'unknown'
] as const;

export type ConnectionState = (typeof connectionStates)[number];

export type Direction = 'input' | 'output';

export type Failure = 'not_published' | 'not_collected' | 'unreadable';

export interface BrokerConnection {
  eventsPerSecond: number;
  // whether events that cannot be sent wait in a file
  hasQueueFile: boolean;
  lastConnectionAttemptAt: string | null;
  lastConnectionSuccessAt: string | null;
  lastEventAt: string | null;
  memoryFile: string | null;
  name: string;
  queuedEvents: number;
  // null when none, or when the broker does not tell where it is
  queueFile: string | null;
  // types of events, or `all`
  readFilters: Array<string>;
  state: ConnectionState;
  // in the words of the broker
  status: string;
  unacknowledgedEvents: number;
  writeFilters: Array<string>;
}

export interface BrokerEndpoint {
  // the connections of the peers that joined an endpoint that listens
  clients: Array<BrokerConnection>;
  connection: BrokerConnection;
  direction: Direction | null;
  failover: BrokerConnection | null;
  isOnePeerRetention: boolean | null;
  peers: Array<string>;
}

export interface BrokerModule {
  isLoaded: boolean;
  name: string;
}

export interface Broker {
  endpoints: Array<BrokerEndpoint>;
  // why there are no statistics, null when there are
  failure: Failure | null;
  // too old to tell what the broker does now
  isOutdated: boolean;
  measuredAt: string | null;
  modules: Array<BrokerModule>;
  name: string;
  version: string | null;
}

export interface BrokerStatistics {
  brokers: Array<Broker>;
  isCollectionEnabled: boolean;
  isLocal: boolean;
  pollerId: number;
  pollerName: string;
}
