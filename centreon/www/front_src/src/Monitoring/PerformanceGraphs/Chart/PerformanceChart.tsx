import { Alert, Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import dayjs from 'dayjs';
import { useAtomValue, useSetAtom } from 'jotai';
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  displayAtom,
  metricColorsAtom,
  selectedMetricsAtom,
  showThresholdsAtom
} from '../atoms';
import { getMetricsWithoutData } from '../Display/mergeSampledData';
import type { SamplingInterval } from '../Display/models';
import { aggregationLabels, intervalLabels } from '../Display/options';
import { largeChartThreshold, toHostLabel } from '../models';
import {
  labelBarsSampling,
  labelLargeChart,
  labelLinesSampling,
  labelMetaServices,
  labelMetricsWithoutData,
  labelPerformanceGraph,
  labelPerInterval,
  labelSelectMetricsDescription,
  labelSelectMetricsTitle
} from '../translatedLabels';
import ChartActions from './ChartActions';
import MetricsChart, { type ChartInterval } from './MetricsChart';
import StatusBars from './StatusBars';
import useChartTitle from './useChartTitle';
import useDisplayedChartData from './useDisplayedChartData';
import usePlotInsets from './usePlotInsets';

export type { ChartInterval };

interface Props {
  end: string;
  onIntervalChange: (interval: ChartInterval) => void;
  start: string;
}

/** Shown instead of the chart until a metric is selected, to say how to start. */
const EmptyState = (): JSX.Element => {
  const { t } = useTranslation();

  return (
    <div className="mx-auto flex h-full max-w-[560px] flex-col items-center justify-center gap-3 text-center">
      <Typography component="h2" variant="h5">
        {t(labelSelectMetricsTitle)}
      </Typography>
      <Typography color="text.secondary" variant="body1">
        {t(labelSelectMetricsDescription)}
      </Typography>
    </div>
  );
};

/**
 * The main chart of the page: the selected metrics over the page period, with its title, the period and sampling in
 * use, the toolbar, notices (metrics without data, too many curves) and the status bars of their services. Publishes
 * the colour of each curve to metricColorsAtom for the picker swatches.
 */
const PerformanceChart = ({
  start,
  end,
  onIntervalChange
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const showThresholds = useAtomValue(showThresholdsAtom);
  const setMetricColors = useSetAtom(metricColorsAtom);

  const metricIds = useMemo(
    () => selectedMetrics.map(({ id }) => id),
    [selectedMetrics]
  );
  const display = useAtomValue(displayAtom);
  const {
    chartData,
    data,
    error,
    isLoading,
    lineInterval,
    barInterval,
    hasLines,
    refetch
  } = useDisplayedChartData({ display, end, metricIds, start });
  const title = useChartTitle(data);
  const [chartElement, setChartElement] = useState<HTMLDivElement | null>(null);
  const plotInsets = usePlotInsets(chartElement);
  const metricsWithoutData = isLoading
    ? []
    : getMetricsWithoutData(selectedMetrics, data);
  const perInterval = (interval: SamplingInterval): string =>
    t(labelPerInterval, {
      aggregation: t(aggregationLabels[display.aggregation]),
      interval: t(intervalLabels[interval])
    });
  const samplingParts = [
    hasLines && lineInterval !== 'auto'
      ? barInterval
        ? t(labelLinesSampling, { sampling: perInterval(lineInterval) })
        : perInterval(lineInterval)
      : undefined,
    barInterval
      ? hasLines
        ? t(labelBarsSampling, { sampling: perInterval(barInterval) })
        : perInterval(barInterval)
      : undefined
  ].filter(Boolean);
  // Says how the points were summed up, since a sampled chart differs from the stored data; nothing for lines drawn
  // as stored. Lines and bars are each named when the chart has both.
  const samplingLabel = samplingParts.map((part) => ` · ${part}`).join('');

  useEffect(() => {
    setMetricColors(
      Object.fromEntries(
        (chartData?.metrics ?? []).map(({ metric_id, ds_data }) => [
          metric_id,
          ds_data.ds_color_line
        ])
      )
    );
  }, [chartData, setMetricColors]);

  if (metricIds.length === 0) {
    return <EmptyState />;
  }

  return (
    <section
      aria-label={title || t(labelPerformanceGraph)}
      className="flex h-full min-h-0 flex-col gap-3"
    >
      <header className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
        <div className="flex min-w-0 flex-col">
          <Typography component="h2" noWrap title={title} variant="h6">
            {title}
          </Typography>
          <Typography color="text.secondary" variant="body2">
            {`${format({ date: start, formatString: 'lll' })} – ${format({ date: end, formatString: 'lll' })}${samplingLabel}`}
          </Typography>
        </div>
        <ChartActions
          periodSeconds={dayjs(end).diff(start, 'second')}
          title={title}
        />
      </header>
      {metricsWithoutData.length > 0 && (
        <Alert severity="info">
          {t(labelMetricsWithoutData, {
            metrics: metricsWithoutData
              .map(
                ({ hostName, serviceName, name }) =>
                  `${toHostLabel(hostName, t(labelMetaServices))} · ${serviceName} · ${name}`
              )
              .join(', ')
          })}
        </Alert>
      )}
      {metricIds.length > largeChartThreshold && (
        <Alert severity="info">{t(labelLargeChart)}</Alert>
      )}
      <div className="min-h-[360px] flex-1" ref={setChartElement}>
        <MetricsChart
          canStyleSeries
          chartData={chartData}
          data={data}
          display={display}
          end={end}
          error={error}
          isLoading={isLoading}
          onIntervalChange={onIntervalChange}
          onRetry={refetch}
          showThresholds={showThresholds}
          start={start}
        />
      </div>
      <StatusBars
        end={end}
        metrics={selectedMetrics}
        plotInsets={plotInsets}
        start={start}
      />
    </section>
  );
};

export default PerformanceChart;
