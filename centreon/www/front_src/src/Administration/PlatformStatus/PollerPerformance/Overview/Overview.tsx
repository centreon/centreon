import type { ReactElement } from 'react';

import BrokerMap from '../Map/BrokerMap';
import type { PollerPerformance } from '../models';
import PollersTable from './PollersTable';
import Summary from './Summary';

interface Props {
  performance: PollerPerformance;
  selectPoller: (id: number) => void;
}

// The whole platform: its health, where the data goes, and each poller.
const Overview = ({ performance, selectPoller }: Props): ReactElement => (
  <>
    <Summary performance={performance} />
    <BrokerMap
      links={performance.links}
      nodes={performance.nodes}
      pollers={performance.pollers}
      selectPoller={selectPoller}
    />
    <PollersTable performance={performance} selectPoller={selectPoller} />
  </>
);

export default Overview;
