import { type Column, ColumnType } from '@centreon/ui';

import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import AuthorChip from '../../shared/Listing/AuthorChip';
import { emptyCellValue } from '../../shared/Listing/emptyCellValue';
import { useResourceColumns } from '../../shared/Listing/useResourceColumns';
import {
  labelActions,
  labelAuthor,
  labelComment,
  labelEntryTime
} from '../../shared/translatedLabels';
import type { Comment, CommentEntryType } from '../models';
import {
  labelEntryTypeAcknowledgement,
  labelEntryTypeDowntime,
  labelEntryTypeFlapping,
  labelEntryTypeUser,
  labelPersistent,
  labelSource
} from '../translatedLabels';
import CommentText from './CommentText';
import DeleteAction from './DeleteAction';
import EntryTime from './EntryTime';
import PersistentChip from './PersistentChip';

const entryTypeLabels: Record<CommentEntryType, string> = {
  acknowledgement: labelEntryTypeAcknowledgement,
  downtime: labelEntryTypeDowntime,
  flapping: labelEntryTypeFlapping,
  user: labelEntryTypeUser
};

// The listing hands its rows back untyped: they are the comments it was given.
const toComment = (row: object): Comment => row as unknown as Comment;

// No value is interpreted as markup: string columns render as text, and
// CommentText only turns http(s) addresses into links.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();

  const resourceColumns = useResourceColumns();

  return [
    ...resourceColumns,
    {
      Component: CommentText,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'text',
      label: t(labelComment),
      type: ColumnType.component,
      width: 'minmax(240px, 2fr)'
    },
    {
      Component: AuthorChip,
      getRenderComponentOnRowUpdateCondition: T,
      horizontalAlign: 'center',
      id: 'author',
      label: t(labelAuthor),
      sortable: true,
      sortField: 'author',
      type: ColumnType.component
    },
    {
      Component: EntryTime,
      getRenderComponentOnRowUpdateCondition: T,
      horizontalAlign: 'center',
      id: 'entry_time',
      label: t(labelEntryTime),
      sortable: true,
      sortField: 'entry_time',
      type: ColumnType.component
    },
    {
      Component: PersistentChip,
      getRenderComponentOnRowUpdateCondition: T,
      horizontalAlign: 'center',
      id: 'persistent',
      label: t(labelPersistent),
      type: ColumnType.component
    },
    {
      getFormattedString: (row) => {
        const { entryType } = toComment(row);

        return entryType ? t(entryTypeLabels[entryType]) : emptyCellValue;
      },
      id: 'entry_type',
      label: t(labelSource),
      type: ColumnType.string
    },
    {
      Component: DeleteAction,
      clickable: true,
      getRenderComponentOnRowUpdateCondition: T,
      horizontalAlign: 'center',
      id: 'actions',
      label: t(labelActions),
      type: ColumnType.component,
      width: '80px'
    }
  ];
};
