import { Listing as ListingComponent, useSnackbar } from '@centreon/ui';

import { useAtom } from 'jotai';
import { includes, isEmpty, without } from 'ramda';
import { useTranslation } from 'react-i18next';

import {
  limitAtom,
  pageAtom,
  selectedColumnIdsAtom,
  selectedCommentsAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type { Comment, SortField, SortOrder } from '../models';
import { labelSelectAtLeastOneColumn } from '../translatedLabels';
import { defaultSelectedColumnIds } from '../utils';
import ActionsBar from './ActionsBar';
import { useColumns } from './useColumns';

interface Props {
  isLoading: boolean;
  rows: Array<Comment>;
  total: number;
}

const actionsColumnId = 'actions';

const Listing = ({ isLoading, rows, total }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const columns = useColumns();

  const [page, setPage] = useAtom(pageAtom);
  const [limit, setLimit] = useAtom(limitAtom);
  const [sortField, setSortField] = useAtom(sortFieldAtom);
  const [sortOrder, setSortOrder] = useAtom(sortOrderAtom);
  const [selectedColumnIds, setSelectedColumnIds] = useAtom(
    selectedColumnIdsAtom
  );
  const [selectedComments, setSelectedComments] = useAtom(selectedCommentsAtom);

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
    <ListingComponent<Comment>
      actions={<ActionsBar />}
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
      onSelectRows={setSelectedComments}
      onSort={({ sortField: field, sortOrder: order }) => {
        setSortField(field as SortField);
        setSortOrder(order as SortOrder);
      }}
      rows={rows}
      selectedRows={selectedComments}
      sortField={sortField}
      sortOrder={sortOrder}
      totalRows={total}
    />
  );
};

export default Listing;
