import { Method, type ResponseError, useMutationQuery } from '@centreon/ui';

import { synchronizationSummaryDecoder } from '../api/decoders';
import {
  imagesBaseEndpoint,
  sameSiteHeader,
  synchronizationEndpoint
} from '../api/endpoints';
import type { SynchronizationSummary } from '../models';
import { useRefreshImages } from './useRefreshImages';

interface SynchronizeState {
  isMutating: boolean;
  // Resolves with what changed, or null when it failed: the request reports
  // its own failure.
  synchronize: () => Promise<SynchronizationSummary | null>;
}

// Scans the image folders on the server and brings the database in line.
export const useSynchronize = (): SynchronizeState => {
  const refresh = useRefreshImages();

  const { isMutating, mutateAsync } = useMutationQuery<
    SynchronizationSummary,
    undefined
  >({
    baseEndpoint: imagesBaseEndpoint,
    decoder: synchronizationSummaryDecoder,
    fetchHeaders: { [sameSiteHeader.name]: sameSiteHeader.value },
    getEndpoint: () => synchronizationEndpoint,
    method: Method.POST
  });

  const synchronize = async (): Promise<SynchronizationSummary | null> => {
    const response = await mutateAsync({});
    refresh();

    return (response as ResponseError | null)?.isError
      ? null
      : (response as SynchronizationSummary);
  };

  return { isMutating, synchronize };
};
