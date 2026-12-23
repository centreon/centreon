import { type Column, ColumnType, truncate } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelDescription,
  labelName,
  labelRules,
  labelWholeTypes,
  wholeTypeLabels
} from '../translatedLabels';

// `ConfigurationBase` adds the actions column, with the status switch.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();

  return useMemo(
    () => [
      ...[
        { id: 'name', label: labelName },
        { id: 'description', label: labelDescription }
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
      {
        disablePadding: false,
        getFormattedString: (row: Record<string, unknown>) =>
          (row.includesAll as Array<string>)
            .map((type) => t(wholeTypeLabels[type] ?? type))
            .join(', '),
        id: 'whole_types',
        label: t(labelWholeTypes),
        sortable: false,
        type: ColumnType.string
      },
      {
        disablePadding: false,
        getFormattedString: (row: Record<string, unknown>) =>
          String(row.accessGroupsCount),
        horizontalAlign: 'center' as const,
        id: 'access_rules',
        label: t(labelRules),
        sortable: false,
        type: ColumnType.string,
        width: 'max-content'
      }
    ],
    [t]
  );
};
