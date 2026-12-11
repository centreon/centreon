import {
  customFetch,
  type ListingModel,
  type ResponseError
} from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useEffect, useRef } from 'react';

import { hostsDecoder, metricsDecoder, servicesDecoder } from './api/decoders';
import {
  getHostsEndpoint,
  getMetricsEndpoint,
  getMetricsPageEndpoint,
  getServicesByNameEndpoint,
  maxItemsPerPage,
  performanceBaseEndpoint
} from './api/endpoints';
import {
  clearSelectionDerivedAtom,
  replaceSelectionDerivedAtom
} from './atoms';
import type { DeepLink, ResourceName } from './deepLink';
import {
  maxSelectedMetrics,
  type PerformanceHost,
  type PerformanceMetric,
  type PerformanceService
} from './models';

const isError = <T>(value: T | ResponseError): value is ResponseError =>
  (value as ResponseError).isError === true;

/**
 * Every metric of the service of that exact name the user may see. An unknown or hidden service has none, as the
 * API answers alike for both.
 */
const fetchMetricsOfService = async ({
  hostName,
  serviceName
}: Required<ResourceName>): Promise<Array<PerformanceMetric>> => {
  const services = await customFetch<ListingModel<PerformanceService>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: servicesDecoder,
    endpoint: getServicesByNameEndpoint({ hostName, serviceName })
  });
  const service = isError(services)
    ? undefined
    : services.result.find(
        (item) => item.hostName === hostName && item.name === serviceName
      );
  if (!service) {
    return [];
  }

  const metrics = await customFetch<ListingModel<PerformanceMetric>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: metricsDecoder,
    endpoint: getMetricsEndpoint({
      itemsPerPage: 100,
      search: '',
      serviceIds: [service.id]
    })
  });

  return isError(metrics) ? [] : metrics.result;
};

/** Every metric of the host of that exact name the user may see, as many as a chart draws. */
const fetchMetricsOfHost = async (
  hostName: string
): Promise<Array<PerformanceMetric>> => {
  const hosts = await customFetch<ListingModel<PerformanceHost>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: hostsDecoder,
    endpoint: getHostsEndpoint({ itemsPerPage: 100, search: hostName })
  });
  const host = isError(hosts)
    ? undefined
    : hosts.result.find(({ name }) => name === hostName);
  if (!host) {
    return [];
  }

  const metrics: Array<PerformanceMetric> = [];
  for (
    let page = 1;
    metrics.length < maxSelectedMetrics &&
    page <= Math.ceil(maxSelectedMetrics / maxItemsPerPage);
    page += 1
  ) {
    const listing = await customFetch<ListingModel<PerformanceMetric>>({
      baseEndpoint: performanceBaseEndpoint,
      decoder: metricsDecoder,
      endpoint: getMetricsPageEndpoint({ hostIds: [host.id], page })
    });
    if (isError(listing)) {
      break;
    }
    metrics.push(...listing.result);
    if (listing.result.length < maxItemsPerPage) {
      break;
    }
  }

  return metrics;
};

const fetchMetricsOf = ({
  hostName,
  serviceName
}: ResourceName): Promise<Array<PerformanceMetric>> =>
  serviceName
    ? fetchMetricsOfService({ hostName, serviceName })
    : fetchMetricsOfHost(hostName);

/**
 * Draws the hosts and services a link names, in place of the selection, with every metric of them the user may see: see
 * parseDeepLink for the parameters taken. The period of the link is set by the page.
 */
const useDeepLink = ({ resources }: DeepLink): void => {
  const isApplied = useRef(false);
  const clearSelection = useSetAtom(clearSelectionDerivedAtom);
  const replaceSelection = useSetAtom(replaceSelectionDerivedAtom);

  useEffect(() => {
    if (isApplied.current || resources.length === 0) {
      return;
    }
    isApplied.current = true;

    Promise.all(resources.map(fetchMetricsOf)).then((metrics) => {
      clearSelection();
      replaceSelection(metrics.flat().slice(0, maxSelectedMetrics));
    });
  }, [resources, clearSelection, replaceSelection]);
};

export default useDeepLink;
