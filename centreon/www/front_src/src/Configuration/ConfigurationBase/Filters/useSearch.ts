import debounce from '@mui/utils/debounce';

import { PrimitiveAtom, useAtom, useAtomValue } from 'jotai';
import { equals, pluck } from 'ramda';
import { useRef } from 'react';

import { configurationAtom } from '../atoms';
import { useSearchListing } from '../Listing/useSearchListing';

interface UseSearch<TFilters> {
  onChange: (event: React.ChangeEvent<HTMLInputElement>) => void;
  filters: TFilters;
  areAdvancedFiltersVisible: boolean;
  searchField: string;
}

interface Props<TFilters> {
  filtersAtom: PrimitiveAtom<TFilters>;
}

const useSearch = <TFilters>({
  filtersAtom
}: Props<TFilters>): UseSearch<TFilters> => {
  const reload = useSearchListing();

  const [filters, setFilters] = useAtom(filtersAtom);
  const configuration = useAtomValue(configurationAtom);

  const filtersConfiguration = configuration?.filtersConfiguration;
  // An endpoint that searches several fields at once has its own parameter;
  // otherwise the bar edits the `name` filter.
  const searchField = configuration?.api?.searchQueryParameter ?? 'name';

  const searchDebounced = useRef(
    debounce<(debouncedSearch: string) => void>((): void => {
      reload();
    }, 500)
  );

  const onChange = ({ target }: React.ChangeEvent<HTMLInputElement>): void => {
    setFilters({ ...filters, [searchField]: target.value });

    searchDebounced.current(target.value);
  };

  const areAdvancedFiltersVisible = !equals(
    pluck('fieldName', filtersConfiguration || []),
    ['name']
  );

  return { areAdvancedFiltersVisible, filters, onChange, searchField };
};

export default useSearch;
