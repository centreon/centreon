import {
  TableCell,
  type TableCellBaseProps,
  TableSortLabel,
  Tooltip
} from '@mui/material';

import { always, and, equals, ifElse, isNil } from 'ramda';

import type { Props as ListingProps } from '../..';
import type { Column } from '../../models';
import useStyleTable from '../../useStyleTable';
import { DraggableIconButton } from '../_internals/DraggableIconButton';
import HeaderLabel from '../_internals/Label';
import type { StylesProps } from './ListingHeaderCell.styles';

type Props = Pick<
  ListingProps<unknown>,
  'columnConfiguration' | 'sortField' | 'sortOrder' | 'onSort'
> & {
  areColumnsEditable: boolean;
  className?: string;
  column: Column;
  itemRef: React.RefObject<HTMLDivElement>;
  style: React.CSSProperties;
} & StylesProps;

const ListingHeaderCell = ({
  column,
  columnConfiguration,
  sortField,
  sortOrder,
  onSort,
  isDragging,
  itemRef,
  style,
  isInDragOverlay,
  areColumnsEditable,
  listingVariant,
  ...props
}: Props): JSX.Element => {
  const { dataStyle } = useStyleTable({ listingVariant });
  const columnLabel = column.shortLabel || column.label;

  const columnSortField = column.sortField || column.id;

  const getTooltipLabel = ifElse(isNil, always(''), always(column.label));

  // Centred or at the end, the label takes its place in the cell: the drag
  // handle, shown on hover only, is laid over the cell rather than pushing the
  // label aside.
  const isAtStart = equals(column.horizontalAlign ?? 'start', 'start');
  const dragHandleClass = {
    center: 'absolute right-0',
    end: 'absolute left-0',
    start: ''
  }[column.horizontalAlign ?? 'start'];
  const justifyClass = {
    center: 'relative justify-center',
    end: 'relative justify-end',
    start: 'justify-between'
  }[column.horizontalAlign ?? 'start'];

  const sort = (): void => {
    const isDesc = and(
      equals(columnSortField, sortField),
      equals(sortOrder, 'desc')
    );

    onSort?.({
      sortField: columnSortField,
      sortOrder: isDesc ? 'asc' : 'desc'
    });
  };

  const headerContent = (
    <Tooltip placement="top" title={getTooltipLabel(column.shortLabel)}>
      <span>
        <HeaderLabel>{columnLabel}</HeaderLabel>
      </span>
    </Tooltip>
  );

  return (
    <TableCell
      className={`bg-background-listing-header border-b-0 h-[inherit] py-0 px-2 ${isInDragOverlay && 'block opacity-70'}`}
      component={'div' as unknown as React.ElementType<TableCellBaseProps>}
      ref={itemRef}
      style={{
        ...style,
        height: dataStyle.header.height
      }}
    >
      <div
        className={`flex items-center h-full text-text-primary p-0 ${justifyClass}`}
      >
        {column.sortable ? (
          <TableSortLabel
            active={sortField === columnSortField}
            aria-label={`Column ${column.label}`}
            classes={{
              icon: 'text-text-primary'
            }}
            className="text-text-primary"
            direction={sortOrder || 'desc'}
            onClick={sort}
          >
            {headerContent}
          </TableSortLabel>
        ) : (
          <div
            className={`inline-flex items-center select-none ${isAtStart ? 'mr-4' : ''}`}
          >
            {headerContent}
          </div>
        )}

        {columnConfiguration?.sortable && areColumnsEditable && (
          <DraggableIconButton
            {...props}
            className={`p-0 ${isDragging ? 'cursor-grabbing' : 'cursor-grab'} text-text-primary  opacity-0 hover:opacity-100 focus:opacity-100 ${dragHandleClass}`}
            columnLabel={columnLabel}
          />
        )}
      </div>
    </TableCell>
  );
};

export default ListingHeaderCell;
