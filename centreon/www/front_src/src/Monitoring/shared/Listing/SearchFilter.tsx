import TuneIcon from '@mui/icons-material/Tune';
import { Badge } from '@mui/material';
import type { PopperProps } from '@mui/material/Popper';

import { PopoverMenu, SearchField } from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { type ComponentType, type RefObject, useMemo, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type FilterAtoms,
  useDebouncedFilter
} from '../hooks/useDebouncedFilter';
import { labelFilters, labelSearch } from '../translatedLabels';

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

interface Props<Filters extends { search: string }> {
  // The filters of the panel: the badge counts those changed from their default.
  advancedFilterKeys: ReadonlyArray<keyof Filters>;
  atoms: FilterAtoms<Filters>;
  defaultFilters: Filters;
  // The panel's content. Like the other props, defined once, outside of any
  // render.
  Panel: ComponentType;
}

type FiltersAdornmentProps<Filters extends { search: string }> = Omit<
  Props<Filters>,
  'atoms'
> & {
  filtersAtom: FilterAtoms<Filters>['filtersAtom'];
  searchFieldRef: RefObject<HTMLDivElement | null>;
};

// The filters panel hangs from the whole search field, as wide as it.
const FiltersAdornment = <Filters extends { search: string }>({
  advancedFilterKeys,
  defaultFilters,
  filtersAtom,
  Panel,
  searchFieldRef
}: FiltersAdornmentProps<Filters>): JSX.Element => {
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
        {() => <Panel />}
      </PopoverMenu>
    </Badge>
  );
};

// The search of a listing, its advanced filters in a panel opened from the
// search field.
const SearchFilter = <Filters extends { search: string }>({
  advancedFilterKeys,
  atoms,
  defaultFilters,
  Panel
}: Props<Filters>): JSX.Element => {
  const { t } = useTranslation();
  const { onChange, value } = useDebouncedFilter(
    atoms,
    'search' as Parameters<typeof useDebouncedFilter<Filters>>[1]
  );
  const searchFieldRef = useRef<HTMLDivElement>(null);
  const { filtersAtom } = atoms;

  // Defined once: the search field renders a new component at each new
  // definition, which would close the filters panel at every keystroke.
  const EndAdornment = useMemo(
    () => () => (
      <FiltersAdornment
        advancedFilterKeys={advancedFilterKeys}
        defaultFilters={defaultFilters}
        filtersAtom={filtersAtom}
        Panel={Panel}
        searchFieldRef={searchFieldRef}
      />
    ),
    [advancedFilterKeys, defaultFilters, filtersAtom, Panel]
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

export default SearchFilter;
