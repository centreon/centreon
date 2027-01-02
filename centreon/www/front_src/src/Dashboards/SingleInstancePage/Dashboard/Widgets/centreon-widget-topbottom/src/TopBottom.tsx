import { LoadingSkeleton } from '@centreon/ui';

import { equals } from 'ramda';
import { ReactElement, useRef } from 'react';

import {
  CommonWidgetProps,
  FormThreshold,
  GlobalRefreshInterval,
  Metric,
  Resource
} from '../../models';
import NoResources from '../../NoResources';
import { areResourcesFullfilled } from '../../utils';
import Label from './Label';
import MetricContainer from './MetricContainer';
import MetricTop from './MetricTop';
import { TopBottomSettings } from './models';
import { useTopBottomStyles } from './TopBottom.styles';
import useSingleBarCurrentWidth from './useSingleBarCurrentWidth';
import useTopBottom from './useTopBottom';

interface TopBottomProps
  extends Pick<
    CommonWidgetProps<object>,
    'playlistHash' | 'dashboardId' | 'id' | 'widgetPrefixQuery' | 'isInViewport'
  > {
  globalRefreshInterval: GlobalRefreshInterval;
  isFromPreview?: boolean;
  metrics: Array<Metric>;
  refreshCount: number;
  refreshInterval: 'default' | 'custom' | 'manual';
  refreshIntervalCustom?: number;
  resources: Array<Resource>;
  threshold: FormThreshold;
  topBottomSettings: TopBottomSettings;
  valueFormat: 'raw' | 'human';
}

const TopBottom = ({
  metrics,
  refreshInterval,
  topBottomSettings,
  globalRefreshInterval,
  refreshIntervalCustom,
  resources,
  valueFormat,
  threshold,
  refreshCount,
  isFromPreview,
  id,
  dashboardId,
  playlistHash,
  widgetPrefixQuery,
  isInViewport
}: TopBottomProps): ReactElement => {
  const { classes } = useTopBottomStyles({});
  const containerRef = useRef<HTMLDivElement>(null);
  const labelRef = useRef<HTMLParagraphElement>(null);

  const areResourcesOk = areResourcesFullfilled(resources);
  const singleBarCurrentWidth = useSingleBarCurrentWidth({
    containerRef,
    labelRef
  });
  const { isLoading, metricsTop, isMetricEmpty } = useTopBottom({
    dashboardId,
    globalRefreshInterval,
    id,
    isInViewport,
    metrics,
    playlistHash,
    refreshCount,
    refreshInterval,
    refreshIntervalCustom,
    resources,
    topBottomSettings,
    widgetPrefixQuery
  });

  if (!areResourcesOk || isMetricEmpty) {
    return <NoResources />;
  }

  if (isLoading && !metricsTop) {
    return (
      <div className={classes.loader}>
        <LoadingSkeleton height={50} width="100%" />
        <LoadingSkeleton height={50} width="100%" />
        <LoadingSkeleton height={50} width="100%" />
      </div>
    );
  }

  return (
    <div className={classes.topBottomContainer} ref={containerRef}>
      <div className={classes.labelContainer}>
        {(metricsTop?.resources || []).map((metricTop, index) => (
          <Label
            index={index}
            key={`label_${metricTop.parentName}_${metricTop.name}_${metricTop.id}`}
            metricTop={metricTop}
            ref={labelRef}
          />
        ))}
      </div>

      <MetricContainer singleBarCurrentWidth={singleBarCurrentWidth}>
        {(metricsTop?.resources || []).map((metricTop) => (
          <MetricTop
            displayAsRaw={equals('raw', valueFormat)}
            isFromPreview={isFromPreview}
            key={`${metricTop.parentName}_${metricTop.name}_${metricTop.id}`}
            metricTop={metricTop}
            showLabels={topBottomSettings.showLabels}
            thresholds={threshold}
            unit={metricsTop?.unit || ''}
          />
        ))}
      </MetricContainer>
    </div>
  );
};

export default TopBottom;
