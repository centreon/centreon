import { type Column, ColumnType } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import {
  labelIpAddress,
  labelLastLdapSync,
  labelLastRequest,
  labelLogoutUser,
  labelPosition,
  labelRefreshLdap,
  labelUsers
} from '../translatedLabels';
import LastLdapSyncCell from './LastLdapSyncCell';
import LastRequestCell from './LastRequestCell';
import LogoutButton from './LogoutButton';
import PositionCell from './PositionCell';
import RefreshLdapButton from './RefreshLdapButton';
import { toSession } from './toSession';
import UserCell from './UserCell';

interface Props {
  // Whether the user browsing the page may take any action.
  mayAct: boolean;
}

// The API withholds the address and the position from a viewer who is not an
// administrator, and sends the LDAP details and the actions only to a viewer
// who may act: the columns it leaves empty for this viewer are not shown.
export const useColumns = ({ mayAct }: Props): Array<Column> => {
  const { t } = useTranslation();
  const { isAdmin } = useAtomValue(userAtom);

  const connectionColumns: Array<Column> = [
    {
      getFormattedString: (row) => toSession(row).ipAddress ?? '',
      id: 'ip_address',
      label: t(labelIpAddress),
      type: ColumnType.string
    },
    {
      Component: PositionCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'position',
      label: t(labelPosition),
      type: ColumnType.component
    }
  ];

  const actionColumns: Array<Column> = [
    {
      Component: LastLdapSyncCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'last_ldap_sync',
      label: t(labelLastLdapSync),
      type: ColumnType.component
    },
    {
      Component: RefreshLdapButton,
      clickable: true,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'refresh_ldap',
      label: t(labelRefreshLdap),
      type: ColumnType.component
    },
    {
      Component: LogoutButton,
      clickable: true,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'logout',
      label: t(labelLogoutUser),
      type: ColumnType.component
    }
  ];

  return [
    {
      Component: UserCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'user',
      label: t(labelUsers),
      type: ColumnType.component
    },
    ...(isAdmin ? connectionColumns : []),
    {
      Component: LastRequestCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'last_request',
      label: t(labelLastRequest),
      type: ColumnType.component
    },
    ...(mayAct ? actionColumns : [])
  ];
};
