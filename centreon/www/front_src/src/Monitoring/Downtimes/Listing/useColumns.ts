import { type Column, ColumnType } from '@centreon/ui';

import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import AuthorChip from '../../shared/Listing/AuthorChip';
import { useResourceColumns } from '../../shared/Listing/useResourceColumns';
import {
  labelActions,
  labelAuthor,
  labelComment,
  labelEntryTime
} from '../../shared/translatedLabels';
import {
  labelDuration,
  labelEnd,
  labelRecurrent,
  labelStart,
  labelStatus,
  labelType
} from '../translatedLabels';
import CancelAction from './CancelAction';
import DowntimeComment from './DowntimeComment';
import Duration from './Duration';
import EndTime from './EndTime';
import EntryTime from './EntryTime';
import RecurrentMarker from './RecurrentMarker';
import StartTime from './StartTime';
import StatusChip from './StatusChip';
import TypeChip from './TypeChip';

// A column of short values, centred under its header.
const centred = {
  getRenderComponentOnRowUpdateCondition: T,
  horizontalAlign: 'center' as const,
  type: ColumnType.component
};

// No value is interpreted as markup: string columns render as text, and the
// comment only turns http(s) addresses into links.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();
  const resourceColumns = useResourceColumns();

  return [
    ...resourceColumns,
    {
      ...centred,
      Component: StatusChip,
      id: 'status',
      label: t(labelStatus)
    },
    {
      ...centred,
      Component: StartTime,
      id: 'start_time',
      label: t(labelStart),
      sortable: true,
      sortField: 'start_time'
    },
    {
      ...centred,
      Component: EndTime,
      id: 'end_time',
      label: t(labelEnd),
      sortable: true,
      sortField: 'end_time'
    },
    {
      ...centred,
      Component: Duration,
      id: 'duration',
      label: t(labelDuration)
    },
    {
      ...centred,
      Component: TypeChip,
      id: 'type',
      label: t(labelType)
    },
    {
      ...centred,
      Component: RecurrentMarker,
      id: 'recurrent',
      label: t(labelRecurrent)
    },
    {
      ...centred,
      Component: AuthorChip,
      id: 'author',
      label: t(labelAuthor),
      sortable: true,
      sortField: 'author'
    },
    {
      Component: DowntimeComment,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'comment',
      label: t(labelComment),
      type: ColumnType.component,
      width: 'minmax(200px, 2fr)'
    },
    {
      ...centred,
      Component: EntryTime,
      id: 'entry_time',
      label: t(labelEntryTime),
      sortable: true,
      sortField: 'entry_time'
    },
    {
      ...centred,
      Component: CancelAction,
      clickable: true,
      id: 'actions',
      label: t(labelActions),
      width: '80px'
    }
  ];
};
