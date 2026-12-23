import { type Column, ColumnType, useLocaleDateTimeFormat } from '@centreon/ui';

import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import {
  labelActions,
  labelLastActivity,
  labelNoReloadPending,
  labelReloadPending,
  labelSessions,
  labelStatus,
  labelUser
} from '../translatedLabels';
import ReloadCell from './ReloadCell';
import { toConnectedUser } from './toConnectedUser';

interface Props {
  canReload: boolean;
}

export const useColumns = ({ canReload }: Props): Array<Column> => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();

  const columns: Array<Column> = [
    {
      getFormattedString: (row) => toConnectedUser(row).name,
      id: 'name',
      label: t(labelUser),
      type: ColumnType.string
    },
    {
      getFormattedString: (row) => `${toConnectedUser(row).sessionsCount}`,
      id: 'sessions_count',
      label: t(labelSessions),
      type: ColumnType.string
    },
    {
      getFormattedString: (row) => {
        const { lastActivity } = toConnectedUser(row);

        return (
          lastActivity && format({ date: lastActivity, formatString: 'LLL' })
        );
      },
      id: 'last_activity',
      label: t(labelLastActivity),
      type: ColumnType.string
    },
    {
      getFormattedString: (row) =>
        t(
          toConnectedUser(row).isReloadPending
            ? labelReloadPending
            : labelNoReloadPending
        ),
      id: 'status',
      label: t(labelStatus),
      type: ColumnType.string
    }
  ];

  if (!canReload) {
    return columns;
  }

  return [
    ...columns,
    {
      Component: ReloadCell,
      clickable: true,
      getRenderComponentOnRowUpdateCondition: T,
      horizontalAlign: 'end',
      id: 'actions',
      label: t(labelActions),
      type: ColumnType.component
    }
  ];
};
