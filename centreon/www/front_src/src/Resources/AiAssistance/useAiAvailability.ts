import { useFetchQuery } from '@centreon/ui';

import { newKernelBaseEndpoint } from '../../api/endpoint';
import { aiAvailabilityDecoder } from './api/decoders';
import { aiAvailabilityEndpoint } from './api/endpoints';
import { AiAvailability } from './models';

export interface AiAvailabilityState {
  // an AI provider is enabled: the features are usable
  isAvailable: boolean;
  // a provider is enabled: the features are shown
  // (otherwise they are hidden entirely)
  isConfigured: boolean;
}

export const useAiAvailability = (): AiAvailabilityState => {
  const { data } = useFetchQuery<AiAvailability>({
    baseEndpoint: newKernelBaseEndpoint,
    decoder: aiAvailabilityDecoder,
    getEndpoint: () => aiAvailabilityEndpoint,
    getQueryKey: () => ['aiAvailability'],
    httpCodesBypassErrorSnackbar: [401, 403, 404],
    queryOptions: {
      // re-check when the user comes back to the tab, so a provider being
      // enabled/disabled is reflected without a full reload; the short stale
      // time avoids refetching on quick switches
      refetchOnWindowFocus: true,
      staleTime: 60_000
    }
  });

  return {
    isAvailable: data?.isAvailable ?? false,
    isConfigured: data?.isAvailable ?? false
  };
};
