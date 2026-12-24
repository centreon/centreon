import type {
  Broker,
  BrokerConnection,
  BrokerStatistics,
  ConnectionState
} from './models';

const establishedStates: Array<ConnectionState> = ['connected', 'listening'];

export const isEstablished = ({ state }: BrokerConnection): boolean =>
  establishedStates.includes(state);

// Every connection of a broker, those of its peers included.
export const getConnections = ({
  endpoints
}: Broker): Array<BrokerConnection> =>
  endpoints.flatMap(({ clients, connection }) => [connection, ...clients]);

interface Figures {
  brokers: number;
  brokersThatAnswer: number;
  connections: number;
  connectionsDown: number;
  eventsPerSecond: number;
  queuedEvents: number;
}

// What a broker did long ago says nothing of now: only those that answer count.
export const getFigures = ({ brokers }: BrokerStatistics): Figures => {
  const brokersThatAnswer = brokers.filter(
    ({ failure, isOutdated }) => failure === null && !isOutdated
  );
  const connections = brokersThatAnswer.flatMap(getConnections);

  return {
    brokers: brokers.length,
    brokersThatAnswer: brokersThatAnswer.length,
    connections: connections.length,
    connectionsDown: connections.filter(
      (connection) => !isEstablished(connection)
    ).length,
    eventsPerSecond: connections.reduce(
      (total, connection) => total + connection.eventsPerSecond,
      0
    ),
    queuedEvents: connections.reduce(
      (total, connection) => total + connection.queuedEvents,
      0
    )
  };
};
