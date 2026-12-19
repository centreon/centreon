import { isSameName } from '../deepLink';
import { maxSelectedMetrics, type PerformanceMetric } from '../models';

/** The graph of one service of the host: the metrics of the service the user may see, up to maxSelectedMetrics. */
export interface HostGraph {
  hostId: number;
  hostName: string;
  /** How many metrics of the service the user may see, those past maxSelectedMetrics included. */
  metricCount: number;
  metrics: Array<PerformanceMetric>;
  /** The performance service id: the host and service pair. */
  performanceServiceId: number;
  serviceName: string;
}

/**
 * The most metrics of a host listed, a page of the API at a time: past it, the graphs of the first ones are drawn and
 * the user is told.
 */
export const maxHostGraphMetrics = 2000;

/**
 * One graph per service, in the order of the metrics, which the API sorts by service name. A graph draws at most
 * maxSelectedMetrics metrics, the most the data endpoint accepts.
 */
export const toHostGraphs = (
  metrics: Array<PerformanceMetric>
): Array<HostGraph> => {
  const graphs = new Map<number, HostGraph>();

  metrics.forEach((metric) => {
    const graph = graphs.get(metric.performanceServiceId);
    if (graph) {
      graph.metricCount += 1;
      if (graph.metrics.length < maxSelectedMetrics) {
        graph.metrics.push(metric);
      }

      return;
    }
    graphs.set(metric.performanceServiceId, {
      hostId: metric.hostId,
      hostName: metric.hostName,
      metricCount: 1,
      metrics: [metric],
      performanceServiceId: metric.performanceServiceId,
      serviceName: metric.serviceName
    });
  });

  return [...graphs.values()];
};

/** The graph of the service a link names, matched as the database matches names. */
export const findGraph = ({
  graphs,
  serviceName
}: {
  graphs: Array<HostGraph>;
  serviceName: string | null;
}): HostGraph | undefined =>
  serviceName === null
    ? undefined
    : graphs.find((graph) => isSameName(graph.serviceName, serviceName));
