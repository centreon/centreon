import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { unescaped } from '../../unescaped';
import { getDestinations, toDestination } from '../attachments';
import type { PollerPerformance } from '../models';
import PollersTable from '../Overview/PollersTable';
import { labelPollers, labelPollersSendingTo } from '../translatedLabels';
import SidePanel from './SidePanel';

interface Props {
  close: () => void;
  // where they send to
  destination: string;
  performance: PollerPerformance;
  resize: (width: number) => void;
  selectPoller: (id: number) => void;
  width: number;
}

// The pollers a card of the map stands for.
const GroupPanel = ({
  close,
  destination,
  performance,
  resize,
  selectPoller,
  width
}: Props): ReactElement => {
  const { t } = useTranslation();
  const destinations = getDestinations(performance);
  const name = destination
    .split(',')
    .flatMap(
      (part) =>
        performance.pollers.find(({ id }) => String(id) === part)?.name ??
        performance.nodes.find(({ id }) => id === part)?.name ??
        []
    )
    .join(', ');
  const pollers = performance.pollers.filter(
    ({ id, isLocal }) =>
      !isLocal && toDestination(destinations.get(id)) === destination
  );
  const title = name
    ? t(labelPollersSendingTo, { ...unescaped, name })
    : t(labelPollers);

  return (
    <SidePanel
      close={close}
      contentId={destination}
      header={
        <Typography className="pl-3" component="h2" variant="h5">
          {title}
        </Typography>
      }
      label={title}
      resize={resize}
      width={width}
    >
      <PollersTable
        // from the first page, and without a search
        key={destination}
        performance={performance}
        pollers={pollers}
        selectedPollerId={null}
        selectPoller={selectPoller}
      />
    </SidePanel>
  );
};

export default GroupPanel;
