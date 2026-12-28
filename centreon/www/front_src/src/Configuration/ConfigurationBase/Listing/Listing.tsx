// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Column, MemoizedListing } from '@centreon/ui';

import type { PrimitiveAtom } from 'jotai';
import { useAtom } from 'jotai';
import { ComponentType, JSX } from 'react';

import { Actions, SubItems, ToolbarActionsProps } from '../../models';
import ActionsBar from './ActionsBar';
import { selectedRowsAtom } from './atoms';
import useColumns from './Columns/useColumns';
import useListing from './useListing';

interface Props<TFilters> {
  columns: Array<Column>;
  hasWriteAccess: boolean;
  actions?: Actions;
  isLoading: boolean;
  filtersAtomKey: string;
  filtersAtom: PrimitiveAtom<TFilters>;
  data;
  selectedColumnIdsAtom: PrimitiveAtom<Array<string>>;
  getRowId?: (row) => number | string;
  subItems?: SubItems;
  ToolbarActions?: ComponentType<ToolbarActionsProps>;
}

const Listing = <TFilters,>({
  columns,
  hasWriteAccess,
  actions,
  isLoading,
  data,
  selectedColumnIdsAtom,
  filtersAtom,
  filtersAtomKey,
  getRowId,
  subItems,
  ToolbarActions
}: Props<TFilters>): JSX.Element => {
  const [selectedRows, setSelectedRows] = useAtom(selectedRowsAtom);

  const { staticColumns } = useColumns();

  const {
    changePage,
    page,
    changeSort,
    resetColumns,
    limit,
    setLimit,
    selectColumns,
    sortf,
    sorto,
    selectedColumnIds,
    openEditForm,
    disableRowCondition
  } = useListing({ selectedColumnIdsAtom });

  return (
    <MemoizedListing
      actions={
        <ActionsBar<TFilters>
          filtersAtom={filtersAtom}
          filtersAtomKey={filtersAtomKey}
          hasMassiveActions={!!actions?.massive}
          hasWriteAccess={hasWriteAccess}
          rows={data?.result ?? []}
          ToolbarActions={ToolbarActions}
        />
      }
      actionsBarMemoProps={[data?.result, ToolbarActions, hasWriteAccess]}
      checkable={hasWriteAccess && !!actions?.massive}
      columnConfiguration={{
        selectedColumnIds,
        sortable: true
      }}
      columns={
        hasWriteAccess || actions?.rowActionsWithoutWriteAccess
          ? [...columns, ...staticColumns]
          : columns
      }
      currentPage={(page || 1) - 1}
      disableRowCheckCondition={(row) => !(actions?.selectable?.(row) ?? true)}
      disableRowCondition={disableRowCondition}
      getId={getRowId}
      limit={limit}
      loading={isLoading}
      memoProps={[columns, staticColumns, page, sorto, sortf, selectedRows]}
      onLimitChange={setLimit}
      onPaginate={changePage}
      onResetColumns={resetColumns}
      onRowClick={openEditForm}
      onSelectColumns={selectColumns}
      onSelectRows={setSelectedRows}
      onSort={changeSort}
      rows={data?.result}
      selectedRows={selectedRows}
      sortField={sortf}
      sortOrder={sorto}
      subItems={subItems}
      totalRows={data?.meta.total}
    />
  );
};

export default Listing;
