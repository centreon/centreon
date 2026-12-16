import { type Column, ColumnType, truncate } from '@centreon/ui';

import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import DefaultBadge from '../../shared/DefaultBadge';
import { labelDefault } from '../../shared/translatedLabels';
import {
  labelLegend,
  labelMetricName,
  labelName,
  labelScope,
  labelStyle
} from '../translatedLabels';
import MetricName from './MetricName';
import Scope from './Scope';
import Style from './Style';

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
        Component: MetricName,
        disablePadding: false,
        id: 'metric_name',
        label: t(labelMetricName),
        sortable: true,
        sortField: 'metric_name',
        type: ColumnType.component
      },
      {
        Component: Scope,
        disablePadding: false,
        id: 'scope',
        label: t(labelScope),
        type: ColumnType.component
      },
      {
        disablePadding: false,
        getFormattedString: ({ legend }) =>
          truncate({ content: (legend as string | null) ?? '', maxLength: 50 }),
        id: 'legend',
        label: t(labelLegend),
        type: ColumnType.string
      },
      {
        Component: Style,
        disablePadding: false,
        id: 'style',
        label: t(labelStyle),
        type: ColumnType.component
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
