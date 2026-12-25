import {
  type ListingModel,
  useFetchQuery,
  useRefreshInterval
} from '@centreon/ui';

import { useMemo } from 'react';

import type { GlobalRefreshInterval, Resource } from '../../models';
import { hostsDecoder, metricsDecoder, servicesDecoder } from './api/decoders';
import {
  buildHostsEndpoint,
  buildMetricsEndpoint,
  buildServicesEndpoint
} from './api/endpoints';
import { buildEquipment } from './buildEquipment';
import type {
  Equipment,
  Host,
  PanelOptions,
  Service,
  ServiceMetrics
} from './models';

interface UseEquipmentProps {
  globalRefreshInterval: GlobalRefreshInterval;
  isEnabled: boolean;
  panelOptions: PanelOptions;
  refreshCount?: number;
  resources: Array<Resource>;
  widgetPrefixQuery?: string;
}

interface UseEquipmentState {
  // Undefined until the hosts and their services are read.
  equipment?: Array<Equipment>;
  hasError: boolean;
  isPartial: boolean;
  notShownCount: number;
}

const isTruncated = (listing?: ListingModel<unknown>): boolean =>
  listing !== undefined && listing.meta.total > listing.meta.limit;

export const useEquipment = ({
  globalRefreshInterval,
  isEnabled,
  panelOptions,
  refreshCount,
  resources,
  widgetPrefixQuery
}: UseEquipmentProps): UseEquipmentState => {
  const refetchInterval = useRefreshInterval({
    globalRefreshInterval,
    refreshInterval: panelOptions.refreshInterval,
    refreshIntervalCustom: panelOptions.refreshIntervalCustom
  });
  const queryOptions = { refetchInterval, suspense: false };

  const hosts = useFetchQuery<ListingModel<Host>>({
    decoder: hostsDecoder,
    getEndpoint: () => buildHostsEndpoint(resources),
    getQueryKey: () => [
      widgetPrefixQuery,
      'equipment-hosts',
      JSON.stringify(resources),
      refreshCount
    ],
    queryOptions: { ...queryOptions, enabled: isEnabled },
    useLongCache: true
  });

  const hostIds = hosts.data?.result.map(({ id }) => id) ?? [];
  const areHostsKnown = isEnabled && hostIds.length > 0;

  const services = useFetchQuery<ListingModel<Service>>({
    decoder: servicesDecoder,
    getEndpoint: () => buildServicesEndpoint(hostIds),
    getQueryKey: () => [
      widgetPrefixQuery,
      'equipment-services',
      hostIds,
      refreshCount
    ],
    queryOptions: { ...queryOptions, enabled: areHostsKnown },
    useLongCache: true
  });

  const metrics = useFetchQuery<ListingModel<ServiceMetrics>>({
    decoder: metricsDecoder,
    getEndpoint: () => buildMetricsEndpoint(hostIds),
    getQueryKey: () => [
      widgetPrefixQuery,
      'equipment-metrics',
      hostIds,
      refreshCount
    ],
    queryOptions: { ...queryOptions, enabled: areHostsKnown },
    useLongCache: true
  });

  const { equipmentType, hostTypes } = panelOptions;
  // Not drawn before the metrics are read either: an equipment whose type is
  // recognized would otherwise show no port or disk, then change.
  const areServicesRead =
    hosts.data?.result.length === 0 ||
    (services.data !== undefined &&
      (metrics.data !== undefined || metrics.error !== null));

  const equipment = useMemo(
    () =>
      hosts.data && areServicesRead
        ? buildEquipment({
            equipmentType,
            hosts: hosts.data.result,
            hostTypes,
            serviceMetrics: metrics.data?.result ?? [],
            services: services.data?.result ?? []
          })
        : undefined,
    [
      areServicesRead,
      equipmentType,
      hostTypes,
      hosts.data,
      metrics.data,
      services.data
    ]
  );

  return {
    equipment,
    hasError: [hosts, services, metrics].some(({ error }) => error !== null),
    isPartial: isTruncated(services.data) || isTruncated(metrics.data),
    notShownCount: hosts.data
      ? Math.max(hosts.data.meta.total - hosts.data.result.length, 0)
      : 0
  };
};
