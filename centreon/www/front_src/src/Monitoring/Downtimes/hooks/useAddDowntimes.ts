import type { ResponseError } from '@centreon/ui';

import { useAddItems } from '../../shared/hooks/useAddItems';
import { downtimesEndpoint } from '../api/endpoints';
import type { AddDowntimesPayload } from '../models';
import { downtimesQueryKey } from './useDowntimes';

interface UseAddDowntimesState {
  // Resolves with the error, or null when the request was accepted.
  addDowntimes: (payload: AddDowntimesPayload) => Promise<ResponseError | null>;
  isMutating: boolean;
}

// A 422 names the fields it refuses: the form reports it on them.
export const useAddDowntimes = (): UseAddDowntimesState => {
  const { add, isMutating } = useAddItems<AddDowntimesPayload>({
    endpoint: downtimesEndpoint,
    queryKey: downtimesQueryKey,
    reportedStatuses: [422]
  });

  return { addDowntimes: add, isMutating };
};
