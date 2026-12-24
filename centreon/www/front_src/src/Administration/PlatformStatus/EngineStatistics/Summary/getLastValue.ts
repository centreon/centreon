import { findLast } from 'ramda';

import type { ChartName, EngineChart, MetricName } from '../models';

interface Props {
  chart: ChartName;
  charts: Array<EngineChart>;
  metric: MetricName;
}

// The last thing measured: the current step often is not yet.
export const getLastValue = ({
  chart,
  charts,
  metric
}: Props): number | null => {
  const values =
    charts
      .find(({ name }) => name === chart)
      ?.metrics.find(({ name }) => name === metric)?.values ?? [];

  return findLast((value) => value !== null, values) ?? null;
};
