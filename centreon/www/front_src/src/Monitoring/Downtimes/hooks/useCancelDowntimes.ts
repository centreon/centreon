import { useBatchDelete } from '../../shared/hooks/useBatchDelete';
import { useRefreshListing } from '../../shared/hooks/useRefreshListing';
import { getDowntimeEndpoint } from '../api/endpoints';
import {
  labelCancellationRequested,
  labelNoCancellationDone,
  labelNoLongerVisible,
  labelSomeCancellationsFailed
} from '../translatedLabels';
import { downtimesQueryKey } from './useDowntimes';

const labels = {
  done: labelCancellationRequested,
  noneDone: labelNoCancellationDone,
  someFailed: labelSomeCancellationsFailed
};

interface UseCancelDowntimesState {
  // Resolves with the ids whose cancellation failed but may succeed if asked
  // again.
  cancelDowntimes: (ids: Array<number>) => Promise<Array<number>>;
  isMutating: boolean;
}

// Cancelling is deleting the downtime from the API: one request per downtime,
// sent together. A 404 is not a cancellation: the API answers it when the
// user no longer sees the downtime, which may still run, and sends nothing to
// the engine. The listing is refreshed whatever happened, as even a partial
// failure changed downtimes: see useRefreshListing.
export const useCancelDowntimes = (): UseCancelDowntimesState => {
  const refreshDowntimes = useRefreshListing(downtimesQueryKey);

  const { deleteItems, isMutating } = useBatchDelete({
    getEndpoint: getDowntimeEndpoint,
    labels,
    notFoundReason: labelNoLongerVisible,
    onSettled: refreshDowntimes
  });

  return { cancelDowntimes: deleteItems, isMutating };
};
