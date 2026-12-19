import { type LineChartData, useGraphQuery } from '@centreon/ui';

import { equals, find, head, isNil } from 'ramda';

import type { FormTimePeriod, Metric, Resource } from '../../models';
import { metricHistoryEndpoint } from './api/endpoints';

type GraphQueryProps = Parameters<typeof useGraphQuery>[0];

interface Props {
  isEnabled: boolean;
  isMetaServiceSelected: boolean;
  metrics: Array<Metric>;
  prefix: string;
  refreshCount: number;
  refreshInterval: number | false;
  resources: Array<Resource>;
  timePeriod?: FormTimePeriod;
}

interface UseMetricHistoryState {
  history?: LineChartData;
}

// The recent values of the selected metric, from the endpoint and with the
// period handling of the Metrics graph widget.
const useMetricHistory = ({
  isEnabled,
  isMetaServiceSelected,
  metrics,
  prefix,
  refreshCount,
  refreshInterval,
  resources,
  timePeriod
}: Props): UseMetricHistoryState => {
  const selectedMetric = head(metrics);

  const { graphData } = useGraphQuery({
    baseEndpoint: metricHistoryEndpoint,
    bypassMetricsExclusion: true,
    isEnabled: isEnabled && !isNil(selectedMetric),
    metrics: selectedMetric ? [selectedMetric] : [],
    // Kept apart from the current value, which the widget reads with the same
    // metrics and resources from another endpoint.
    prefix: `${prefix}_history`,
    refreshCount,
    refreshInterval,
    // The widget resources, as the Metrics graph widget passes them.
    resources: resources as GraphQueryProps['resources'],
    timePeriod
  });

  if (!isEnabled || isNil(graphData)) {
    return { history: undefined };
  }

  // A service name can match a service on several hosts: keep the metric the
  // widget shows. A meta-service has a single metric.
  const metric = isMetaServiceSelected
    ? head(graphData.metrics)
    : find(
        ({ metric_id }) => equals(metric_id, selectedMetric?.id),
        graphData.metrics
      );

  if (isNil(metric)) {
    return { history: undefined };
  }

  return { history: { ...graphData, metrics: [metric] } };
};

export default useMetricHistory;
