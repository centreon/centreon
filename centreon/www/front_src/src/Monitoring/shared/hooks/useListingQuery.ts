import { type ListingModel, useFetchQuery } from '@centreon/ui';

import type { QueryKey } from '@tanstack/react-query';
import type { JsonDecoder } from 'ts.data.json';

import { monitoringBaseEndpoint } from '../api/endpoints';

// Listings change as the engines apply commands and as time passes: they are
// polled while the page is shown.
const refreshIntervalMs = 15_000;

interface Props<Item> {
  decoder: JsonDecoder.Decoder<ListingModel<Item>>;
  // False holds the request back, as long as what it depends on is not known.
  enabled?: boolean;
  getEndpoint: () => string;
  // Every value the request depends on, after the listing's name.
  queryKey: QueryKey;
}

export interface ListingQueryState<Item> {
  // The rows of the last successful request, kept while another loads or
  // after a poll fails. Left out after a failure for other filters, sort or
  // page than those rows answer.
  data?: ListingModel<Item>;
  // The latest request failed.
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
}

interface Answer<Item> {
  // The request the rows answer.
  key: string;
  listing: ListingModel<Item>;
}

export const useListingQuery = <Item>({
  decoder,
  enabled = true,
  getEndpoint,
  queryKey
}: Props<Item>): ListingQueryState<Item> => {
  const key = JSON.stringify(queryKey);

  const { data, error, isFetching, isLoading } = useFetchQuery<Answer<Item>>({
    baseEndpoint: monitoringBaseEndpoint,
    // Each answer carries its request: the hook hands back the last
    // successful one whatever was asked since.
    decoder: decoder.map((listing) => ({ key, listing })),
    getEndpoint,
    getQueryKey: () => queryKey,
    queryOptions: {
      enabled,
      refetchInterval: refreshIntervalMs,
      suspense: false
    }
  });

  const hasFailed = !!error;
  const answersAnotherRequest = data?.key !== key;

  return {
    data: hasFailed && answersAnotherRequest ? undefined : data?.listing,
    hasFailed,
    isFetching,
    isLoading
  };
};
