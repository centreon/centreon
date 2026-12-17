import { useAtomValue } from 'jotai';

import {
  type ListingQueryState,
  useListingQuery
} from '../../shared/hooks/useListingQuery';
import { downtimesListDecoder } from '../api/decoders';
import { getDowntimesEndpoint } from '../api/endpoints';
import {
  filtersAtom,
  limitAtom,
  pageAtom,
  sortFieldAtom,
  sortOrderAtom
} from '../atoms';
import type { Downtime } from '../models';

export const downtimesQueryKey = 'monitoring-downtimes';

interface Props {
  // False holds the request back, while the filters are about to change.
  enabled: boolean;
}

export const useDowntimes = ({
  enabled
}: Props): ListingQueryState<Downtime> => {
  const filters = useAtomValue(filtersAtom);
  const page = useAtomValue(pageAtom);
  const limit = useAtomValue(limitAtom);
  const sortField = useAtomValue(sortFieldAtom);
  const sortOrder = useAtomValue(sortOrderAtom);

  return useListingQuery<Downtime>({
    decoder: downtimesListDecoder,
    enabled,
    getEndpoint: () =>
      getDowntimesEndpoint({ filters, limit, page, sortField, sortOrder }),
    queryKey: [downtimesQueryKey, filters, page, limit, sortField, sortOrder]
  });
};
