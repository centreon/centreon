import LogoutIcon from '@mui/icons-material/Logout';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { logoutUserAtom } from '../atoms';
import { useIsBusy } from '../hooks/useIsBusy';
import { SessionActionRefusal } from '../models';
import {
  labelAdministratorSessionsProtected,
  labelCannotLogOutYourself,
  labelDisconnectUser
} from '../translatedLabels';
import { toSession } from './toSession';

const refusalLabels: Partial<Record<SessionActionRefusal, string>> = {
  [SessionActionRefusal.AdministratorSessions]:
    labelAdministratorSessionsProtected,
  [SessionActionRefusal.OwnSessions]: labelCannotLogOutYourself
};

// Asks for confirmation before every session of the user ends.
const LogoutButton = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const isBusy = useIsBusy();
  const askConfirmation = useSetAtom(logoutUserAtom);
  const { actions, user } = toSession(row);

  // Tell why the action is disabled: the user is the viewer, or an
  // administrator whom only an administrator may act on. The API tells which.
  const getTitle = (): string => {
    const refusal = actions?.logOutRefusal;

    return (refusal && refusalLabels[refusal]) || labelDisconnectUser;
  };

  return (
    <IconButton
      ariaLabel={t(labelDisconnectUser)}
      disabled={isBusy || !actions?.logOut}
      onClick={() => askConfirmation(user)}
      size="small"
      title={t(getTitle())}
    >
      <LogoutIcon fontSize="small" />
    </IconButton>
  );
};

export default LogoutButton;
