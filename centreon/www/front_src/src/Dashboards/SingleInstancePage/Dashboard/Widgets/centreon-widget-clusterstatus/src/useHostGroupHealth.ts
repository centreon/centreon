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
  ignoreHandledProblems: boolean;
  isEnabled: boolean;
  panelOptions: PanelOptions;
  refreshCount: number;
  widgetPrefixQuery: string;
}

interface UseHostGroupHealthState {
  hasError: boolean;
  hostGroups?: Array<HostGroupHealth>;
  isLoading: boolean;
}

export const useHostGroupHealth = ({
  globalRefreshInterval,
  hostGroupIds,
  ignoreHandledProblems,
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

  const { data, error, isLoading } = useFetchQuery<Array<HostGroupHealth>>({
    baseEndpoint: hostGroupHealthBaseEndpoint,
    decoder: hostGroupHealthListDecoder,
    getEndpoint: () =>
      buildHostGroupHealthEndpoint({ hostGroupIds, ignoreHandledProblems }),
    getQueryKey: () => [
      widgetPrefixQuery,
      'clusterstatus',
      hostGroupIds,
      ignoreHandledProblems,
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
    hostGroups: data,
    isLoading
  };
};
