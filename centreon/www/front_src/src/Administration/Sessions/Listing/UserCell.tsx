import AdminPanelSettingsOutlinedIcon from '@mui/icons-material/AdminPanelSettingsOutlined';
import PersonOutlineIcon from '@mui/icons-material/PersonOutline';
import { Chip, Link } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import {
  labelAdministrator,
  labelDisabled,
  labelUser
} from '../translatedLabels';
import { toSession } from './toSession';
import { contactsPage, getContactUrl } from './utils';

// Whether the user is an administrator, their name linking to their contact
// form when the viewer may open it, and whether they are disabled.
const UserCell = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { user } = toSession(row);
  // a link the menu access rights would refuse is plain text
  const mayOpenContact = useIsPageAllowed(contactsPage);
  const Icon = user.isAdmin
    ? AdminPanelSettingsOutlinedIcon
    : PersonOutlineIcon;

  return (
    <span className="flex items-center gap-1">
      <Icon
        fontSize="small"
        titleAccess={t(user.isAdmin ? labelAdministrator : labelUser)}
      />
      {mayOpenContact ? (
        <Link
          component={RouterLink}
          to={getContactUrl({ userId: user.id })}
          underline="hover"
        >
          {user.name}
        </Link>
      ) : (
        <span>{user.name}</span>
      )}
      {!user.isEnabled && (
        <Chip label={t(labelDisabled)} size="small" variant="outlined" />
      )}
    </span>
  );
};

export default UserCell;
