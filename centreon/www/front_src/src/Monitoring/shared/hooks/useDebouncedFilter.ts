import {
  type Atom,
  useAtomValue,
  useSetAtom,
  useStore,
  type WritableAtom
} from 'jotai';
import {
  type ChangeEvent,
  type SetStateAction,
  useCallback,
  useEffect,
  useRef,
  useState
} from 'react';

// Long enough to apply a word typed once rather than each of its letters: each
// change of filter is a search through the listing.
const debounceMs = 500;

// The atoms of a listing's filters: the filters themselves, the version bumped
// when they are cleared, and the page shown.
export interface FilterAtoms<Filters> {
  filtersAtom: WritableAtom<Filters, [SetStateAction<Filters>], void>;
  filtersVersionAtom: Atom<number>;
  pageAtom: WritableAtom<number, [SetStateAction<number>], void>;
}

// The filters held as text: the search and the text fields of the panel.
export type TextFilterKey<Filters> = {
  [Key in keyof Filters]: Filters[Key] extends string ? Key : never;
}[keyof Filters] &
  string;

interface DebouncedFilter {
  onChange: (event: ChangeEvent<HTMLInputElement>) => void;
  value: string;
}

// A text filter the field shows as typed, applied once typing pauses, back to
// the first page; the rest of the time, the field shows the applied filter.
// What is still pending when the field goes away, as when the filters panel
// closes, is applied then, unless the filters were cleared since.
export const useDebouncedFilter = <Filters>(
  { filtersAtom, filtersVersionAtom, pageAtom }: FilterAtoms<Filters>,
  field: TextFilterKey<Filters>
): DebouncedFilter => {
  const store = useStore();
  const appliedValue = useAtomValue(filtersAtom)[field] as string;
  const setFilters = useSetAtom(filtersAtom);
  const setPage = useSetAtom(pageAtom);

  const [draft, setDraft] = useState<string | null>(null);
  const pendingRef = useRef<{ value: string; version: number } | null>(null);
  const timerRef = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const flush = useCallback((): void => {
    clearTimeout(timerRef.current);
    const pending = pendingRef.current;
    pendingRef.current = null;

    if (pending === null) {
      return;
    }

    // Clearing the filters drops what was typed in them since; it keeps the
    // search, so a search typed since still applies.
    if (
      field !== 'search' &&
      pending.version !== store.get(filtersVersionAtom)
    ) {
      setDraft(null);

      return;
    }

    setFilters((filters) => ({ ...filters, [field]: pending.value }));
    setPage(1);
    setDraft(null);
  }, [field, filtersVersionAtom, setFilters, setPage, store]);

  useEffect(() => flush, [flush]);

  const onChange = (event: ChangeEvent<HTMLInputElement>): void => {
    setDraft(event.target.value);
    pendingRef.current = {
      value: event.target.value,
      version: store.get(filtersVersionAtom)
    };
    clearTimeout(timerRef.current);
    timerRef.current = setTimeout(flush, debounceMs);
  };

  return { onChange, value: draft ?? appliedValue };
};
