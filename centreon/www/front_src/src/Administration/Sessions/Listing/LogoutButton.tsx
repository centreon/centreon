import LogoutIcon from '@mui/icons-material/Logout';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { logoutUserAtom } from '../atoms';
import { useIsBusy } from '../hooks/useIsBusy';
import {
  labelAdministratorSessionsProtected,
  labelCannotLogOutYourself,
  labelDisconnectUser
} from '../translatedLabels';
import { toSession } from './toSession';

// Asks for confirmation before every session of the user ends.
const LogoutButton = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { id: viewerId } = useAtomValue(userAtom);
  const isBusy = useIsBusy();
  const askConfirmation = useSetAtom(logoutUserAtom);
  const { actions, user } = toSession(row);

  // The API refuses what it does not offer: say why.
  const getTitle = (): string => {
    if (user.id === viewerId) {
      return labelCannotLogOutYourself;
    }

    return actions?.logOut
      ? labelDisconnectUser
      : labelAdministratorSessionsProtected;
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
