import { atom } from 'jotai';
import { equals, isNotNil, uniqBy } from 'ramda';

import { defaultDisplay, type GraphDisplay } from './Display/models';
import {
  maxSelectedMetrics,
  type PerformanceHost,
  type PerformanceMetric,
  type PerformanceService,
  type SavedGraph
} from './models';
import type { Period } from './period';

export const selectedHostsAtom = atom<Array<PerformanceHost>>([]);
export const selectedServicesAtom = atom<Array<PerformanceService>>([]);
export const selectedMetricsAtom = atom<Array<PerformanceMetric>>([]);

/** The colour each drawn metric got, so that the picker swatches match the curves. */
export const metricColorsAtom = atom<Record<number, string>>({});

/** The period of the chart; null until the page resolves the default one, as of the moment it opens. */
export const periodAtom = atom<Period | null>(null);

/**
 * "Analyze trends" stacks fixed periods instead of the chart; periodAtom is left as it was, so that "Back" returns
 * to it.
 */
export const isTrendsViewAtom = atom(false);

/** How the chart is drawn: curve styles, interval and aggregation of the points. */
export const displayAtom = atom<GraphDisplay>(defaultDisplay);

/** Part of the display, so that a saved graph keeps it. */
export const showThresholdsAtom = atom(
  (get) => get(displayAtom).showThresholds,
  (get, set, showThresholds: boolean): void => {
    set(displayAtom, { ...get(displayAtom), showThresholds });
  }
);

/** The saved graph on display, if the chart was opened from one: "Save" then updates it. */
export const currentSavedGraphAtom = atom<SavedGraph | null>(null);

/**
 * Whether every metric of the saved graph on display could be drawn. If not, updating it would drop the others
 * for good: it can only be saved as a new graph.
 */
export const isSavedGraphCompleteAtom = atom(true);

/** Deselects the metrics the API no longer draws for the user. */
export const deselectMetricsDerivedAtom = atom(
  null,
  (get, set, metricIds: Array<number>): void => {
    set(
      selectedMetricsAtom,
      get(selectedMetricsAtom).filter(({ id }) => !metricIds.includes(id))
    );
  }
);

const toggle = <T extends { id: number }>(
  items: Array<T>,
  item: T
): Array<T> =>
  items.some(({ id }) => equals(id, item.id))
    ? items.filter(({ id }) => !equals(id, item.id))
    : [...items, item];

/**
 * Deselecting a host also deselects its services and their metrics: nothing
 * stays drawn that the picker no longer shows.
 */
export const toggleHostDerivedAtom = atom(
  null,
  (get, set, host: PerformanceHost): void => {
    const hosts = toggle(get(selectedHostsAtom), host);
    const hostIds = hosts.map(({ id }) => id);

    set(selectedHostsAtom, hosts);
    set(
      selectedServicesAtom,
      get(selectedServicesAtom).filter(({ hostId }) => hostIds.includes(hostId))
    );
    set(
      selectedMetricsAtom,
      get(selectedMetricsAtom).filter(({ hostId }) => hostIds.includes(hostId))
    );
  }
);

export const toggleServiceDerivedAtom = atom(
  null,
  (get, set, service: PerformanceService): void => {
    const services = toggle(get(selectedServicesAtom), service);
    const serviceIds = services.map(({ id }) => id);

    set(selectedServicesAtom, services);
    set(
      selectedMetricsAtom,
      get(selectedMetricsAtom).filter(({ performanceServiceId }) =>
        serviceIds.includes(performanceServiceId)
      )
    );
  }
);

/** Adding a metric past the API limit is refused: the caller tells the user. */
export const toggleMetricDerivedAtom = atom(
  null,
  (get, set, metric: PerformanceMetric): boolean => {
    const metrics = get(selectedMetricsAtom);
    const isSelected = metrics.some(({ id }) => equals(id, metric.id));

    if (!isSelected && metrics.length >= maxSelectedMetrics) {
      return false;
    }

    set(selectedMetricsAtom, toggle(metrics, metric));

    return true;
  }
);

export const clearSelectionDerivedAtom = atom(null, (_get, set): void => {
  set(currentSavedGraphAtom, null);
  set(displayAtom, defaultDisplay);
  set(isSavedGraphCompleteAtom, true);
  set(selectedHostsAtom, []);
  set(selectedServicesAtom, []);
  set(selectedMetricsAtom, []);
});

export const clearServicesDerivedAtom = atom(null, (_get, set): void => {
  set(selectedServicesAtom, []);
  set(selectedMetricsAtom, []);
});

export const clearMetricsDerivedAtom = atom(null, (_get, set): void => {
  set(selectedMetricsAtom, []);
});

/**
 * Selects a whole service at once, as a link naming a host and a service asks:
 * its host, itself and every metric given.
 */
export const selectServiceWithMetricsDerivedAtom = atom(
  null,
  (
    get,
    set,
    {
      service,
      metrics
    }: { metrics: Array<PerformanceMetric>; service: PerformanceService }
  ): void => {
    const host = { id: service.hostId, name: service.hostName };
    const hosts = get(selectedHostsAtom);
    const services = get(selectedServicesAtom);

    if (!hosts.some(({ id }) => equals(id, host.id))) {
      set(selectedHostsAtom, [...hosts, host]);
    }
    if (!services.some(({ id }) => equals(id, service.id))) {
      set(selectedServicesAtom, [...services, service]);
    }

    const selected = get(selectedMetricsAtom);
    const selectedIds = selected.map(({ id }) => id);
    const added = metrics
      .filter(({ id }) => !selectedIds.includes(id))
      .slice(0, Math.max(0, maxSelectedMetrics - selected.length));

    set(selectedMetricsAtom, [...selected, ...added].filter(isNotNil));
  }
);

/**
 * Replaces the whole selection with the given metrics, as opening a saved graph does: their hosts and services
 * are selected with them, in the order of the metrics.
 */
export const replaceSelectionDerivedAtom = atom(
  null,
  (_get, set, metrics: Array<PerformanceMetric>): void => {
    const kept = metrics.slice(0, maxSelectedMetrics);

    set(
      selectedHostsAtom,
      uniqBy(
        ({ id }) => id,
        kept.map(({ hostId, hostName }) => ({ id: hostId, name: hostName }))
      )
    );
    set(
      selectedServicesAtom,
      uniqBy(
        ({ id }) => id,
        kept.map(
          ({
            performanceServiceId,
            hostId,
            hostName,
            serviceId,
            serviceName
          }) => ({
            hostId,
            hostName,
            id: performanceServiceId,
            name: serviceName,
            serviceId
          })
        )
      )
    );
    set(selectedMetricsAtom, kept);
  }
);
