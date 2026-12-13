import { useAtomValue, useSetAtom, useStore } from 'jotai';
import {
  type ChangeEvent,
  useCallback,
  useEffect,
  useRef,
  useState
} from 'react';

import { filtersAtom, filtersVersionAtom, pageAtom } from '../atoms';
import type { Filters } from '../models';

// Long enough to apply a word typed once rather than each of its letters: each
// change of filter is a search through the comments.
const debounceMs = 500;

type TextFilter = 'search' | 'hostName' | 'serviceName' | 'author' | 'text';

interface DebouncedFilter {
  onChange: (event: ChangeEvent<HTMLInputElement>) => void;
  value: string;
}

// A text filter the field shows as typed, applied once typing pauses, back to
// the first page; the rest of the time, the field shows the applied filter.
// What is still pending when the field goes away, as when the filters panel
// closes, is applied then, unless the filters were cleared since.
export const useDebouncedFilter = (field: TextFilter): DebouncedFilter => {
  const store = useStore();
  const appliedValue = useAtomValue(filtersAtom)[field];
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

    setFilters((filters: Filters) => ({ ...filters, [field]: pending.value }));
    setPage(1);
    setDraft(null);
  }, [field, setFilters, setPage, store]);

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
