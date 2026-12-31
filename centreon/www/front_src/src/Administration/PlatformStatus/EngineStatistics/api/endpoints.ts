import type { Period } from '../models';

export const engineStatisticsEndpoint = '/administration/engine_statistics';
export const engineStatisticsPollersEndpoint = `${engineStatisticsEndpoint}/pollers`;

export const getEngineStatisticsEndpoint = ({
  end,
  pollerId,
  start
}: Period & { pollerId: number }): string =>
  `${engineStatisticsEndpoint}/${pollerId}?start=${encodeURIComponent(start)}&end=${encodeURIComponent(end)}`;
