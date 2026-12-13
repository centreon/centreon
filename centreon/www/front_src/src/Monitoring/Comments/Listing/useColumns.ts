import { type Column, ColumnType } from '@centreon/ui';

import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import type { Comment, CommentEntryType } from '../models';
import {
  labelActions,
  labelAuthor,
  labelBusinessActivity,
  labelComment,
  labelEntryTime,
  labelEntryTypeAcknowledgement,
  labelEntryTypeDowntime,
  labelEntryTypeFlapping,
  labelEntryTypeUser,
  labelHost,
  labelMetaService,
  labelPersistent,
  labelService,
  labelSource
} from '../translatedLabels';
import { getResourceKind } from '../utils';
import AuthorChip from './AuthorChip';
import CommentText from './CommentText';
import DeleteAction from './DeleteAction';
import EntryTime from './EntryTime';
import { emptyCellValue } from './emptyCellValue';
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

  const getHost = (comment: Comment): string => {
    switch (getResourceKind(comment)) {
      case 'metaService':
        return t(labelMetaService);
      case 'businessActivity':
        return t(labelBusinessActivity);
      default:
        return comment.host.name;
    }
  };

  return [
    {
      getFormattedString: (row) => getHost(toComment(row)),
      id: 'host',
      label: t(labelHost),
      sortable: true,
      sortField: 'host_name',
      type: ColumnType.string
    },
    {
      getFormattedString: (row) =>
        toComment(row).service?.name ?? emptyCellValue,
      id: 'service',
      label: t(labelService),
      sortable: true,
      sortField: 'service_name',
      type: ColumnType.string
    },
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
