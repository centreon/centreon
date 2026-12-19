import AdminPanelSettingsOutlinedIcon from '@mui/icons-material/AdminPanelSettingsOutlined';
import PersonOutlineIcon from '@mui/icons-material/PersonOutline';
import { Chip, Link } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import {
  labelAdministrator,
  labelDisabled,
  labelUser
} from '../translatedLabels';
import { toSession } from './toSession';

// The legacy form of the contact, opened read only.
export const getContactUrl = ({ userId }: { userId: number }): string =>
  `/main.php?p=60301&o=w&contact_id=${userId}`;

// Whether the user is an administrator, their name linking to their form, and
// whether they are disabled: a disabled user keeps the sessions opened before.
const UserCell = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { user } = toSession(row);
  const Icon = user.isAdmin
    ? AdminPanelSettingsOutlinedIcon
    : PersonOutlineIcon;

  return (
    <span className="flex items-center gap-1">
      <Icon
        fontSize="small"
        titleAccess={t(user.isAdmin ? labelAdministrator : labelUser)}
      />
      <Link
        component={RouterLink}
        to={getContactUrl({ userId: user.id })}
        underline="hover"
      >
        {user.name}
      </Link>
      {!user.isEnabled && (
        <Chip label={t(labelDisabled)} size="small" variant="outlined" />
      )}
    </span>
  );
};

export default UserCell;
