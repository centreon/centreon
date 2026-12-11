import { Divider } from '@mui/material';

import { useSnackbar } from '@centreon/ui';

import { useAtomValue, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { hostsDecoder, metricsDecoder, servicesDecoder } from '../api/decoders';
import {
  getHostsEndpoint,
  getMetricsEndpoint,
  getServicesEndpoint
} from '../api/endpoints';
import {
  clearMetricsDerivedAtom,
  clearSelectionDerivedAtom,
  clearServicesDerivedAtom,
  metricColorsAtom,
  selectedHostsAtom,
  selectedMetricsAtom,
  selectedServicesAtom,
  toggleHostDerivedAtom,
  toggleMetricDerivedAtom,
  toggleServiceDerivedAtom
} from '../atoms';
import {
  type PerformanceHost,
  type PerformanceMetric,
  type PerformanceService,
  pickerPageSize,
  toHostLabel
} from '../models';
import {
  labelHosts,
  labelMetaServices,
  labelMetrics,
  labelSelectHostsFirst,
  labelSelectServicesFirst,
  labelServices,
  labelTooManyMetrics
} from '../translatedLabels';
import PickerList from './PickerList';
import useDebouncedValue from './useDebouncedValue';
import useInfiniteList from './useInfiniteList';

/**
 * The left column of the page: hosts, then the services of the selected hosts, then the metrics of the selected
 * services, each with its own debounced search. Every list comes from the API, which only returns what the user's
 * access rights let them see. Reads and writes the selection atoms; ticking a metric past maxSelectedMetrics is
 * refused with a warning.
 */
const Picker = (): JSX.Element => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();

  const [hostSearch, setHostSearch] = useState('');
  const [serviceSearch, setServiceSearch] = useState('');
  const [metricSearch, setMetricSearch] = useState('');
  const debouncedHostSearch = useDebouncedValue(hostSearch);
  const debouncedServiceSearch = useDebouncedValue(serviceSearch);
  const debouncedMetricSearch = useDebouncedValue(metricSearch);

  const selectedHosts = useAtomValue(selectedHostsAtom);
  const selectedServices = useAtomValue(selectedServicesAtom);
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const metricColors = useAtomValue(metricColorsAtom);
  const toggleHost = useSetAtom(toggleHostDerivedAtom);
  const toggleService = useSetAtom(toggleServiceDerivedAtom);
  const toggleMetric = useSetAtom(toggleMetricDerivedAtom);
  const clearSelection = useSetAtom(clearSelectionDerivedAtom);
  const clearServices = useSetAtom(clearServicesDerivedAtom);
  const clearMetrics = useSetAtom(clearMetricsDerivedAtom);

  // sorted so that the query keys, hence the cache, do not depend on the order of the clicks
  const hostIds = selectedHosts.map(({ id }) => id).sort((a, b) => a - b);
  const serviceIds = selectedServices.map(({ id }) => id).sort((a, b) => a - b);

  const hosts = useInfiniteList<PerformanceHost>({
    decoder: hostsDecoder,
    getEndpoint: (page) =>
      getHostsEndpoint({
        itemsPerPage: pickerPageSize,
        page,
        search: debouncedHostSearch
      }),
    queryKey: ['hosts', debouncedHostSearch]
  });

  const services = useInfiniteList<PerformanceService>({
    decoder: servicesDecoder,
    enabled: hostIds.length > 0,
    getEndpoint: (page) =>
      getServicesEndpoint({
        hostIds,
        itemsPerPage: pickerPageSize,
        page,
        search: debouncedServiceSearch
      }),
    queryKey: ['services', hostIds, debouncedServiceSearch]
  });

  const metrics = useInfiniteList<PerformanceMetric>({
    decoder: metricsDecoder,
    enabled: serviceIds.length > 0,
    getEndpoint: (page) =>
      getMetricsEndpoint({
        itemsPerPage: pickerPageSize,
        page,
        search: debouncedMetricSearch,
        serviceIds
      }),
    queryKey: ['metrics', serviceIds, debouncedMetricSearch]
  });

  const onToggleMetric = (metric: PerformanceMetric): void => {
    if (!toggleMetric(metric)) {
      showWarningMessage(t(labelTooManyMetrics));
    }
  };

  const hasHosts = hostIds.length > 0;
  const hasServices = serviceIds.length > 0;

  return (
    <div className="flex h-full min-h-0 flex-col gap-3">
      <PickerList<PerformanceHost>
        getPrimary={({ name }) => toHostLabel(name, t(labelMetaServices))}
        isFetchingMore={hosts.isFetchingMore}
        isLoading={hosts.isLoading}
        isSelected={({ id }) => hostIds.includes(id)}
        items={hosts.items}
        lastItemRef={hosts.lastItemRef}
        onClear={clearSelection}
        onSearchChange={setHostSearch}
        onToggle={toggleHost}
        search={hostSearch}
        selectedCount={selectedHosts.length}
        title={labelHosts}
      />
      <Divider />
      <PickerList<PerformanceService>
        disabledLabel={labelSelectHostsFirst}
        getPrimary={({ name }) => name}
        // the host is only worth repeating when several are selected
        getSecondary={({ hostName }) =>
          selectedHosts.length > 1
            ? toHostLabel(hostName, t(labelMetaServices))
            : undefined
        }
        isDisabled={!hasHosts}
        isFetchingMore={services.isFetchingMore}
        isLoading={services.isLoading}
        isSelected={({ id }) => serviceIds.includes(id)}
        items={services.items}
        lastItemRef={services.lastItemRef}
        onClear={clearServices}
        onSearchChange={setServiceSearch}
        onToggle={toggleService}
        search={serviceSearch}
        selectedCount={selectedServices.length}
        title={labelServices}
      />
      <Divider />
      <PickerList<PerformanceMetric>
        disabledLabel={labelSelectServicesFirst}
        getPrimary={({ name, unit }) => (unit ? `${name} (${unit})` : name)}
        getSecondary={({ hostName, serviceName }) =>
          selectedServices.length > 1
            ? `${toHostLabel(hostName, t(labelMetaServices))} · ${serviceName}`
            : undefined
        }
        isDisabled={!hasServices}
        isFetchingMore={metrics.isFetchingMore}
        isLoading={metrics.isLoading}
        isSelected={({ id }) =>
          selectedMetrics.some((metric) => metric.id === id)
        }
        items={metrics.items}
        lastItemRef={metrics.lastItemRef}
        onClear={clearMetrics}
        onSearchChange={setMetricSearch}
        onToggle={onToggleMetric}
        renderAdornment={({ id }) => (
          <span
            aria-hidden
            className="inline-block h-1 w-3 shrink-0 rounded-sm"
            style={{ backgroundColor: metricColors[id] ?? 'transparent' }}
          />
        )}
        search={metricSearch}
        selectedCount={selectedMetrics.length}
        title={labelMetrics}
      />
    </div>
  );
};

export default Picker;
