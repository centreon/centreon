import { fromPairs } from 'ramda';
import { useSyncExternalStore } from 'react';
import { useNavigate } from 'react-router';

import type { PeriodQuery } from '../models';
import { parsePeriod, toPeriodSearchParams } from '../Period/period';

export type ResourceParameter =
  | 'host'
  | 'service'
  | 'hostGroup'
  | 'serviceGroup';

interface ReportSearchParams {
  getId: (parameter: ResourceParameter) => number | null;
  period: PeriodQuery;
  setIds: (ids: Partial<Record<ResourceParameter, number | null>>) => void;
  setPeriod: (period: PeriodQuery) => void;
}

// The app mounts its pages on the path alone (`<Routes location={pathname}>`)
// and memoizes them on it: react-router's search params stay empty there and
// a search change re-renders nothing. The report is read from the browser URL.
const listeners = new Set<() => void>();

const notify = (): void => {
  listeners.forEach((listener) => {
    listener();
  });
};

const subscribe = (listener: () => void): (() => void) => {
  listeners.add(listener);
  window.addEventListener('popstate', listener);

  return () => {
    listeners.delete(listener);
    window.removeEventListener('popstate', listener);
  };
};

const getSearch = (): string => window.location.search;

const toId = (value: string | null): number | null => {
  const id = Number(value);

  return Number.isInteger(id) && id > 0 ? id : null;
};

// The report the URL asks for, so that a report can be linked to: the
// resource, by id, and the period.
export const useReportSearchParams = (): ReportSearchParams => {
  const navigate = useNavigate();
  const search = useSyncExternalStore(subscribe, getSearch);
  const searchParams = new URLSearchParams(search);

  const update = (changes: Record<string, string | null>): void => {
    const next = new URLSearchParams(getSearch());
    Object.entries(changes).forEach(([name, value]) => {
      if (value === null) {
        next.delete(name);

        return;
      }
      next.set(name, value);
    });

    const query = next.toString();
    // a data router navigates asynchronously: re-read the URL once it moved
    Promise.resolve(navigate({ search: query ? `?${query}` : '' })).then(
      notify
    );
  };

  return {
    getId: (parameter) => toId(searchParams.get(parameter)),
    period: parsePeriod(searchParams),
    setIds: (ids) =>
      update(
        fromPairs(
          Object.entries(ids).map(([name, id]): [string, string | null] => [
            name,
            id === null || id === undefined ? null : String(id)
          ])
        )
      ),
    setPeriod: (period) => update(toPeriodSearchParams(period))
  };
};
