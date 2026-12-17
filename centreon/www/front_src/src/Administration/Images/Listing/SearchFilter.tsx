import { SearchField, useDebounce } from '@centreon/ui';

import { useAtom, useSetAtom } from 'jotai';
import { type ChangeEvent, type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { filtersAtom, pageAtom } from '../atoms';
import { labelSearch } from '../translatedLabels';

// Long enough to apply a word typed once rather than each of its letters.
const debounceMs = 500;

// The search through the names of the images and of their folders, applied
// once typing pauses, back to the first page.
const SearchFilter = (): ReactElement => {
  const { t } = useTranslation();
  const [filters, setFilters] = useAtom(filtersAtom);
  const setPage = useSetAtom(pageAtom);
  // What is typed, until it is applied.
  const [draft, setDraft] = useState<string | null>(null);

  const apply = useDebounce({
    functionToDebounce: (search: string): void => {
      setFilters((current) => ({ ...current, search }));
      setPage(1);
      setDraft(null);
    },
    wait: debounceMs
  });

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setDraft(event.target.value);
    apply(event.target.value);
  };

  return (
    <SearchField
      ariaLabel={t(labelSearch)}
      dataTestId={labelSearch}
      fullWidth
      onChange={change}
      placeholder={t(labelSearch)}
      value={draft ?? filters.search}
    />
  );
};

export default SearchFilter;
