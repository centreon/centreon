import { useFetchQuery } from '@centreon/ui';

import { daysDecoder } from '../api/decoders';
import { availabilityBaseEndpoint, withPeriod } from '../api/endpoints';
import type { DayAvailability, PeriodQuery } from '../models';

interface DaysState {
  days?: Array<DayAvailability>;
  hasFailed: boolean;
  refetch: () => void;
}

// The archived reporting days of a report, oldest first.
export const useDays = ({
  enabled,
  endpoint,
  period
}: {
  enabled: boolean;
  endpoint: string;
  period: PeriodQuery;
}): DaysState => {
  const { data, error, isFetching, refetch } = useFetchQuery({
    baseEndpoint: availabilityBaseEndpoint,
    decoder: daysDecoder,
    getEndpoint: () => withPeriod({ endpoint: `${endpoint}/days`, period }),
    getQueryKey: () => ['availability-days', endpoint, period],
    queryOptions: { enabled, suspense: false }
  });

  return {
    days: data?.days,
    hasFailed: !!error && !isFetching,
    refetch: () => {
      refetch();
    }
  };
};
