import debounce from '@mui/utils/debounce';

import { useQueryClient } from '@tanstack/react-query';
import { PrimitiveAtom, useAtom, useAtomValue } from 'jotai';
import { equals, pluck } from 'ramda';
import { useRef } from 'react';

import { configurationAtom } from '../atoms';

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
  const queryClient = useQueryClient();

  const [filters, setFilters] = useAtom(filtersAtom);
  const configuration = useAtomValue(configurationAtom);

  const filtersConfiguration = configuration?.filtersConfiguration;
  // An endpoint that searches several fields at once has its own parameter;
  // otherwise the bar edits the `name` filter.
  const searchField = configuration?.api?.searchQueryParameter ?? 'name';

  const reload = (): void => {
    queryClient.invalidateQueries({ queryKey: ['listResources'] });
  };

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
