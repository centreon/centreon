export const brokerStatisticsEndpoint = '/administration/broker_statistics';
export const brokerStatisticsPollersEndpoint = `${brokerStatisticsEndpoint}/pollers`;

export const getBrokerStatisticsEndpoint = (pollerId: number): string =>
  `${brokerStatisticsEndpoint}/${pollerId}`;
