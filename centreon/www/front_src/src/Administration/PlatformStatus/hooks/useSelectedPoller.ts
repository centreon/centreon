import {
  getUrlQueryParameters,
  setUrlQueryParameters,
  useFetchQuery
} from '@centreon/ui';

import { useState } from 'react';

import { pollersDecoder } from '../api/decoders';
import {
  getPollersEndpoint,
  platformStatusBaseEndpoint
} from '../api/endpoints';
import type { Poller } from '../models';

interface SelectedPollerState {
  hasFailed: boolean;
  hasNoPoller: boolean;
  // null until the pollers are known, when the URL names none
  id: number | null;
  poller: Poller | null;
  refetch: () => void;
  select: (poller: Poller) => void;
}

const getPollerIdOfUrl = (): number | null => {
  try {
    const { poller } = getUrlQueryParameters<{ poller?: unknown }>();

    return Number.isInteger(poller) && Number(poller) > 0
      ? Number(poller)
      : null;
  } catch {
    // a value that is no JSON, typed by hand
    return null;
  }
};

// The poller to show the status of: the one of the URL, else this server, else
// the first the user may see.
export const useSelectedPoller = (endpoint: string): SelectedPollerState => {
  const [idOfUrl] = useState(getPollerIdOfUrl);
  const [selected, setSelected] = useState<Poller | null>(null);
  const { data, error, isFetching, refetch } = useFetchQuery<{
    result: Array<Poller>;
  }>({
    baseEndpoint: platformStatusBaseEndpoint,
    decoder: pollersDecoder,
    getEndpoint: () => getPollersEndpoint(endpoint)({ page: 1 }),
    getQueryKey: () => ['platform-status-default-poller', endpoint],
    queryOptions: {
      enabled: idOfUrl === null && selected === null,
      suspense: false
    }
  });

  const pollers = data?.result ?? [];
  const defaultPoller =
    pollers.find(({ isLocal }) => isLocal) ?? pollers[0] ?? null;
  const poller = selected ?? (idOfUrl === null ? defaultPoller : null);

  return {
    hasFailed: !!error && !isFetching,
    hasNoPoller: data !== undefined && !error && pollers.length === 0,
    id: poller?.id ?? idOfUrl,
    poller,
    refetch: () => {
      refetch();
    },
    select: (newPoller) => {
      setSelected(newPoller);
      setUrlQueryParameters([{ name: 'poller', value: newPoller.id }]);
    }
  };
};
