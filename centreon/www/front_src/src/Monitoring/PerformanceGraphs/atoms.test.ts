import { createStore } from 'jotai';

import {
  clearSelectionDerivedAtom,
  currentSavedGraphAtom,
  replaceSelectionDerivedAtom,
  selectedHostsAtom,
  selectedMetricsAtom,
  selectedServicesAtom,
  toggleHostDerivedAtom,
  toggleMetricDerivedAtom,
  toggleServiceDerivedAtom
} from './atoms';
import { maxSelectedMetrics, type PerformanceMetric } from './models';

const hostA = { id: 1, name: 'srv-a' };
const hostB = { id: 2, name: 'srv-b' };
const pingOnA = {
  hostId: 1,
  hostName: 'srv-a',
  id: 11,
  name: 'Ping',
  serviceId: 5
};
const pingOnB = {
  hostId: 2,
  hostName: 'srv-b',
  id: 21,
  name: 'Ping',
  serviceId: 5
};

const metricOf = (service: typeof pingOnA, id: number): PerformanceMetric => ({
  hostId: service.hostId,
  hostName: service.hostName,
  id,
  name: `metric-${id}`,
  performanceServiceId: service.id,
  serviceId: service.serviceId,
  serviceName: service.name,
  unit: 'ms'
});

describe('selection atoms', () => {
  it('deselecting a host deselects its services and their metrics only', () => {
    const store = createStore();
    store.set(toggleHostDerivedAtom, hostA);
    store.set(toggleHostDerivedAtom, hostB);
    store.set(toggleServiceDerivedAtom, pingOnA);
    store.set(toggleServiceDerivedAtom, pingOnB);
    store.set(toggleMetricDerivedAtom, metricOf(pingOnA, 100));
    store.set(toggleMetricDerivedAtom, metricOf(pingOnB, 200));

    store.set(toggleHostDerivedAtom, hostA);

    expect(store.get(selectedHostsAtom)).toEqual([hostB]);
    expect(store.get(selectedServicesAtom)).toEqual([pingOnB]);
    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([200]);
  });

  it('deselecting a service deselects its metrics only, even when another host shares its service id', () => {
    const store = createStore();
    store.set(toggleServiceDerivedAtom, pingOnA);
    store.set(toggleServiceDerivedAtom, pingOnB);
    store.set(toggleMetricDerivedAtom, metricOf(pingOnA, 100));
    store.set(toggleMetricDerivedAtom, metricOf(pingOnB, 200));

    store.set(toggleServiceDerivedAtom, pingOnA);

    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([200]);
  });

  it('refuses a metric past the limit the API accepts', () => {
    const store = createStore();
    store.set(
      selectedMetricsAtom,
      Array.from({ length: maxSelectedMetrics }, (_, index) =>
        metricOf(pingOnA, index + 1)
      )
    );

    expect(store.set(toggleMetricDerivedAtom, metricOf(pingOnA, 9999))).toBe(
      false
    );
    expect(store.get(selectedMetricsAtom)).toHaveLength(maxSelectedMetrics);
    // deselecting is always allowed
    expect(store.set(toggleMetricDerivedAtom, metricOf(pingOnA, 1))).toBe(true);
  });
});

describe('replaceSelectionDerivedAtom', () => {
  it('selects the hosts and services of the metrics, in their order', () => {
    const store = createStore();
    store.set(selectedHostsAtom, [{ id: 99, name: 'previous' }]);

    store.set(replaceSelectionDerivedAtom, [
      metricOf(pingOnB, 210),
      metricOf(pingOnA, 110),
      metricOf(pingOnB, 211)
    ]);

    expect(store.get(selectedHostsAtom)).toEqual([hostB, hostA]);
    expect(store.get(selectedServicesAtom)).toEqual([pingOnB, pingOnA]);
    expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([
      210, 110, 211
    ]);
  });

  it('keeps no more metrics than the API draws', () => {
    const store = createStore();

    store.set(
      replaceSelectionDerivedAtom,
      Array.from({ length: maxSelectedMetrics + 5 }, (_, index) =>
        metricOf(pingOnA, index + 1)
      )
    );

    expect(store.get(selectedMetricsAtom)).toHaveLength(maxSelectedMetrics);
  });
});

describe('clearSelectionDerivedAtom', () => {
  it('forgets the saved graph on display', () => {
    const store = createStore();
    store.set(currentSavedGraphAtom, {
      customPeriod: null,
      display: null,
      id: 1,
      metricIds: [110],
      name: 'Saved',
      timePeriod: null
    });

    store.set(clearSelectionDerivedAtom);

    expect(store.get(currentSavedGraphAtom)).toBeNull();
  });
});
