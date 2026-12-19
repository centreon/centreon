import { ReactElement } from 'react';

import { CommonWidgetProps, Data, FormTimePeriod } from '../../models';
import Graph from './Graph';
import { FormThreshold, SingleMetricGraphType, ValueFormat } from './models';

interface Props extends CommonWidgetProps<object> {
  panelData: Data;
  panelOptions: {
    displayType: SingleMetricGraphType;
    refreshInterval: 'default' | 'custom';
    refreshIntervalCustom?: number;
    threshold: FormThreshold;
    timeperiod?: FormTimePeriod;
    valueFormat: ValueFormat;
  };
}

const SingleMetric = ({
  panelData,
  panelOptions,
  globalRefreshInterval,
  refreshCount,
  isFromPreview,
  playlistHash,
  dashboardId,
  id,
  widgetPrefixQuery,
  isInViewport
}: Props): ReactElement => (
  <Graph
    isInViewport={isInViewport}
    {...panelData}
    {...panelOptions}
    dashboardId={dashboardId}
    globalRefreshInterval={globalRefreshInterval}
    id={id}
    isFromPreview={isFromPreview}
    playlistHash={playlistHash}
    refreshCount={refreshCount}
    widgetPrefixQuery={widgetPrefixQuery}
  />
);

export default SingleMetric;
