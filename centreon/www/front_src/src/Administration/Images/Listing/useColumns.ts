import { type Column, ColumnType, useLocale } from '@centreon/ui';

import { T } from 'ramda';
import { useTranslation } from 'react-i18next';

import { toIntlLocale } from '../../shared/dates';
import { emptyCellValue } from '../../shared/Listing/emptyCellValue';
import type { Image } from '../models';
import {
  labelActions,
  labelComment,
  labelFolder,
  labelModified,
  labelName,
  labelPreview,
  labelSize,
  labelUsedBy
} from '../translatedLabels';
import { formatSize } from '../utils';
import ImageName from './ImageName';
import Modified from './Modified';
import RowActions from './RowActions';
import Thumbnail from './Thumbnail';
import UsedByChip from './UsedByChip';

// The listing hands its rows back untyped: they are the images it was given.
const toImage = (row: object): Image => row as unknown as Image;

// No value is interpreted as markup: names and comments render as text.
export const useColumns = (): Array<Column> => {
  const { t } = useTranslation();
  const locale = toIntlLocale(useLocale());

  return [
    {
      Component: Thumbnail,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'preview',
      label: t(labelPreview),
      type: ColumnType.component,
      width: '64px'
    },
    {
      Component: ImageName,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'name',
      label: t(labelName),
      sortable: true,
      sortField: 'name',
      type: ColumnType.component,
      width: 'minmax(200px, 2fr)'
    },
    {
      getFormattedString: (row) => toImage(row).folder.name,
      id: 'folder',
      label: t(labelFolder),
      sortable: true,
      sortField: 'folder',
      type: ColumnType.string
    },
    {
      getFormattedString: (row) => {
        const { size } = toImage(row);

        return size === null || size === undefined
          ? emptyCellValue
          : formatSize(size, locale);
      },
      id: 'size',
      label: t(labelSize),
      type: ColumnType.string
    },
    {
      Component: Modified,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'updated_at',
      label: t(labelModified),
      type: ColumnType.component
    },
    {
      getFormattedString: (row) => toImage(row).comment || emptyCellValue,
      id: 'comment',
      isTruncated: true,
      label: t(labelComment),
      type: ColumnType.string,
      width: 'minmax(160px, 2fr)'
    },
    {
      Component: UsedByChip,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'used_by',
      label: t(labelUsedBy),
      type: ColumnType.component
    },
    {
      Component: RowActions,
      clickable: true,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'actions',
      label: t(labelActions),
      type: ColumnType.component,
      width: '96px'
    }
  ];
};
