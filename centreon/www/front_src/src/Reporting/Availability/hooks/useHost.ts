import { membersPageDecoder } from '../api/decoders';
import { getHostServicesEndpoint, getMembersEndpoint } from '../api/endpoints';
import type { NamedResource, PeriodQuery } from '../models';
import { useAvailabilityQuery } from './useAvailabilityQuery';

// Names a host only known by its id, from the URL. Its services do, and unlike
// its report, a user who may only report on services may read them.
export const useHost = ({
  hostId,
  period
}: {
  hostId: number | null;
  period: PeriodQuery;
}): NamedResource | null => {
  const { data } = useAvailabilityQuery({
    decoder: membersPageDecoder,
    endpoint:
      hostId === null
        ? null
        : getMembersEndpoint({
            endpoint: getHostServicesEndpoint(hostId),
            limit: 1,
            page: 1,
            period,
            search: '',
            sortField: 'name',
            sortOrder: 'asc'
          }),
    handledStatusCodes: [404]
  });

  return data?.members[0]?.host ?? null;
};
