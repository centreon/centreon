import { type ListingModel, useFetchQuery } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { isNil } from 'ramda';
import { useEffect, useMemo, useRef } from 'react';

import { metricsDecoder, servicesDecoder } from './api/decoders';
import {
  getMetricsEndpoint,
  getServicesByNameEndpoint,
  performanceBaseEndpoint
} from './api/endpoints';
import { selectServiceWithMetricsDerivedAtom } from './atoms';
import {
  maxSelectedMetrics,
  type PerformanceMetric,
  type PerformanceService
} from './models';

/**
 * "?host=<name>&service=<name>" selects that service and draws every metric of
 * it the user may see. Names are matched exactly; an unknown or hidden service
 * selects nothing, as the API answers alike for both.
 */
const useDeepLink = (): void => {
  // Pages are routed on the pathname alone: the query string is only in window.location.
  const searchParams = useMemo(
    () => new URLSearchParams(window.location.search),
    []
  );
  const hostName = searchParams.get('host') ?? '';
  const serviceName = searchParams.get('service') ?? '';
  const isRequested = hostName !== '' && serviceName !== '';
  const isApplied = useRef(false);
  const selectServiceWithMetrics = useSetAtom(
    selectServiceWithMetricsDerivedAtom
  );

  const { data: services } = useFetchQuery<ListingModel<PerformanceService>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: servicesDecoder,
    getEndpoint: () => getServicesByNameEndpoint({ hostName, serviceName }),
    getQueryKey: () => [
      'performance-graphs',
      'deep-link',
      hostName,
      serviceName
    ],
    queryOptions: { enabled: isRequested }
  });

  const service = services?.result.find(
    ({ hostName: host, name }) => host === hostName && name === serviceName
  );

  const { data: metrics } = useFetchQuery<ListingModel<PerformanceMetric>>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: metricsDecoder,
    getEndpoint: () =>
      getMetricsEndpoint({
        itemsPerPage: 100,
        search: '',
        serviceIds: service ? [service.id] : []
      }),
    getQueryKey: () => ['performance-graphs', 'deep-link-metrics', service?.id],
    queryOptions: { enabled: !isNil(service) }
  });

  useEffect(() => {
    if (isApplied.current || isNil(service) || isNil(metrics)) {
      return;
    }
    isApplied.current = true;
    selectServiceWithMetrics({
      metrics: metrics.result.slice(0, maxSelectedMetrics),
      service
    });
  }, [service, metrics, selectServiceWithMetrics]);
};

export default useDeepLink;
