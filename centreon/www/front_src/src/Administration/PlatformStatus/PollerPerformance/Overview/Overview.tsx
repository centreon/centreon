import type { ReactElement } from 'react';

import type { PanelTab } from '../hooks/usePollerOfUrl';
import BrokerMap from '../Map/BrokerMap';
import type { PollerPerformance } from '../models';
import PollersTable from './PollersTable';
import Summary from './Summary';

interface Props {
  performance: PollerPerformance;
  selectPoller: (id: number, tab?: PanelTab) => void;
  selectedPollerId: number | null;
}

// The whole platform: its health, where the data goes, and each poller.
const Overview = ({
  performance,
  selectPoller,
  selectedPollerId
}: Props): ReactElement => (
  <>
    <Summary performance={performance} />
    <BrokerMap
      links={performance.links}
      nodes={performance.nodes}
      pollers={performance.pollers}
      selectedPollerId={selectedPollerId}
      selectPoller={selectPoller}
    />
    <PollersTable
      performance={performance}
      selectedPollerId={selectedPollerId}
      selectPoller={selectPoller}
    />
  </>
);

export default Overview;
