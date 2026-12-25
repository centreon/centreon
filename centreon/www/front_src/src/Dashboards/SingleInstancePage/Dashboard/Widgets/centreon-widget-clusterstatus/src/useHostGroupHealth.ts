import { useFetchQuery, useRefreshInterval } from '@centreon/ui';

import { equals } from 'ramda';
import { useState } from 'react';

import type { GlobalRefreshInterval } from '../../models';
import { getWidgetEndpoint } from '../../utils';
import { hostGroupHealthListDecoder } from './api/decoders';
import {
  buildHostGroupHealthEndpoint,
  hostGroupHealthBaseEndpoint
} from './api/endpoints';
import type { HostGroupHealth, PanelOptions } from './models';

interface UseHostGroupHealthProps {
  dashboardId: number | string;
  globalRefreshInterval: GlobalRefreshInterval;
  hostGroupIds: Array<number>;
  ignoreHandledProblems: boolean;
  isEnabled: boolean;
  isOnPublicPage: boolean;
  panelOptions: PanelOptions;
  playlistHash?: string;
  refreshCount: number;
  widgetId: string;
  widgetPrefixQuery: string;
}

export interface HostGroupHealthError {
  message: string;
  // 0 when Centreon could not be reached
  statusCode: number;
}

interface UseHostGroupHealthState {
  // The last request's failure, null once a request succeeds.
  error: HostGroupHealthError | null;
  // Undefined until a response answers the current host groups and options.
  hostGroups?: Array<HostGroupHealth>;
  isLoading: boolean;
  lastLoadedAt?: Date;
  // In milliseconds; false when no refresh is expected: refreshed by hand
  // only, or not read at all (out of view).
  refreshInterval: number | false;
}

interface LastSuccess {
  data: Array<HostGroupHealth>;
  // dataUpdatedAt of the answer, in milliseconds
  loadedAt: number;
  request: [Array<number>, boolean];
}

export const useHostGroupHealth = ({
  dashboardId,
  globalRefreshInterval,
  hostGroupIds,
  ignoreHandledProblems,
  isEnabled,
  isOnPublicPage,
  panelOptions,
  playlistHash,
  refreshCount,
  widgetId,
  widgetPrefixQuery
}: UseHostGroupHealthProps): UseHostGroupHealthState => {
  const refetchInterval = useRefreshInterval({
    globalRefreshInterval,
    refreshInterval: panelOptions.refreshInterval,
    refreshIntervalCustom: panelOptions.refreshIntervalCustom
  });

  const isPublic = isOnPublicPage && Boolean(playlistHash);

  const { data, error, isLoading, isSuccess, dataUpdatedAt } = useFetchQuery<
    Array<HostGroupHealth>
  >({
    // The public endpoint is served under ./api/latest, the default.
    baseEndpoint: isPublic ? undefined : hostGroupHealthBaseEndpoint,
    decoder: hostGroupHealthListDecoder,
    getEndpoint: () =>
      getWidgetEndpoint({
        dashboardId,
        defaultEndpoint: buildHostGroupHealthEndpoint({
          hostGroupIds,
          ignoreHandledProblems
        }),
        isOnPublicPage,
        playlistHash,
        widgetId
      }),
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

  // useFetchQuery keeps the last data of any request, and resolves an error
  // as data: remember which request the data answers, and when. An identical
  // refetch keeps the same data, so its time comes from dataUpdatedAt.
  const [lastSuccess, setLastSuccess] = useState<LastSuccess | undefined>();
  const request: [Array<number>, boolean] = [
    hostGroupIds,
    ignoreHandledProblems
  ];
  const hasError = error !== null;
  const success =
    isSuccess &&
    !hasError &&
    data !== undefined &&
    (lastSuccess?.loadedAt !== dataUpdatedAt ||
      lastSuccess.data !== data ||
      !equals(lastSuccess.request, request))
      ? { data, loadedAt: dataUpdatedAt, request }
      : lastSuccess;

  if (success !== lastSuccess) {
    setLastSuccess(success);
  }

  const answer = equals(success?.request, request) ? success : undefined;

  return {
    error: error
      ? { message: error.message, statusCode: error.statusCode }
      : null,
    hostGroups: answer?.data,
    isLoading,
    lastLoadedAt: answer ? new Date(answer.loadedAt) : undefined,
    refreshInterval: isEnabled ? refetchInterval : false
  };
};
