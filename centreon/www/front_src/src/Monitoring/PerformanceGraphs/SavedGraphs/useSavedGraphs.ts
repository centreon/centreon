import { useFetchQuery } from '@centreon/ui';

import { useQueryClient } from '@tanstack/react-query';

import { savedGraphsDecoder } from '../api/decoders';
import { performanceBaseEndpoint, savedGraphsEndpoint } from '../api/endpoints';
import type { SavedGraph } from '../models';

const savedGraphsQueryKey = ['performance-graphs', 'saved-graphs'];

interface SavedGraphs {
  isLoading: boolean;
  refresh: () => void;
  savedGraphs: Array<SavedGraph>;
}

/** The saved graphs of the logged-in user: nobody else's are ever listed. */
const useSavedGraphs = (): SavedGraphs => {
  const queryClient = useQueryClient();
  const { data, isLoading } = useFetchQuery<{ member: Array<SavedGraph> }>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: savedGraphsDecoder,
    getEndpoint: () => savedGraphsEndpoint,
    getQueryKey: () => savedGraphsQueryKey
  });

  return {
    isLoading,
    refresh: (): void => {
      queryClient.invalidateQueries({ queryKey: savedGraphsQueryKey });
    },
    savedGraphs: data?.member ?? []
  };
};

export default useSavedGraphs;
