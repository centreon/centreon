import { isSameName } from '../deepLink';
import { maxSelectedMetrics, type PerformanceMetric } from '../models';

/** The graph of one service of the host: the metrics of the service the user may see, up to maxSelectedMetrics. */
export interface HostGraph {
  hostId: number;
  hostName: string;
  /**
   * Whether the service may have metrics past those of the host listed (see maxHostGraphMetrics): `metricCount` then
   * counts those listed only.
   */
  isCut: boolean;
  /** How many metrics of the service the user may see, those past maxSelectedMetrics included. */
  metricCount: number;
  metrics: Array<PerformanceMetric>;
  /** The performance service id: the host and service pair. */
  performanceServiceId: number;
  serviceName: string;
}

/** The most metrics of a host listed, to bound the requests: past it, the first ones are drawn and the user told. */
export const maxHostGraphMetrics = 2000;

/**
 * One graph per service of the first maxHostGraphMetrics metrics listed, in their order, which the API sorts by service
 * name. A graph draws at most maxSelectedMetrics metrics, the most the data endpoint accepts, and counts every metric
 * of its service listed, past the cut included. When the listing stopped at the cut short of the total, the service of
 * the last metric listed may go on past it: its graph is flagged as cut.
 */
export const toHostGraphs = ({
  metrics,
  total
}: {
  metrics: Array<PerformanceMetric>;
  /** How many metrics the host has, as the API counts them. */
  total: number;
}): Array<HostGraph> => {
  const graphs = new Map<number, HostGraph>();

  metrics.forEach((metric, index) => {
    const isListed = index < maxHostGraphMetrics;
    const graph = graphs.get(metric.performanceServiceId);
    if (!graph) {
      // a service that starts past the cut has no graph
      if (isListed) {
        graphs.set(metric.performanceServiceId, {
          hostId: metric.hostId,
          hostName: metric.hostName,
          isCut: false,
          metricCount: 1,
          metrics: [metric],
          performanceServiceId: metric.performanceServiceId,
          serviceName: metric.serviceName
        });
      }

      return;
    }
    graph.metricCount += 1;
    if (isListed && graph.metrics.length < maxSelectedMetrics) {
      graph.metrics.push(metric);
    }
  });

  const last = metrics[metrics.length - 1];
  const lastGraph = last ? graphs.get(last.performanceServiceId) : undefined;
  if (
    lastGraph &&
    metrics.length >= maxHostGraphMetrics &&
    total > metrics.length
  ) {
    lastGraph.isCut = true;
  }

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
