import {
  type Column,
  Listing as ListingComponent,
  useSnackbar
} from '@centreon/ui';

import { type PrimitiveAtom, useAtom, type WritableAtom } from 'jotai';
import { includes, isEmpty, without } from 'ramda';
import type { SetStateAction } from 'react';
import { useTranslation } from 'react-i18next';

import { labelSelectAtLeastOneColumn } from '../translatedLabels';

export interface ListingAtoms<Item, SortField extends string> {
  limitAtom: PrimitiveAtom<number>;
  pageAtom: PrimitiveAtom<number>;
  selectedAtom: PrimitiveAtom<Array<Item>>;
  selectedColumnIdsAtom: WritableAtom<
    Array<string>,
    [SetStateAction<Array<string>>],
    void
  >;
  sortFieldAtom: PrimitiveAtom<SortField>;
  sortOrderAtom: PrimitiveAtom<'asc' | 'desc'>;
}

interface Props<Item, SortField extends string> {
  actions: JSX.Element;
  atoms: ListingAtoms<Item, SortField>;
  columns: Array<Column>;
  defaultSelectedColumnIds: Array<string>;
  isLoading: boolean;
  rows: Array<Item>;
  total: number;
}

const actionsColumnId = 'actions';

// A listing of a monitoring page: paginated, sorted and filtered by the API,
// its rows selectable, its columns chosen by the user.
const MonitoringListing = <
  Item extends { id: number },
  SortField extends string
>({
  actions,
  atoms,
  columns,
  defaultSelectedColumnIds,
  isLoading,
  rows,
  total
}: Props<Item, SortField>): JSX.Element => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();

  const [page, setPage] = useAtom(atoms.pageAtom);
  const [limit, setLimit] = useAtom(atoms.limitAtom);
  const [sortField, setSortField] = useAtom(atoms.sortFieldAtom);
  const [sortOrder, setSortOrder] = useAtom(atoms.sortOrderAtom);
  const [selectedColumnIds, setSelectedColumnIds] = useAtom(
    atoms.selectedColumnIdsAtom
  );
  const [selected, setSelected] = useAtom(atoms.selectedAtom);

  const selectColumns = (columnIds: Array<string>): void => {
    if (isEmpty(columnIds)) {
      showWarningMessage(t(labelSelectAtLeastOneColumn));

      return;
    }

    setSelectedColumnIds(columnIds);
  };

  // Columns keep the order they were picked in; the actions are pinned last.
  const displayedColumnIds = includes(actionsColumnId, selectedColumnIds)
    ? [...without([actionsColumnId], selectedColumnIds), actionsColumnId]
    : selectedColumnIds;

  return (
    <ListingComponent<Item>
      actions={actions}
      checkable
      columnConfiguration={{
        selectedColumnIds: displayedColumnIds,
        sortable: true
      }}
      columns={columns}
      // The listing counts pages from 0, the API from 1.
      currentPage={page - 1}
      limit={limit}
      loading={isLoading}
      onLimitChange={(updatedLimit) => {
        setLimit(Number(updatedLimit));
        setPage(1);
      }}
      onPaginate={(updatedPage) => setPage(updatedPage + 1)}
      onResetColumns={() => setSelectedColumnIds(defaultSelectedColumnIds)}
      onSelectColumns={selectColumns}
      onSelectRows={setSelected}
      onSort={({ sortField: field, sortOrder: order }) => {
        setSortField(field as SortField);
        setSortOrder(order as 'asc' | 'desc');
      }}
      rows={rows}
      selectedRows={selected}
      sortField={sortField}
      sortOrder={sortOrder}
      totalRows={total}
    />
  );
};

export default MonitoringListing;
