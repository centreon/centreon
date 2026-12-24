import type { ReactElement } from 'react';

import StatusPage from '../components/StatusPage';
import { useSelectedPoller } from '../hooks/useSelectedPoller';
import { engineStatisticsPollersEndpoint } from './api/endpoints';
import { useEngineStatistics } from './hooks/useEngineStatistics';
import PeriodPicker from './Period/PeriodPicker';
import { usePeriod } from './Period/usePeriod';
import Statistics from './Statistics';
import {
  labelEngineStatistics,
  labelPageDescription
} from './translatedLabels';

const Page = (): ReactElement => {
  const selection = useSelectedPoller(engineStatisticsPollersEndpoint);
  const { moveToNow, period, zoom, ...picker } = usePeriod();
  const statistics = useEngineStatistics({ period, pollerId: selection.id });
  const { data, isFetching, refetch } = statistics;

  const refresh = (): void => {
    // the new period loads by itself
    if (!moveToNow()) {
      refetch();
    }
  };

  return (
    <StatusPage
      current="engine"
      description={labelPageDescription}
      isFetching={isFetching}
      loadedPoller={data ? { id: data.pollerId, name: data.pollerName } : null}
      period={<PeriodPicker {...picker} />}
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
