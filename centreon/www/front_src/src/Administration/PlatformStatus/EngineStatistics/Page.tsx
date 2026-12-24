import { type Interval, TimePeriods } from '@centreon/ui';

import { type ReactElement, useCallback, useState } from 'react';

import StatusPage from '../components/StatusPage';
import { useSelectedPoller } from '../hooks/useSelectedPoller';
import { engineStatisticsPollersEndpoint } from './api/endpoints';
import { useEngineStatistics } from './hooks/useEngineStatistics';
import { usePeriod } from './hooks/usePeriod';
import { extraPeriods } from './periods';
import Statistics from './Statistics';
import {
  labelEngineStatistics,
  labelPageDescription
} from './translatedLabels';

const Page = (): ReactElement => {
  const selection = useSelectedPoller(engineStatisticsPollersEndpoint);
  const { moveToNow, period, select } = usePeriod();
  const [zoomed, setZoomed] = useState<Interval>();
  const statistics = useEngineStatistics({ period, pollerId: selection.id });
  const { data, isFetching, refetch } = statistics;

  const zoom = useCallback((interval: Interval) => setZoomed(interval), []);

  const refresh = (): void => {
    // the new period loads by itself
    if (!moveToNow()) {
      refetch();
    }
  };

  return (
    <StatusPage
      description={labelPageDescription}
      isFetching={isFetching}
      loadedPoller={data ? { id: data.pollerId, name: data.pollerName } : null}
      period={
        <TimePeriods
          adjustTimePeriodData={zoomed}
          extraTimePeriods={extraPeriods}
          getParameters={select}
        />
      }
      pollersEndpoint={engineStatisticsPollersEndpoint}
      refresh={refresh}
      selection={selection}
      title={labelEngineStatistics}
    >
      <Statistics {...statistics} period={period} zoom={zoom} />
    </StatusPage>
  );
};

export default Page;
