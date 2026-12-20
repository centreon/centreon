import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import dayjs from 'dayjs';
import { type ReactElement, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import MetricsChart from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import useDisplayedChartData from '../Chart/useDisplayedChartData';
import usePlotInsets from '../Chart/usePlotInsets';
import type { GraphDisplay } from '../Display/models';
import type { PerformanceMetric } from '../models';

interface Props {
  amount: number;
  display: GraphDisplay;
  isPageSelection: boolean;
  largeName: string;
  metrics: Array<PerformanceMetric>;
  onMissingMetrics?: (ids: Array<number>) => void;
  reportsMissingMetrics: boolean;
  unit: dayjs.ManipulateType;
}

/** One period of the trends view: its own request, chart and status bars, read-only (no zoom, no time shift). */
const TrendChart = ({
  amount,
  unit,
  display,
  isPageSelection,
  largeName,
  metrics,
  onMissingMetrics,
  reportsMissingMetrics
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();

  // Resolved once, when the view opens: the four charts end at the same moment and do not move as time passes.
  const { start, end } = useMemo(() => {
    const now = dayjs();

    return {
      end: now.toISOString(),
      start: now.subtract(amount, unit).toISOString()
    };
  }, [amount, unit]);

  const metricIds = useMemo(() => metrics.map(({ id }) => id), [metrics]);
  const [chartElement, setChartElement] = useState<HTMLDivElement | null>(null);
  const plotInsets = usePlotInsets(chartElement);
  const { chartData, data, error, isLoading, refetch } = useDisplayedChartData({
    display,
    end,
    metricIds,
    onMissingMetrics,
    reportsMissingMetrics,
    start
  });

  return (
    <section aria-label={t(largeName)} className="flex flex-col gap-2">
      <div className="flex items-baseline gap-3">
        <Typography component="h3" variant="subtitle1">
          {t(largeName)}
        </Typography>
        <Typography color="text.secondary" variant="body2">
          {`${format({ date: start, formatString: 'lll' })} – ${format({ date: end, formatString: 'lll' })}`}
        </Typography>
      </div>
      <div className="h-[340px]" ref={setChartElement}>
        <MetricsChart
          canStyleSeries={isPageSelection}
          chartData={chartData}
          data={data}
          display={display}
          end={end}
          error={error}
          isLoading={isLoading}
          onRetry={refetch}
          showThresholds={display.showThresholds}
          start={start}
        />
      </div>
      <StatusBars
        end={end}
        metrics={metrics}
        plotInsets={plotInsets}
        start={start}
      />
    </section>
  );
};

export default TrendChart;
