import { Add } from '@mui/icons-material';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import RefreshIcon from '@mui/icons-material/Refresh';
import TuneIcon from '@mui/icons-material/Tune';
import { Badge } from '@mui/material';
import type { PopperProps } from '@mui/material/Popper';

import { IconButton, PopoverMenu, SearchField } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { useQueryClient } from '@tanstack/react-query';
import { useAtomValue, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { type RefObject, useMemo, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import {
  deleteDialogAtom,
  filtersAtom,
  isAddModalOpenAtom,
  selectedCommentsAtom
} from '../atoms';
import { commentsQueryKey } from '../hooks/useComments';
import { usePermissions } from '../hooks/usePermissions';
import {
  labelAdd,
  labelDeleteSelection,
  labelFilters,
  labelRefresh,
  labelSearch
} from '../translatedLabels';
import { defaultFilters } from '../utils';
import Filters from './Filters';
import { useDebouncedFilter } from './useDebouncedFilter';

const advancedFilterKeys = [
  'hostName',
  'serviceName',
  'author',
  'text',
  'types',
  'persistentOnly'
] as const;

const matchSearchFieldWidth: NonNullable<PopperProps['modifiers']>[number] = {
  effect: ({ state }) => {
    state.elements.popper.style.width = `${(state.elements.reference as HTMLElement).offsetWidth}px`;
  },
  enabled: true,
  fn: ({ state }) => {
    state.styles.popper.width = `${state.rects.reference.width}px`;
  },
  name: 'matchSearchFieldWidth',
  phase: 'beforeWrite',
  requires: ['computeStyles']
};
// Defined once: a new array on each render would rebuild the panel's popper.
const filtersPanelModifiers = [matchSearchFieldWidth];

interface FiltersAdornmentProps {
  searchFieldRef: RefObject<HTMLDivElement | null>;
}

// The filters panel hangs from the whole search field, as wide as it.
const FiltersAdornment = ({
  searchFieldRef
}: FiltersAdornmentProps): JSX.Element => {
  const { t } = useTranslation();
  const filters = useAtomValue(filtersAtom);

  const changedFiltersCount = advancedFilterKeys.filter(
    (key) => !equals(filters[key], defaultFilters[key])
  ).length;

  return (
    <Badge badgeContent={changedFiltersCount} color="primary">
      <PopoverMenu
        dataTestId={labelFilters}
        icon={<TuneIcon fontSize="small" />}
        popperPlacement="bottom-start"
        popperProps={{
          anchorEl: () => searchFieldRef.current as HTMLDivElement,
          modifiers: filtersPanelModifiers
        }}
        title={t(labelFilters)}
      >
        {() => <Filters />}
      </PopoverMenu>
    </Badge>
  );
};

const SearchFilter = (): JSX.Element => {
  const { t } = useTranslation();
  const { onChange, value } = useDebouncedFilter('search');
  const searchFieldRef = useRef<HTMLDivElement>(null);

  // Defined once: the search field renders a new component at each new
  // definition, which would close the filters panel at every keystroke.
  const EndAdornment = useMemo(
    () => () => <FiltersAdornment searchFieldRef={searchFieldRef} />,
    []
  );

  return (
    <div ref={searchFieldRef}>
      <SearchField
        dataTestId={labelSearch}
        EndAdornment={EndAdornment}
        fullWidth
        onChange={onChange}
        placeholder={t(labelSearch)}
        value={value}
      />
    </div>
  );
};

// Never disabled: the polls would otherwise disable it every few seconds and
// take the keyboard focus away from it; a click during a load restarts it.
const RefreshButton = (): JSX.Element => {
  const { t } = useTranslation();
  const queryClient = useQueryClient();

  return (
    <IconButton
      ariaLabel={t(labelRefresh)}
      onClick={() =>
        queryClient.invalidateQueries({ queryKey: [commentsQueryKey] })
      }
      size="small"
      title={t(labelRefresh)}
    >
      <RefreshIcon fontSize="small" />
    </IconButton>
  );
};

const ActionsBar = (): JSX.Element => {
  const { t } = useTranslation();
  const { canAdd, canDelete } = usePermissions();

  const selectedComments = useAtomValue(selectedCommentsAtom);
  const openDeleteDialog = useSetAtom(deleteDialogAtom);
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);

  // The selection may hold comments on a kind of resource the user may not comment.
  const deletableComments = selectedComments.filter(canDelete);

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
            openDeleteDialog({ comments: deletableComments, isOpen: true })
          }
          size="medium"
          variant="secondary"
        >
          {t(labelDeleteSelection, { count: deletableComments.length })}
        </Button>
      )}
      <div className="flex flex-1 justify-center">
        <div className="w-full max-w-120">
          <SearchFilter />
        </div>
      </div>
      <RefreshButton />
    </div>
  );
};

export default ActionsBar;
