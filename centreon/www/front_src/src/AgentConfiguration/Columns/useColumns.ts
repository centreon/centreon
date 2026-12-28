import { type Column, ColumnType } from '@centreon/ui';

import { isNil, T } from 'ramda';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { AgentConfigurationListing } from '../models';
import { getAgentType } from '../options';
import { labelAgentType, labelName, labelPoller } from '../translatedLabels';
import Pollers from './Pollers';

// The poller rows nested under an agent only fill the pollers column.
const forAgent =
  (getValue: (agent: AgentConfigurationListing) => string) =>
  (row: Record<string, unknown>): string =>
    isNil(row.pollers)
      ? ''
      : getValue(row as unknown as AgentConfigurationListing);

export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();

  return useMemo(
    () => [
      {
        getFormattedString: forAgent(({ name }) => name),
        id: 'name',
        label: t(labelName),
        sortable: true,
        type: ColumnType.string
      },
      {
        getFormattedString: forAgent(({ type }) => getAgentType(t, type).name),
        id: 'type',
        label: t(labelAgentType),
        type: ColumnType.string
      },
      {
        Component: Pollers,
        displaySubItemsCaret: true,
        getRenderComponentOnRowUpdateCondition: T,
        id: 'pollers',
        label: t(labelPoller),
        type: ColumnType.component
      }
    ],
    [t]
  );
};
