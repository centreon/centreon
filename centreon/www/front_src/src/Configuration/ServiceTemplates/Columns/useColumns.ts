import { type Column, ColumnType, truncate } from '@centreon/ui';
import { intervalLengthAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { useTranslation } from 'react-i18next';

import { toDuration } from '../../Services/utils';
import {
  labelAlias,
  labelDurationInMinutes,
  labelDurationInSeconds,
  labelName,
  labelScheduling,
  labelTemplate
} from '../translatedLabels';
import Name from './Name';
import Template from './Template';

interface UseColumnsState {
  columns: Array<Column>;
}

// DataCell shows '' without `getFormattedString`, not `row[id]`.
const useColumns = (): UseColumnsState => {
  const { t } = useTranslation();
  const intervalLength = useAtomValue(intervalLengthAtom);

  const formatInterval = (interval: unknown): string => {
    const duration = toDuration(
      interval as number | null | undefined,
      intervalLength
    );

    if (!duration) {
      return '-';
    }

    return t(
      duration.unit === 'min' ? labelDurationInMinutes : labelDurationInSeconds,
      { count: duration.count }
    );
  };

  const columns: Array<Column> = [
    {
      Component: Name,
      disablePadding: false,
      id: 'name',
      label: t(labelName),
      sortable: true,
      sortField: 'name',
      type: ColumnType.component
    },
    {
      disablePadding: false,
      getFormattedString: ({ alias }: Record<string, unknown>) =>
        truncate({ content: (alias as string | null) ?? '', maxLength: 50 }),
      id: 'alias',
      label: t(labelAlias),
      sortable: true,
      sortField: 'alias',
      type: ColumnType.string
    },
    {
      disablePadding: false,
      getFormattedString: ({
        normalCheckInterval,
        retryCheckInterval
      }: Record<string, unknown>) =>
        `${formatInterval(normalCheckInterval)} / ${formatInterval(retryCheckInterval)}`,
      id: 'scheduling',
      label: t(labelScheduling),
      type: ColumnType.string
    },
    {
      Component: Template,
      disablePadding: false,
      id: 'template',
      label: t(labelTemplate),
      type: ColumnType.component
    }
  ];

  return { columns };
};

export default useColumns;
