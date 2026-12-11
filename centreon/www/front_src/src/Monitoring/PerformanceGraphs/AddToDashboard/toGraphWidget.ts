import { uniqBy } from 'ramda';

import { getMainType } from '../Display/display';
import type { ChartType, CurveShape, GraphDisplay } from '../Display/models';
import type { PerformanceMetric } from '../models';
import { findRelativePeriod, type Period } from '../period';

/** The dashboard widget that draws metrics over time. */
export const graphWidgetModuleName = 'centreon-widget-graph';

interface WidgetResource {
  resourceType: 'host' | 'service';
  resources: Array<{ id: number | string; name: string }>;
}

interface WidgetMetric {
  criticalHighThreshold: null;
  criticalLowThreshold: null;
  /** Metrics of this name on the selected resources that are not drawn. */
  excludedMetrics: Array<number>;
  id: number;
  name: string;
  unit: string;
  warningHighThreshold: null;
  warningLowThreshold: null;
}

export interface GraphWidget {
  data: {
    metrics: Array<WidgetMetric>;
    resources: Array<WidgetResource>;
  };
  moduleName: typeof graphWidgetModuleName;
  options: {
    curveType: CurveShape;
    displayType: 'line' | 'bar' | 'bar-stacked';
    name: string;
    showArea: 'auto' | 'show' | 'hide';
    threshold: {
      criticalType: 'default';
      customCritical: null;
      customWarning: null;
      enabled: boolean;
      warningType: 'default';
    };
    timeperiod: {
      end: string | null;
      start: string | null;
      timePeriodType: number;
    };
  };
}

interface Props {
  /**
   * Every metric the user may see on the hosts of the selection: the widget
   * draws a metric name on every selected host and service name, so the ones
   * not selected are excluded by id.
   */
  candidates: Array<PerformanceMetric>;
  display: GraphDisplay;
  metrics: Array<PerformanceMetric>;
  period: Period;
  showThresholds: boolean;
  title: string;
}

/**
 * The graph widget drawing exactly the selected metrics. The widget selects
 * hosts, service names and metric names, which spans every combination of
 * them: the combinations that were not selected are excluded.
 */
/** The widget draws every curve alike: as most curves of the chart are. */
const widgetStyle = (
  type: ChartType
): Pick<GraphWidget['options'], 'displayType' | 'showArea'> => {
  switch (type) {
    case 'bar':
      return { displayType: 'bar', showArea: 'auto' };
    case 'stacked-bar':
      return { displayType: 'bar-stacked', showArea: 'auto' };
    case 'line':
      return { displayType: 'line', showArea: 'hide' };
    case 'area':
      return { displayType: 'line', showArea: 'show' };
    default:
      return { displayType: 'line', showArea: 'auto' };
  }
};

export const toGraphWidget = ({
  display,
  metrics,
  candidates,
  period,
  showThresholds,
  title
}: Props): GraphWidget => {
  const selectedIds = new Set(metrics.map(({ id }) => id));
  const hosts = uniqBy(
    ({ id }) => id,
    metrics.map(({ hostId, hostName }) => ({ id: hostId, name: hostName }))
  );
  const serviceNames = [
    ...new Set(metrics.map(({ serviceName }) => serviceName))
  ];
  const hostIds = new Set(hosts.map(({ id }) => id));
  const byName = uniqBy(({ name }) => name, metrics);

  const relativePeriod = findRelativePeriod(period.id);

  return {
    data: {
      metrics: byName.map(({ id, name, unit }) => ({
        criticalHighThreshold: null,
        criticalLowThreshold: null,
        excludedMetrics: candidates
          .filter(
            (candidate) =>
              candidate.name === name &&
              hostIds.has(candidate.hostId) &&
              serviceNames.includes(candidate.serviceName) &&
              !selectedIds.has(candidate.id)
          )
          .map((candidate) => candidate.id),
        id,
        name,
        unit,
        warningHighThreshold: null,
        warningLowThreshold: null
      })),
      resources: [
        { resources: hosts, resourceType: 'host' },
        {
          // the widget selects services by name
          resources: serviceNames.map((name) => ({ id: name, name })),
          resourceType: 'service'
        }
      ]
    },
    moduleName: graphWidgetModuleName,
    options: {
      ...widgetStyle(
        getMainType(
          display,
          metrics.map(({ id }) => id)
        ).type
      ),
      curveType: display.curve,
      name: title,
      threshold: {
        criticalType: 'default',
        customCritical: null,
        customWarning: null,
        enabled: showThresholds,
        warningType: 'default'
      },
      timeperiod: relativePeriod
        ? {
            end: null,
            start: null,
            timePeriodType: relativePeriod.dashboardHours
          }
        : { end: period.end, start: period.start, timePeriodType: -1 }
    }
  };
};
