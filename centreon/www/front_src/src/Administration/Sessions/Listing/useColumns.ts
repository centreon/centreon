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

// The legacy page's columns. The last three, and their actions, are an
// administrator's only: the API refuses the actions to anybody else.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();
  const { isAdmin } = useAtomValue(userAtom);

  const columns: Array<Column> = [
    {
      Component: UserCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'user',
      label: t(labelUsers),
      type: ColumnType.component
    },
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
    },
    {
      Component: LastRequestCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'last_request',
      label: t(labelLastRequest),
      type: ColumnType.component
    }
  ];

  if (!isAdmin) {
    return columns;
  }

  return [
    ...columns,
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
};
