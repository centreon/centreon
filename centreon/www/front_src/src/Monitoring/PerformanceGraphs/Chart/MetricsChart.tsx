import { Alert, AlertTitle } from '@mui/material';

import { LineChart, type LineChartData } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import dayjs from 'dayjs';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  applyDisplay,
  getBarPadding,
  getBarsPerStep
} from '../Display/display';
import type { GraphDisplay } from '../Display/models';
import SeriesStyleMenu from '../Display/SeriesStyleMenu';
import type { PerformanceData } from '../models';
import {
  labelChartUnavailable,
  labelCritical,
  labelRetry,
  labelWarning
} from '../translatedLabels';
import ChartScope from './ChartScope';
import { getThresholds } from './toLineChartData';
import useWidth from './useWidth';

/** A range the user picked on the chart, by dragging over it or clicking a side zone. */
export interface ChartInterval {
  end: Date;
  start: Date;
}

interface Props {
  /**
   * Whether a right-click in the legend opens SeriesStyleMenu, which edits the display of the page: only for a chart
   * drawn with that display.
   */
  canStyleSeries?: boolean;
  /** The series converted for LineChart; the display styles are applied here. */
  chartData?: LineChartData;
  /** The raw series, for the thresholds and the sampling step. */
  data?: PerformanceData;
  display: GraphDisplay;
  end: string;
  /** Why the chart could not be drawn: shown in its place. */
  error?: string;
  /** Whether the zones on both sides of the chart shift the period; only with `onIntervalChange`. */
  hasTimeShiftZones?: boolean;
  isLoading: boolean;
  /**
   * Dragging over the chart zooms, the side zones shift the period: both call this. Without it, neither is enabled.
   */
  onIntervalChange?: (interval: ChartInterval) => void;
  /** Asks for the series again: with it, the error shown in place of the chart has a "Retry" button. */
  onRetry?: () => void;
  showThresholds: boolean;
  start: string;
}

/**
 * Draws series with the LineChart of Resource Status and dashboards, filling the height of its parent, with min, max
 * and average per curve in the legend, or the error in place of the chart. Applies the display (curve types and
 * shapes), keeps bars thin, and opens SeriesStyleMenu on a right-click in the legend when `canStyleSeries`. Without
 * `onIntervalChange`, as in the trends view, the chart cannot be zoomed or shifted.
 */
const MetricsChart = ({
  canStyleSeries = false,
  chartData,
  data,
  display,
  start,
  end,
  error,
  hasTimeShiftZones = true,
  isLoading,
  showThresholds,
  onIntervalChange,
  onRetry
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const [seriesMenu, setSeriesMenu] = useState<{
    metricId: number;
    position: { left: number; top: number };
  } | null>(null);

  const { ref, width } = useWidth();

  const displayed = useMemo(
    () => (chartData ? applyDisplay(chartData, display) : undefined),
    [chartData, display]
  );
  // by default LineChart fills 80% of each time step with its bars: over few steps they would be wide blocks
  const barPadding = getBarPadding({
    barsPerStep: getBarsPerStep(
      display,
      (chartData?.metrics ?? []).map(({ metric_id }) => metric_id)
    ),
    chartWidth: width,
    points: chartData?.times.length ?? 0
  });
  // A sampled point is placed at the start of its interval, which for the first one may fall before the period: the
  // axis starts there so that the first bar or point is not cut off.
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
  // LineChart enables zoom and time shift zones when they are undefined: disable them explicitly
  const interaction = onIntervalChange
    ? { enable: true, getInterval: onIntervalChange }
    : { enable: false };
  const timeShiftZones = hasTimeShiftZones ? interaction : { enable: false };

  if (error && !isLoading) {
    return (
      <div className="flex h-full items-center justify-center p-6">
        <Alert
          action={
            onRetry && (
              <Button onClick={onRetry} size="small" variant="ghost">
                {t(labelRetry)}
              </Button>
            )
          }
          className="max-w-[640px]"
          severity="error"
        >
          <AlertTitle>{t(labelChartUnavailable)}</AlertTitle>
          {error}
        </Alert>
      </div>
    );
  }

  return (
    // measured to work out the bar padding
    <div className="h-full w-full" ref={ref}>
      <ChartScope>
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
            // the position comes in page coordinates, the menu is anchored in viewport ones
            secondaryClick: canStyleSeries
              ? ({ metricId, position: [left, top] }): void =>
                  setSeriesMenu({
                    metricId: Number(metricId),
                    position: {
                      left: left - window.scrollX,
                      top: top - window.scrollY
                    }
                  })
              : undefined,
            showCalculations: { avg: true, max: true, min: true }
          }}
          lineStyle={
            displayed?.lineStyle ?? { curve: 'natural', lineWidth: 1.5 }
          }
          loading={isLoading}
          start={chartStart}
          thresholds={thresholds}
          thresholdUnit={chartData?.metrics[0]?.unit}
          timeShiftZones={timeShiftZones}
          tooltip={{ mode: 'all', sortOrder: 'name' }}
          zoomPreview={interaction}
        />
      </ChartScope>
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
