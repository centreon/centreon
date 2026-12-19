import LogoutIcon from '@mui/icons-material/Logout';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useLogoutUser } from '../hooks/useLogoutUser';
import { labelDisconnectUser } from '../translatedLabels';
import { toSession } from './toSession';

// Ends every session of the user at once, without confirmation, as the legacy
// page did.
const LogoutButton = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { isMutating, logoutUser } = useLogoutUser();
  const { user } = toSession(row);

  return (
    <IconButton
      ariaLabel={t(labelDisconnectUser)}
      disabled={isMutating}
      onClick={() => {
        logoutUser(user.id);
      }}
      size="small"
      title={t(labelDisconnectUser)}
    >
      <LogoutIcon fontSize="small" />
    </IconButton>
  );
};

export default LogoutButton;
