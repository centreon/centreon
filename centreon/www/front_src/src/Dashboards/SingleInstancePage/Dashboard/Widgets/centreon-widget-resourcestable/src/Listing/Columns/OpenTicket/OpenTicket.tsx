// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useTheme } from '@mui/material';

import { ComponentColumnProps, IconButton } from '@centreon/ui';

import { useAtomValue, useSetAtom } from 'jotai';
import { and, equals, or } from 'ramda';
import { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  openTicketContextAtom,
  resourcesToOpenTicketAtom
} from '../../../atom';
import {
  labelOpenTicketForHost,
  labelOpenTicketForService
} from '../../translatedLabels';
import { useOpenTicketStyles } from '../Columns.styles';
import IconCreateTicket from '../Icons/CreateTicket';
import TooltipContent from '../Tooltip/Tooltip';

const OpenTicket = ({ row }: ComponentColumnProps): ReactElement => {
  const { classes } = useOpenTicketStyles();
  const { t } = useTranslation();
  const { palette } = useTheme();

  const setResourcesToOpenTicket = useSetAtom(resourcesToOpenTicketAtom);
  const { enableHostTicketCreation, enableServiceTicketCreation } =
    useAtomValue(openTicketContextAtom);

  const { type } = row;
  const isHost = equals(type, 'host');
  const isService = equals(type, 'service');
  const displayCreateServiceTicketButton = and(
    enableServiceTicketCreation,
    isService
  );
  const displayCreateHostTicketButton = and(
    enableHostTicketCreation,
    or(isHost, isService)
  );

  // A host row has no parent: the host is the row itself
  const hostID = isHost ? row?.id : row?.parent?.id;

  const createServiceTicket = (): void => {
    setResourcesToOpenTicket([{ hostID, serviceID: row?.id }]);
  };

  const createHostTicket = (): void => {
    setResourcesToOpenTicket([{ hostID }]);
  };

  const ticket = row?.extra?.open_tickets?.tickets;
  const parentTicket = row?.parent?.extra?.open_tickets?.tickets;

  const hasTicket = !!ticket?.id;
  const didHostHasTicket = !!parentTicket?.id || (isHost && hasTicket);

  return (
    <div className={classes.actions}>
      {displayCreateServiceTicketButton && (
        <IconButton
          ariaLabel={t(labelOpenTicketForService)}
          color="primary"
          data-testid={labelOpenTicketForService}
          disabled={hasTicket}
          onClick={createServiceTicket}
          size="large"
          title={
            <TooltipContent
              {...ticket}
              hasNoTicket={hasTicket}
              isHost={false}
            />
          }
          tooltipClassName={hasTicket ? classes.tooltip : undefined}
        >
          <IconCreateTicket
            color={hasTicket ? palette.success.main : palette.primary.main}
            type="S"
          />
        </IconButton>
      )}
      {displayCreateHostTicketButton && (
        <IconButton
          ariaLabel={t(labelOpenTicketForHost)}
          color="primary"
          data-testid={labelOpenTicketForHost}
          disabled={didHostHasTicket}
          onClick={createHostTicket}
          size="large"
          title={
            <TooltipContent
              {...(isHost ? ticket : parentTicket)}
              hasNoTicket={didHostHasTicket}
              isHost={true}
            />
          }
          tooltipClassName={didHostHasTicket ? classes.tooltip : undefined}
        >
          <IconCreateTicket
            color={
              didHostHasTicket ? palette.success.main : palette.primary.main
            }
            type="H"
          />
        </IconButton>
      )}
    </div>
  );
};

export default OpenTicket;
