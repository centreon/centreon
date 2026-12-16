import { type Column, ColumnType, truncate } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import DefaultBadge from '../../shared/DefaultBadge';
import { labelDefault } from '../../shared/translatedLabels';
import type { GraphTemplateUsage } from '../models';
import {
  labelBase,
  labelMinimumValue,
  labelName,
  labelUnused,
  labelUsage
} from '../translatedLabels';
import { formatUsage } from '../usage';

// `getFormattedString` is mandatory: DataCell falls back to an empty string,
// not to `row[id]`.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();

  return useMemo(
    () => [
      {
        disablePadding: false,
        getFormattedString: ({ name }) =>
          truncate({ content: name as string, maxLength: 50 }),
        id: 'name',
        label: t(labelName),
        sortable: true,
        sortField: 'name',
        type: ColumnType.string
      },
      {
        disablePadding: false,
        getFormattedString: ({ base }) => String(base),
        id: 'base',
        label: t(labelBase),
        sortable: true,
        sortField: 'base',
        type: ColumnType.string,
        width: 'max-content'
      },
      {
        disablePadding: false,
        getFormattedString: ({ minimumValue }) =>
          minimumValue === null ? '' : String(minimumValue),
        id: 'minimum_value',
        label: t(labelMinimumValue),
        type: ColumnType.string,
        width: 'max-content'
      },
      {
        disablePadding: false,
        getFormattedString: ({ usage }) =>
          usage
            ? (formatUsage({
                separator: ' · ',
                t,
                usage: usage as GraphTemplateUsage
              }) ?? t(labelUnused))
            : '',
        id: 'usage',
        label: t(labelUsage),
        type: ColumnType.string
      },
      {
        Component: DefaultBadge,
        disablePadding: false,
        id: 'is_default',
        label: t(labelDefault),
        sortable: true,
        sortField: 'is_default',
        type: ColumnType.component,
        width: 'max-content'
      }
    ],
    [t]
  );
};
