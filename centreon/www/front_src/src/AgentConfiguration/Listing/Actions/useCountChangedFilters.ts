import { useAtomValue } from 'jotai';
import { equals, filter, length, pipe, toPairs } from 'ramda';

import { filtersAtom } from '../../atoms';
import { filtersInitialValues } from '../../utils';

const countDifferences = (
  defaultValues: Record<string, unknown>,
  values: Record<string, unknown>
) =>
  pipe(
    toPairs,
    filter(([key, val]) => !equals(val, values[key])),
    length
  )(defaultValues);

interface UseCountChangedFiltersState {
  isClear: boolean;
  changedFiltersCount: number;
}

const useCountChangedFilters = (): UseCountChangedFiltersState => {
  const filters = useAtomValue(filtersAtom);

  const changedFiltersCount = countDifferences(
    filtersInitialValues as unknown as Record<string, unknown>,
    filters as unknown as Record<string, unknown>
  );

  return {
    changedFiltersCount,
    isClear: equals(changedFiltersCount, 0)
  };
};

export default useCountChangedFilters;
