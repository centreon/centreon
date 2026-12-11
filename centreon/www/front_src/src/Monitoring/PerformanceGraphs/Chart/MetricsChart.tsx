import { Alert, AlertTitle } from '@mui/material';

import { LineChart, type LineChartData } from '@centreon/ui';

import dayjs from 'dayjs';
import { useAtomValue } from 'jotai';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { displayAtom } from '../atoms';
import {
  applyDisplay,
  getBarPadding,
  getBarsPerStep
} from '../Display/display';
import SeriesStyleMenu from '../Display/SeriesStyleMenu';
import type { PerformanceData } from '../models';
import {
  labelChartUnavailable,
  labelCritical,
  labelWarning
} from '../translatedLabels';
import { getThresholds } from './toLineChartData';
import useWidth from './useWidth';

export interface ChartInterval {
  end: Date;
  start: Date;
}

interface Props {
  chartData?: LineChartData;
  data?: PerformanceData;
  end: string;
  /** Why the chart could not be drawn: shown in its place. */
  error?: string;
  isLoading: boolean;
  /** Dragging over the chart zooms, the side zones shift the period: both call this. */
  onIntervalChange?: (interval: ChartInterval) => void;
  showThresholds: boolean;
  start: string;
}

/**
 * The selected metrics drawn by the LineChart of Resource Status and
 * dashboards, filling the height of its parent, with min, max and average per
 * curve in the legend.
 */
const MetricsChart = ({
  chartData,
  data,
  start,
  end,
  error,
  isLoading,
  showThresholds,
  onIntervalChange
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const display = useAtomValue(displayAtom);
  const [seriesMenu, setSeriesMenu] = useState<{
    metricId: number;
    position: { left: number; top: number };
  } | null>(null);

  const { ref, width } = useWidth();

  const displayed = useMemo(
    () => (chartData ? applyDisplay(chartData, display) : undefined),
    [chartData, display]
  );
  const barPadding = getBarPadding({
    barsPerStep: getBarsPerStep(
      display,
      (chartData?.metrics ?? []).map(({ metric_id }) => metric_id)
    ),
    chartWidth: width,
    points: chartData?.times.length ?? 0
  });
  // Sampled points stand for the interval they start: the first one may start before the period.
  const firstTime = data?.step ? data.times[0] : undefined;
  const chartStart =
    firstTime && dayjs(firstTime).isBefore(start) ? firstTime : start;
  const seriesLegend = chartData?.metrics.find(
    ({ metric_id }) => metric_id === seriesMenu?.metricId
  )?.legend;

  const thresholds = useMemo(
    () =>
      showThresholds && data
        ? getThresholds(data, {
            critical: t(labelCritical),
            warning: t(labelWarning)
          })
        : undefined,
    [data, showThresholds, t]
  );
  const interaction = onIntervalChange
    ? { enable: true, getInterval: onIntervalChange }
    : undefined;

  if (error && !isLoading) {
    return (
      <div className="flex h-full items-center justify-center p-6">
        <Alert className="max-w-[640px]" severity="error">
          <AlertTitle>{t(labelChartUnavailable)}</AlertTitle>
          {error}
        </Alert>
      </div>
    );
  }

  return (
    // measured to keep the bars thin, whatever their number
    <div className="h-full w-full" ref={ref}>
      <LineChart
        barPadding={barPadding}
        barStyle={displayed?.barStyle}
        data={displayed?.data}
        end={end}
        height={null}
        legend={{
          display: true,
          mode: 'grid',
          placement: 'bottom',
          secondaryClick: ({ metricId, position: [left, top] }): void =>
            setSeriesMenu({
              metricId: Number(metricId),
              position: {
                left: left - window.scrollX,
                top: top - window.scrollY
              }
            }),
          showCalculations: { avg: true, max: true, min: true }
        }}
        lineStyle={displayed?.lineStyle ?? { curve: 'natural', lineWidth: 1.5 }}
        loading={isLoading}
        start={chartStart}
        thresholds={thresholds}
        thresholdUnit={chartData?.metrics[0]?.unit}
        timeShiftZones={interaction}
        tooltip={{ mode: 'all', sortOrder: 'name' }}
        zoomPreview={interaction}
      />
      {seriesMenu && (
        <SeriesStyleMenu
          legend={seriesLegend ?? ''}
          metricId={seriesMenu.metricId}
          onClose={(): void => setSeriesMenu(null)}
          position={seriesMenu.position}
        />
      )}
    </div>
  );
};

export default MetricsChart;
