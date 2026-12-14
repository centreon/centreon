import { type Column, ColumnType, truncate } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  labelAlias,
  labelName
} from '../../ConfigurationBase/translatedLabels';

interface UseColumnsState {
  columns: Array<Column>;
}

// The status column is the one `ConfigurationBase` adds.
const useColumns = (): UseColumnsState => {
  const { t } = useTranslation();

  const columns: Array<Column> = [
    {
      disablePadding: false,
      getFormattedString: ({ name }: Record<string, unknown>) => name as string,
      id: 'name',
      label: t(labelName),
      sortable: true,
      sortField: 'name',
      type: ColumnType.string
    },
    {
      disablePadding: false,
      // Mandatory: DataCell falls back to an empty string, not to `row[id]`.
      getFormattedString: ({ alias }: Record<string, unknown>) =>
        truncate({ content: (alias as string | null) ?? '', maxLength: 50 }),
      id: 'alias',
      label: t(labelAlias),
      // The API sorts on the name and the status only.
      sortable: false,
      type: ColumnType.string
    }
  ];

  return { columns };
};

export default useColumns;
