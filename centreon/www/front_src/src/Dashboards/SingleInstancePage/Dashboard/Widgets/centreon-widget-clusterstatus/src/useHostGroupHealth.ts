import { useFetchQuery, useRefreshInterval } from '@centreon/ui';

import type { GlobalRefreshInterval } from '../../models';
import { hostGroupHealthListDecoder } from './api/decoders';
import {
  buildHostGroupHealthEndpoint,
  hostGroupHealthBaseEndpoint
} from './api/endpoints';
import type { HostGroupHealth, PanelOptions } from './models';

interface UseHostGroupHealthProps {
  globalRefreshInterval: GlobalRefreshInterval;
  hostGroupIds: Array<number>;
  isEnabled: boolean;
  panelOptions: PanelOptions;
  refreshCount: number;
  widgetPrefixQuery: string;
}

interface UseHostGroupHealthState {
  hasError: boolean;
  hostGroups?: Array<HostGroupHealth>;
}

export const useHostGroupHealth = ({
  globalRefreshInterval,
  hostGroupIds,
  isEnabled,
  panelOptions,
  refreshCount,
  widgetPrefixQuery
}: UseHostGroupHealthProps): UseHostGroupHealthState => {
  const refetchInterval = useRefreshInterval({
    globalRefreshInterval,
    refreshInterval: panelOptions.refreshInterval,
    refreshIntervalCustom: panelOptions.refreshIntervalCustom
  });

  const { data, error } = useFetchQuery<Array<HostGroupHealth>>({
    baseEndpoint: hostGroupHealthBaseEndpoint,
    decoder: hostGroupHealthListDecoder,
    getEndpoint: () => buildHostGroupHealthEndpoint({ hostGroupIds }),
    getQueryKey: () => [
      widgetPrefixQuery,
      'clusterstatus',
      hostGroupIds,
      refreshCount
    ],
    queryOptions: {
      enabled: isEnabled,
      refetchInterval,
      suspense: false
    },
    useLongCache: true
  });

  return {
    hasError: error !== null,
    hostGroups: data
  };
};
