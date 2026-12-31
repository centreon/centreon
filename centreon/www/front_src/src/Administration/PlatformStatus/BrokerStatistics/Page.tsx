import type { ReactElement } from 'react';

import StatusPage from '../components/StatusPage';
import { useSelectedPoller } from '../hooks/useSelectedPoller';
import { brokerStatisticsPollersEndpoint } from './api/endpoints';
import { useBrokerStatistics } from './hooks/useBrokerStatistics';
import Statistics from './Statistics';
import {
  labelBrokerStatistics,
  labelPageDescription
} from './translatedLabels';

const Page = (): ReactElement => {
  const selection = useSelectedPoller(brokerStatisticsPollersEndpoint);
  const statistics = useBrokerStatistics(selection.id);
  const { data, isFetching, refetch } = statistics;

  return (
    <StatusPage
      current="broker"
      description={labelPageDescription}
      isFetching={isFetching}
      loadedPoller={data ? { id: data.pollerId, name: data.pollerName } : null}
      pollersEndpoint={brokerStatisticsPollersEndpoint}
      refresh={refetch}
      selection={selection}
      title={labelBrokerStatistics}
    >
      <Statistics {...statistics} />
    </StatusPage>
  );
};

export default Page;
