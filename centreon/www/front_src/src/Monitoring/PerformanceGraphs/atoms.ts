/**
 * Client state of the Performance graphs page. The atoms live in the default Jotai store, not in a Provider of the
 * page, so the selection, display and period survive navigating away and back within the application.
 */
import { atom } from 'jotai';
import { equals, uniqBy } from 'ramda';

import { defaultDisplay, type GraphDisplay } from './Display/models';
import {
  maxSelectedMetrics,
  type PerformanceHost,
  type PerformanceMetric,
  type PerformanceService,
  type SavedGraph
} from './models';
import type { Period } from './period';

/** Hosts ticked in the first picker column: they scope the services listed. */
export const selectedHostsAtom = atom<Array<PerformanceHost>>([]);
/** Host/service pairs ticked in the second column: they scope the metrics listed. */
export const selectedServicesAtom = atom<Array<PerformanceService>>([]);
/** The metrics the chart draws, in the order they were picked, which is also the order of the curves. */
export const selectedMetricsAtom = atom<Array<PerformanceMetric>>([]);

/** The colour of each drawn curve by metric id, published by the chart so that the picker swatches match it. */
export const metricColorsAtom = atom<Record<number, string>>({});

/**
 * The period of the chart. Null until the page opens for the first time and resolves the default one; `id` tells a
 * relative period, re-resolved as of now on each visit, from a fixed range.
 */
export const periodAtom = atom<Period | null>(null);

/**
 * Whether "Analyze trends" replaces the chart with the same metrics over four fixed periods. periodAtom is left
 * untouched so that "Back" returns to the period the user had.
 */
export const isTrendsViewAtom = atom(false);

/** How the chart is drawn: curve styles, sampling interval and aggregation; saved with a graph. */
export const displayAtom = atom<GraphDisplay>(defaultDisplay);

/** The thresholds switch, stored inside displayAtom rather than on its own so that a saved graph keeps it. */
export const showThresholdsAtom = atom(
  (get) => get(displayAtom).showThresholds,
  (get, set, showThresholds: boolean): void => {
    set(displayAtom, { ...get(displayAtom), showThresholds });
  }
);

/** The saved graph on display, if the chart was opened from one: "Save" then updates it instead of creating one. */
export const currentSavedGraphAtom = atom<SavedGraph | null>(null);

/**
 * Whether every metric of the saved graph on display could be drawn. If not, updating it would drop the others
 * for good: it can only be saved as a new graph.
 */
export const isSavedGraphCompleteAtom = atom(true);

/** Deselects the given metrics, which the API reported as deleted or no longer granted to the user. */
export const deselectMetricsDerivedAtom = atom(
  null,
  (get, set, metricIds: Array<number>): void => {
    set(
      selectedMetricsAtom,
      get(selectedMetricsAtom).filter(({ id }) => !metricIds.includes(id))
    );
  }
);

/** Adds the item, or removes it if already there, matching on id. */
const toggle = <T extends { id: number }>(
  items: Array<T>,
  item: T
): Array<T> =>
  items.some(({ id }) => equals(id, item.id))
    ? items.filter(({ id }) => !equals(id, item.id))
    : [...items, item];

/**
 * Ticks or unticks a host. Unticking also deselects its services and metrics, so nothing stays drawn that the picker
 * no longer lists.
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

/** Ticks or unticks a host/service pair; unticking also deselects its metrics. */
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

/**
 * Ticks or unticks a metric. Returns false, changing nothing, when adding it would exceed maxSelectedMetrics, the
 * API limit; the caller tells the user.
 */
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

/**
 * Starts over: empties the picker, resets the display and forgets the saved graph on display, so that "Save" creates a
 * new graph. The period is kept.
 */
export const clearSelectionDerivedAtom = atom(null, (_get, set): void => {
  set(currentSavedGraphAtom, null);
  set(displayAtom, defaultDisplay);
  set(isSavedGraphCompleteAtom, true);
  set(selectedHostsAtom, []);
  set(selectedServicesAtom, []);
  set(selectedMetricsAtom, []);
});

/** Unticks every service, and therefore every metric, keeping the hosts. */
export const clearServicesDerivedAtom = atom(null, (_get, set): void => {
  set(selectedServicesAtom, []);
  set(selectedMetricsAtom, []);
});

/** Unticks every metric, keeping the hosts and services. */
export const clearMetricsDerivedAtom = atom(null, (_get, set): void => {
  set(selectedMetricsAtom, []);
});

/**
 * Replaces the whole selection with the given metrics, as opening a saved graph or a deep link does. Their hosts and
 * services are ticked too, so the picker shows where each metric comes from; anything past maxSelectedMetrics is
 * dropped.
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

/** Whether the graphs of a host are drawn on one column or two; kept for the session, as the rest of the page. */
export const hostGraphsColumnsAtom = atom<1 | 2>(1);

/**
 * The thresholds switch of the graphs of a host. They are otherwise drawn as their curve templates say: the display
 * of the page belongs to its own chart.
 */
export const hostGraphsShowThresholdsAtom = atom(false);
