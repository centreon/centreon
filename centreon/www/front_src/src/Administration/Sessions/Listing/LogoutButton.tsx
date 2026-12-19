import LogoutIcon from '@mui/icons-material/Logout';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { logoutUserAtom } from '../atoms';
import {
  labelCannotLogOutYourself,
  labelDisconnectUser
} from '../translatedLabels';
import { toSession } from './toSession';

// Asks for confirmation before every session of the user ends.
const LogoutButton = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { id: viewerId } = useAtomValue(userAtom);
  const askConfirmation = useSetAtom(logoutUserAtom);
  const { actions, user } = toSession(row);
  // the API refuses it too: it would end the session of this very page
  const isOwnSession = user.id === viewerId;

  return (
    <IconButton
      ariaLabel={t(labelDisconnectUser)}
      disabled={!actions?.logOut}
      onClick={() => askConfirmation(user)}
      size="small"
      title={t(isOwnSession ? labelCannotLogOutYourself : labelDisconnectUser)}
    >
      <LogoutIcon fontSize="small" />
    </IconButton>
  );
};

export default LogoutButton;
