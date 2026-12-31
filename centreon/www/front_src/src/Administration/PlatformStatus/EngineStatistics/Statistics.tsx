import { type Interval, LoadingSkeleton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../components/LoadFailure';
import Message from '../components/Message';
import EngineChartCard from './Charts/EngineChartCard';
import type { useEngineStatistics } from './hooks/useEngineStatistics';
import type { Period } from './models';
import Summary from './Summary/Summary';
import {
  labelNoMeasure,
  labelNoMeasureOverPeriod,
  labelPollerNotFound,
  labelStatisticsLoadFailed
} from './translatedLabels';

interface Props extends ReturnType<typeof useEngineStatistics> {
  period: Period;
  zoom: (interval: Interval) => void;
}

// The charts of the engine once loaded; while they load, or why they do not
// show.
const Statistics = ({
  data,
  hasFailed,
  isFetching,
  isNotFound,
  period,
  refetch,
  zoom
}: Props): ReactElement => {
  const { t } = useTranslation();

  if (isNotFound) {
    return <Message isAlert message={t(labelPollerNotFound)} />;
  }

  if (hasFailed) {
    return <LoadFailure message={labelStatisticsLoadFailed} retry={refetch} />;
  }

  if (data === undefined) {
    return <LoadingSkeleton className="rounded-lg" height={400} />;
  }

  if (data.charts.length === 0) {
    return <Message message={t(labelNoMeasure)} />;
  }

  const hasMeasure = data.charts.some(({ metrics }) =>
    metrics.some(({ values }) => values.some((value) => value !== null))
  );
  if (!hasMeasure) {
    return <Message message={t(labelNoMeasureOverPeriod)} />;
  }

  return (
    <>
      <Summary statistics={data} />
      <div className="grid grid-cols-1 gap-4 @4xl:grid-cols-2">
        {data.charts.map((chart) => (
          <EngineChartCard
            chart={chart}
            isLoading={isFetching}
            key={chart.name}
            period={period}
            times={data.times}
            zoom={zoom}
          />
        ))}
      </div>
    </>
  );
};

export default Statistics;
