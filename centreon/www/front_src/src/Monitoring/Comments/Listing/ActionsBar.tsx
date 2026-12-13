import { Add } from '@mui/icons-material';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';

import { Button } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import RefreshButton from '../../shared/Listing/RefreshButton';
import SearchFilter from '../../shared/Listing/SearchFilter';
import { labelAdd } from '../../shared/translatedLabels';
import { getActionableRows } from '../../shared/utils';
import {
  deleteDialogAtom,
  filterAtoms,
  isAddModalOpenAtom,
  selectedCommentsAtom
} from '../atoms';
import { commentsQueryKey } from '../hooks/useComments';
import { usePermissions } from '../hooks/usePermissions';
import type { Comment, Filters as FiltersModel } from '../models';
import { labelDeleteSelection } from '../translatedLabels';
import { defaultFilters } from '../utils';
import Filters from './Filters';

const advancedFilterKeys: ReadonlyArray<keyof FiltersModel> = [
  'hostName',
  'serviceName',
  'author',
  'text',
  'types',
  'persistentOnly'
];

interface Props {
  // The comments the listing shows now.
  rows: Array<Comment>;
}

const ActionsBar = ({ rows }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { canAdd, canDelete } = usePermissions();

  const selectedComments = useAtomValue(selectedCommentsAtom);
  const openDeleteDialog = useSetAtom(deleteDialogAtom);
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);

  // As the comments are now, of a kind of resource the user may comment.
  const deletableComments = getActionableRows({
    isAllowed: canDelete,
    rows,
    selected: selectedComments
  });

  return (
    <div className="flex w-full flex-wrap items-center gap-3">
      {canAdd && (
        <Button
          data-testid="add-comment"
          icon={<Add />}
          iconVariant="start"
          onClick={() => setIsAddModalOpen(true)}
          size="medium"
        >
          {t(labelAdd)}
        </Button>
      )}
      {deletableComments.length > 0 && (
        <Button
          data-testid="delete-comments"
          icon={<DeleteOutlineIcon />}
          iconVariant="start"
          isDanger
          onClick={() =>
            openDeleteDialog({ isOpen: true, items: deletableComments })
          }
          size="medium"
          variant="secondary"
        >
          {t(labelDeleteSelection, { count: deletableComments.length })}
        </Button>
      )}
      <div className="flex flex-1 justify-center">
        <div className="w-full max-w-120">
          <SearchFilter<FiltersModel>
            advancedFilterKeys={advancedFilterKeys}
            atoms={filterAtoms}
            defaultFilters={defaultFilters}
            Panel={Filters}
          />
        </div>
      </div>
      <RefreshButton queryKey={commentsQueryKey} />
    </div>
  );
};

export default ActionsBar;
