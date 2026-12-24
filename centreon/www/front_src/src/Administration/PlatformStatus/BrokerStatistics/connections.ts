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

export const getFigures = ({ brokers }: BrokerStatistics): Figures => {
  const connections = brokers.flatMap(getConnections);

  return {
    brokers: brokers.length,
    brokersThatAnswer: brokers.filter(({ failure }) => failure === null).length,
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
