import {
  customFetch,
  type ListingModel,
  type ResponseError
} from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useEffect, useRef } from 'react';

import { metricsDecoder, servicesDecoder } from './api/decoders';
import {
  getMetricsEndpoint,
  getServicesByNameEndpoint,
  performanceBaseEndpoint
} from './api/endpoints';
import {
  clearSelectionDerivedAtom,
  replaceSelectionDerivedAtom
} from './atoms';
import type { DeepLink, ServiceName } from './deepLink';
import {
  maxSelectedMetrics,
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
}: ServiceName): Promise<Array<PerformanceMetric>> => {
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

/**
 * Draws the services a link names, in place of the selection, with every metric of them the user may see: see
 * parseDeepLink for the parameters taken. The period of the link is set by the page.
 */
const useDeepLink = ({ services }: DeepLink): void => {
  const isApplied = useRef(false);
  const clearSelection = useSetAtom(clearSelectionDerivedAtom);
  const replaceSelection = useSetAtom(replaceSelectionDerivedAtom);

  useEffect(() => {
    if (isApplied.current || services.length === 0) {
      return;
    }
    isApplied.current = true;

    Promise.all(services.map(fetchMetricsOfService)).then((metrics) => {
      clearSelection();
      replaceSelection(metrics.flat().slice(0, maxSelectedMetrics));
    });
  }, [services, clearSelection, replaceSelection]);
};

export default useDeepLink;
