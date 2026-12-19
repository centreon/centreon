import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Alert, Divider, Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import dayjs from 'dayjs';
import {
  Fragment,
  type ReactElement,
  type ReactNode,
  useEffect,
  useMemo,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';

import MetricsChart from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import useDisplayedChartData from '../Chart/useDisplayedChartData';
import useDroppedMetrics from '../Chart/useDroppedMetrics';
import usePlotInsets from '../Chart/usePlotInsets';
import type { GraphDisplay } from '../Display/models';
import type { PerformanceMetric } from '../models';
import { trendPeriods } from '../period';
import {
  labelBack,
  labelGraphMetricsGone,
  labelGraphMetricsLeftOut,
  labelTrends
} from '../translatedLabels';

interface TrendChartProps {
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
}: TrendChartProps): ReactElement => {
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

interface Props {
  /** Shown at the end of the header, such as the thresholds switch. */
  actions?: ReactNode;
  display: GraphDisplay;
  /**
   * Whether the metrics are the selection of the page: the metrics no longer available are then deselected and told,
   * and the curves can be styled from their legend. Otherwise they are left out of this view, with a notice.
   */
  isPageSelection: boolean;
  metrics: Array<PerformanceMetric>;
  /** "Back"; also called once `metrics` is empty, as when the page's selection is all deselected. */
  onBack: () => void;
  title: string;
}

/**
 * "Analyze trends": the metrics over four fixed periods, one under the other, to compare the short term with the
 * long term, drawn with the given display. The period the caller had is left untouched, for "Back" to return to it.
 */
const TrendsView = ({
  actions,
  display,
  isPageSelection,
  metrics,
  onBack,
  title
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { drop, hasDropped, metrics: kept } = useDroppedMetrics(metrics);
  // metrics left out here stay in `metrics`: the view says they are gone rather than going back
  const isEveryMetricGone = !isPageSelection && kept.length === 0;

  // the caller emptied `metrics`: back to where the view was opened from
  useEffect(() => {
    if (metrics.length === 0) {
      onBack();
    }
  }, [metrics.length, onBack]);

  return (
    <div className="flex h-full min-h-0 flex-col gap-4">
      <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div className="flex min-w-0 items-center gap-3">
          <Button
            icon={<ArrowBackIcon />}
            iconVariant="start"
            onClick={onBack}
            size="small"
            variant="ghost"
          >
            {t(labelBack)}
          </Button>
          <Typography component="h2" noWrap title={title} variant="h6">
            {`${t(labelTrends)} · ${title}`}
          </Typography>
        </div>
        {actions}
      </header>
      {hasDropped && !isEveryMetricGone && (
        <Alert className="py-0" severity="info">
          {t(labelGraphMetricsLeftOut)}
        </Alert>
      )}
      {isEveryMetricGone ? (
        <Typography
          className="flex flex-1 items-center justify-center"
          color="text.secondary"
          variant="body2"
        >
          {t(labelGraphMetricsGone)}
        </Typography>
      ) : (
        <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto pr-2">
          {trendPeriods.map((period, index) => (
            <Fragment key={period.largeName}>
              {index > 0 && <Divider />}
              <TrendChart
                {...period}
                display={display}
                isPageSelection={isPageSelection}
                metrics={kept}
                onMissingMetrics={isPageSelection ? undefined : drop}
                // the selection is deselected and told by one chart only, or the user would be told four times
                reportsMissingMetrics={isPageSelection && index === 0}
              />
            </Fragment>
          ))}
        </div>
      )}
    </div>
  );
};

export default TrendsView;
