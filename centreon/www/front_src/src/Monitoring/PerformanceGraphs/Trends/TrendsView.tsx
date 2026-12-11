import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Divider, Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import dayjs from 'dayjs';
import { useAtomValue, useSetAtom } from 'jotai';
import { Fragment, useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  isTrendsViewAtom,
  selectedMetricsAtom,
  showThresholdsAtom
} from '../atoms';
import { ThresholdsSwitch } from '../Chart/ChartActions';
import MetricsChart from '../Chart/MetricsChart';
import StatusBars from '../Chart/StatusBars';
import useChartTitle from '../Chart/useChartTitle';
import useDisplayedChartData from '../Chart/useDisplayedChartData';
import { trendPeriods } from '../period';
import { labelBack, labelTrends } from '../translatedLabels';

interface TrendChartProps {
  amount: number;
  largeName: string;
  metricIds: Array<number>;
  reportsMissingMetrics: boolean;
  unit: dayjs.ManipulateType;
}

const TrendChart = ({
  amount,
  unit,
  largeName,
  metricIds,
  reportsMissingMetrics
}: TrendChartProps): JSX.Element => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();
  const showThresholds = useAtomValue(showThresholdsAtom);

  // as of the moment the view opened: the four charts stay comparable
  const { start, end } = useMemo(() => {
    const now = dayjs();

    return {
      end: now.toISOString(),
      start: now.subtract(amount, unit).toISOString()
    };
  }, [amount, unit]);

  const { chartData, data, error, isLoading } = useDisplayedChartData({
    end,
    metricIds,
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
      <div className="h-[340px]">
        <MetricsChart
          chartData={chartData}
          data={data}
          end={end}
          error={error}
          isLoading={isLoading}
          showThresholds={showThresholds}
          start={start}
        />
      </div>
      <StatusBars end={end} start={start} />
    </section>
  );
};

/**
 * The chart on display over four periods, one under the other, to compare
 * the short term with the long term. "Back" returns to the chart and the
 * period it had.
 */
const TrendsView = (): JSX.Element => {
  const { t } = useTranslation();
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const setIsTrendsView = useSetAtom(isTrendsViewAtom);
  const metricIds = useMemo(
    () => selectedMetrics.map(({ id }) => id),
    [selectedMetrics]
  );
  const title = useChartTitle();

  // nothing left to compare: back to the chart and its empty state
  useEffect(() => {
    if (metricIds.length === 0) {
      setIsTrendsView(false);
    }
  }, [metricIds.length, setIsTrendsView]);

  return (
    <div className="flex h-full min-h-0 flex-col gap-4">
      <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div className="flex min-w-0 items-center gap-3">
          <Button
            icon={<ArrowBackIcon />}
            iconVariant="start"
            onClick={(): void => setIsTrendsView(false)}
            size="small"
            variant="ghost"
          >
            {t(labelBack)}
          </Button>
          <Typography component="h2" noWrap title={title} variant="h6">
            {`${t(labelTrends)} · ${title}`}
          </Typography>
        </div>
        <ThresholdsSwitch />
      </header>
      <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto pr-2">
        {trendPeriods.map((period, index) => (
          <Fragment key={period.largeName}>
            {index > 0 && <Divider />}
            <TrendChart
              {...period}
              metricIds={metricIds}
              // the four charts draw the same metrics: one tells those no longer available
              reportsMissingMetrics={index === 0}
            />
          </Fragment>
        ))}
      </div>
    </div>
  );
};

export default TrendsView;
