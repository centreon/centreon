import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { unescaped } from '../../unescaped';
import { getParents } from '../attachments';
import type { PollerPerformance } from '../models';
import PollersTable from '../Overview/PollersTable';
import { labelPollers, labelPollersSendingTo } from '../translatedLabels';
import SidePanel from './SidePanel';

interface Props {
  close: () => void;
  // the poller they send to, 0 when it is not known
  parentId: number;
  performance: PollerPerformance;
  resize: (width: number) => void;
  selectPoller: (id: number) => void;
  width: number;
}

// The pollers a card of the map stands for.
const GroupPanel = ({
  close,
  parentId,
  performance,
  resize,
  selectPoller,
  width
}: Props): ReactElement => {
  const { t } = useTranslation();
  const parents = getParents(performance);
  const parent = performance.pollers.find(({ id }) => id === parentId);
  const pollers = performance.pollers.filter(
    ({ id, isLocal }) => !isLocal && (parents.get(id) ?? 0) === parentId
  );
  const title = parent
    ? t(labelPollersSendingTo, { ...unescaped, name: parent.name })
    : t(labelPollers);

  return (
    <SidePanel
      close={close}
      contentId={parentId}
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
        key={parentId}
        performance={performance}
        pollers={pollers}
        selectedPollerId={null}
        selectPoller={selectPoller}
      />
    </SidePanel>
  );
};

export default GroupPanel;
