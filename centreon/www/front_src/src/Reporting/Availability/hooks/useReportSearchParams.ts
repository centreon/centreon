import { fromPairs } from 'ramda';
import { useSearchParams } from 'react-router';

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

const toId = (value: string | null): number | null => {
  const id = Number(value);

  return Number.isInteger(id) && id > 0 ? id : null;
};

// The report the URL asks for, so that a report can be linked to: the
// resource, by id, and the period.
export const useReportSearchParams = (): ReportSearchParams => {
  const [searchParams, setSearchParams] = useSearchParams();

  const update = (changes: Record<string, string | null>): void => {
    setSearchParams((current) => {
      const next = new URLSearchParams(current);
      Object.entries(changes).forEach(([name, value]) => {
        if (value === null) {
          next.delete(name);

          return;
        }
        next.set(name, value);
      });

      return next;
    });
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
