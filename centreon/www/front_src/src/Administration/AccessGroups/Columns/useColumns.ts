import { type Column, ColumnType, truncate } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { AccessGroupCounts } from '../models';
import {
  labelActionAccesses,
  labelAlias,
  labelContactGroups,
  labelContacts,
  labelMenuAccesses,
  labelName,
  labelResourceAccesses
} from '../translatedLabels';

const counts: Array<{
  field: keyof AccessGroupCounts;
  id: string;
  label: string;
}> = [
  { field: 'contactsCount', id: 'contacts', label: labelContacts },
  {
    field: 'contactGroupsCount',
    id: 'contact_groups',
    label: labelContactGroups
  },
  {
    field: 'resourceAccessesCount',
    id: 'resource_accesses',
    label: labelResourceAccesses
  },
  { field: 'menuAccessesCount', id: 'menu_accesses', label: labelMenuAccesses },
  {
    field: 'actionAccessesCount',
    id: 'action_accesses',
    label: labelActionAccesses
  }
];

// `ConfigurationBase` adds the actions column, with the status switch.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();

  return useMemo(
    () => [
      ...[
        { id: 'name', label: labelName },
        { id: 'alias', label: labelAlias }
      ].map(({ id, label }) => ({
        disablePadding: false,
        getFormattedString: (row: Record<string, unknown>) =>
          truncate({ content: row[id] as string, maxLength: 50 }),
        id,
        label: t(label),
        sortable: true,
        sortField: id,
        type: ColumnType.string
      })),
      ...counts.map(({ field, id, label }) => ({
        disablePadding: false,
        getFormattedString: (row: Record<string, unknown>) =>
          String(row[field]),
        horizontalAlign: 'center' as const,
        id,
        label: t(label),
        sortable: false,
        type: ColumnType.string,
        width: 'max-content'
      }))
    ],
    [t]
  );
};
