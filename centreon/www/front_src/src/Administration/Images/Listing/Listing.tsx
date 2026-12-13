import { Listing as ListingComponent, useSnackbar } from '@centreon/ui';

import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { includes, isEmpty, without } from 'ramda';
import { useTranslation } from 'react-i18next';

import {
  filtersAtom,
  limitAtom,
  pageAtom,
  panelAtom,
  selectedColumnIdsAtom,
  selectedImagesAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type {
  Folder,
  FolderRow,
  Image,
  ListingRow,
  SortField,
  SortOrder
} from '../models';
import {
  labelNoImageFound,
  labelSelectAtLeastOneColumn
} from '../translatedLabels';
import { defaultSelectedColumnIds, isFolderRow, toListingRows } from '../utils';
import ActionsBar from './ActionsBar';
import FolderHeader from './FolderHeader';
import { useColumns } from './useColumns';

interface Props {
  folders: Array<Folder>;
  images: Array<Image>;
  isLoading: boolean;
  total: number;
}

const actionsColumnId = 'actions';

const groupRows = {
  Component: ({ row }: { row: ListingRow }): JSX.Element => (
    <FolderHeader row={row as FolderRow} />
  ),
  isGroupRow: isFolderRow
};

// The images, paginated, sorted and filtered by the API, grouped under their
// folder when sorted by folder; selectable, their columns chosen by the user.
// A click on an image opens it in the panel.
const Listing = ({ folders, images, isLoading, total }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  const columns = useColumns();

  const filters = useAtomValue(filtersAtom);
  const [page, setPage] = useAtom(pageAtom);
  const [limit, setLimit] = useAtom(limitAtom);
  const [sortField, setSortField] = useAtom(sortFieldAtom);
  const [sortOrder, setSortOrder] = useAtom(sortOrderAtom);
  const [selectedColumnIds, setSelectedColumnIds] = useAtom(
    selectedColumnIdsAtom
  );
  const [selectedImages, setSelectedImages] = useAtom(selectedImagesAtom);
  const setPanel = useSetAtom(panelAtom);

  const rows = toListingRows({
    folders:
      filters.folderId === null
        ? folders
        : folders.filter(({ id }) => id === filters.folderId),
    images,
    // A search narrows the images; the empty folders match no image.
    includeEmptyFolders: filters.search.trim() === '',
    isFirstPage: page === 1,
    isLastPage: page * limit >= total,
    sortField,
    sortOrder
  });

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
    <ListingComponent<ListingRow>
      actions={<ActionsBar images={images} />}
      checkable
      columnConfiguration={{
        selectedColumnIds: displayedColumnIds,
        sortable: true
      }}
      columns={columns}
      // The listing counts pages from 0, the API from 1.
      currentPage={page - 1}
      groupRows={groupRows}
      labelNoResultFound={labelNoImageFound}
      limit={limit}
      loading={isLoading}
      onLimitChange={(updatedLimit) => {
        setLimit(Number(updatedLimit));
        setPage(1);
      }}
      onPaginate={(updatedPage) => setPage(updatedPage + 1)}
      onResetColumns={() => setSelectedColumnIds(defaultSelectedColumnIds)}
      onRowClick={(row) => {
        if (!isFolderRow(row)) {
          setPanel({ imageId: row.id, mode: 'details' });
        }
      }}
      onSelectColumns={selectColumns}
      onSelectRows={(selected) =>
        setSelectedImages(
          selected.filter((row) => !isFolderRow(row)) as Array<Image>
        )
      }
      onSort={({ sortField: field, sortOrder: order }) => {
        setSortField(field as SortField);
        setSortOrder(order as SortOrder);
        setPage(1);
      }}
      rows={rows}
      selectedRows={selectedImages}
      sortField={sortField}
      sortOrder={sortOrder}
      totalRows={total}
    />
  );
};

export default Listing;
