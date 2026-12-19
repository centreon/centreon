// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import {
  ContentWithCircularLoading,
  useGraphQuery,
  useRefreshInterval
} from '@centreon/ui';
import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { equals, isNil, last } from 'ramda';
import { type ReactElement } from 'react';

import type {
  FormTimePeriod,
  GlobalRefreshInterval,
  Metric,
  Resource
} from '../../models';
import NoResources from '../../NoResources';
import useThresholds from '../../useThresholds';
import {
  areResourcesFullfilled,
  getIsMetaServiceSelected,
  getWidgetEndpoint
} from '../../utils';
import { selectEndpoint } from './api/endpoints';
import type {
  FormThreshold,
  SingleMetricGraphType,
  ValueFormat
} from './models';
import SingleMetricRenderer from './SingleMetricRenderer';
import useMetricHistory from './useMetricHistory';

interface Props {
  dashboardId: number | string;
  displayType: SingleMetricGraphType;
  globalRefreshInterval: GlobalRefreshInterval;
  id: string;
  isFromPreview;
  metrics: Array<Metric>;
  playlistHash?: string;
  refreshCount: number;
  refreshInterval: 'default' | 'custom' | 'manual';
  refreshIntervalCustom?: number;
  resources: Array<Resource>;
  threshold: FormThreshold;
  timeperiod?: FormTimePeriod;
  valueFormat: ValueFormat;
  widgetPrefixQuery: string;
  isInViewport: boolean;
}

const Graph = ({
  metrics,
  displayType,
  threshold,
  timeperiod,
  refreshInterval,
  refreshIntervalCustom,
  globalRefreshInterval,
  valueFormat,
  refreshCount,
  resources,
  isFromPreview,
  playlistHash,
  dashboardId,
  id,
  widgetPrefixQuery,
  isInViewport
}: Props): ReactElement => {
  const isOnPublicPage = useAtomValue(isOnPublicPageAtom);
  const refreshIntervalToUse = useRefreshInterval({
    globalRefreshInterval,
    refreshInterval,
    refreshIntervalCustom
  });

  const isMetaServiceSelected = getIsMetaServiceSelected(resources);

  const metricId = metrics[0]?.id;
  const metricName = metrics[0]?.name;

  const getServiceId = () => {
    const service = last(
      resources.find(({ resourceType }) => equals(resourceType, 'service'))
        ?.resources || []
    );

    if (isMetaServiceSelected) {
      return resources[0]?.resources[0]?.id;
    }

    return metrics.find(({ serviceName }) => equals(serviceName, service?.name))
      ?.serviceId;
  };

  const hostId = last(
    resources.find(({ resourceType }) => !equals(resourceType, 'service'))
      ?.resources || []
  )?.id;

  const baseEndpoint = getWidgetEndpoint({
    dashboardId,
    defaultEndpoint: selectEndpoint({
      hostId,
      idForService: getServiceId(),
      isMetaServiceSelected,
      metricName
    }),
    displayType,
    isOnPublicPage,
    playlistHash,
    widgetId: id
  });

  const { graphData, isGraphLoading, isMetricsEmpty } = useGraphQuery({
    baseEndpoint,
    bypassMetricsExclusion: true,
    bypassQueryParams: true,
    isEnabled:
      (isInViewport ?? true) &&
      Boolean(hostId && (getServiceId() || isMetaServiceSelected)),
    metrics,
    prefix: widgetPrefixQuery,
    refreshCount,
    refreshInterval: refreshIntervalToUse,
    resources
  });

  // The public endpoint of a widget only serves the current value: on a
  // public page, the value is shown without its graph.
  const { history } = useMetricHistory({
    isEnabled:
      equals(displayType, 'sparkline') &&
      !isOnPublicPage &&
      (isInViewport ?? true) &&
      Boolean(hostId && (getServiceId() || isMetaServiceSelected)),
    isMetaServiceSelected,
    metrics,
    prefix: widgetPrefixQuery,
    refreshCount,
    refreshInterval: refreshIntervalToUse,
    resources,
    timePeriod: timeperiod
  });

  const displayAsRaw = equals('raw')(valueFormat);

  const formattedGraphData = graphData
    ? {
        ...graphData,
        metrics: graphData?.metrics?.map((metric) => ({
          ...metric,
          data: [metric?.current_value]
        }))
      }
    : undefined;

  const formattedThresholds = useThresholds({
    data: formattedGraphData,
    displayAsRaw,
    isMetaServiceSelected,
    metricName,
    thresholds: threshold
  });

  const areResourcesOk = areResourcesFullfilled(resources);

  if (
    !areResourcesOk ||
    (!isMetaServiceSelected && isMetricsEmpty) ||
    (isFromPreview && isGraphLoading && isNil(graphData))
  ) {
    return <NoResources />;
  }

  const filteredGraphData = formattedGraphData
    ? {
        ...formattedGraphData,
        metrics: isMetaServiceSelected
          ? formattedGraphData.metrics
          : formattedGraphData.metrics.filter((metric) =>
              equals(metricId, metric.metric_id)
            )
      }
    : formattedGraphData;

  const props = {
    baseColor: threshold.baseColor,
    data: filteredGraphData,
    displayAsRaw,
    thresholds: formattedThresholds
  };

  return (
    <ContentWithCircularLoading
      alignCenter
      loading={(isFromPreview && isGraphLoading) || false}
    >
      <SingleMetricRenderer
        graphProps={props}
        history={history}
        singleMetricGraphType={displayType}
      />
    </ContentWithCircularLoading>
  );
};

export default Graph;
