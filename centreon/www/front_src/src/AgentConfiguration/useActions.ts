import { CodeOffTwoTone as CommandIcon } from '@mui/icons-material';

import { useSetAtom } from 'jotai';
import { equals, isNotNil, pick } from 'ramda';
import { useMemo } from 'react';

import type { Actions, ResourceRow } from '../Configuration/models';
import {
  askPollerLinkDeletionAtom,
  pollerToGenerateCommandAtom
} from './atoms';
import DeleteIcon from './Columns/DeleteIcon';
import {
  type AgentConfigurationListing,
  AgentType,
  type PollerRow
} from './models';
import { labelCommand, labelDelete } from './translatedLabels';
import { usePermissions } from './usePermissions';

// The listing nests the pollers of an agent under it: a row is either.
const isPoller = (row?: ResourceRow): boolean =>
  isNotNil(row?.internalListingParentId);

const getAgentOfPoller = (row: ResourceRow): AgentConfigurationListing =>
  (row as unknown as PollerRow).internalListingParentRow;

const getAgent = (row?: ResourceRow): AgentConfigurationListing =>
  row as unknown as AgentConfigurationListing;

const getPollerTestId =
  (action: string) =>
  (row: ResourceRow): string =>
    `agent-poller-${action}_${row.internalListingParentId}_${row.id}`;

export const useActions = (): Actions => {
  const { canManage } = usePermissions();

  const setPollerToGenerateCommand = useSetAtom(pollerToGenerateCommandAtom);
  const askPollerLinkDeletion = useSetAtom(askPollerLinkDeletionAtom);

  return useMemo(
    () => ({
      delete: (row) => !isPoller(row) && canManage(getAgent(row)?.pollers),
      edit: true,
      editable: (row) => canManage(getAgent(row).pollers),
      openable: (row) => canManage(getAgent(row).pollers),
      rowActions: [
        {
          dataTestId: getPollerTestId('command'),
          Icon: CommandIcon,
          isVisible: (row) =>
            isPoller(row) &&
            equals(getAgentOfPoller(row).type, AgentType.CMA) &&
            !!getAgentOfPoller(row).isAgentInitiated,
          label: labelCommand,
          onClick: (row) =>
            setPollerToGenerateCommand(
              pick(['id', 'name'], row as unknown as PollerRow)
            )
        },
        {
          dataTestId: getPollerTestId('delete'),
          Icon: DeleteIcon,
          isVisible: (row) =>
            isPoller(row) && canManage(getAgentOfPoller(row).pollers),
          label: labelDelete,
          onClick: (row) =>
            askPollerLinkDeletion({
              agent: pick(['id', 'name'], getAgentOfPoller(row)),
              poller: pick(['id', 'name'], row as unknown as PollerRow)
            })
        }
      ]
    }),
    [askPollerLinkDeletion, canManage, setPollerToGenerateCommand]
  );
};
