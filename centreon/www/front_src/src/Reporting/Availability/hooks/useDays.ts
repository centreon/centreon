import { useFetchQuery } from '@centreon/ui';

import { daysDecoder } from '../api/decoders';
import { availabilityBaseEndpoint, withPeriod } from '../api/endpoints';
import type { DayAvailability, PeriodQuery } from '../models';

// The archived reporting days of a report, oldest first.
export const useDays = ({
  endpoint,
  period
}: {
  endpoint: string;
  period: PeriodQuery;
}): { days?: Array<DayAvailability>; isLoading: boolean } => {
  const { data, isLoading } = useFetchQuery({
    baseEndpoint: availabilityBaseEndpoint,
    decoder: daysDecoder,
    getEndpoint: () => withPeriod({ endpoint: `${endpoint}/days`, period }),
    getQueryKey: () => ['availability-days', endpoint, period],
    queryOptions: { suspense: false }
  });

  return { days: data?.days, isLoading };
};
