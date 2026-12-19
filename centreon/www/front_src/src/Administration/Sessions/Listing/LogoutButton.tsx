import LogoutIcon from '@mui/icons-material/Logout';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useLogoutUser } from '../hooks/useLogoutUser';
import {
  labelCannotLogOutYourself,
  labelDisconnectUser
} from '../translatedLabels';
import { toSession } from './toSession';

// Ends every session of the user at once, without confirmation, as the legacy
// page did.
const LogoutButton = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { id: viewerId } = useAtomValue(userAtom);
  const { isMutating, logoutUser } = useLogoutUser();
  const { actions, user } = toSession(row);
  // the API refuses it too: it would end the session of this very page
  const isOwnSession = user.id === viewerId;

  return (
    <IconButton
      ariaLabel={t(labelDisconnectUser)}
      disabled={isMutating || !actions?.logOut}
      onClick={() => {
        logoutUser(user.id);
      }}
      size="small"
      title={t(isOwnSession ? labelCannotLogOutYourself : labelDisconnectUser)}
    >
      <LogoutIcon fontSize="small" />
    </IconButton>
  );
};

export default LogoutButton;
