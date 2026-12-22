import { daysDecoder } from '../api/decoders';
import { withPeriod } from '../api/endpoints';
import type { DayAvailability, PeriodQuery } from '../models';
import { useAvailabilityQuery } from './useAvailabilityQuery';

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
  const { data, hasFailed, refetch } = useAvailabilityQuery({
    decoder: daysDecoder,
    endpoint: enabled
      ? withPeriod({ endpoint: `${endpoint}/days`, period })
      : null
  });

  return { days: data?.days, hasFailed, refetch };
};
