import { maxSelectedMetrics, type PerformanceMetric } from '../models';
import { findGraph, maxHostGraphMetrics, toHostGraphs } from './models';

const metric = ({
  id,
  serviceId,
  serviceName
}: {
  id: number;
  serviceId: number;
  serviceName: string;
}): PerformanceMetric => ({
  hostId: 7,
  hostName: 'web-01',
  id,
  name: `metric-${id}`,
  performanceServiceId: serviceId,
  serviceId: serviceId + 1000,
  serviceName,
  unit: ''
});

describe('toHostGraphs', () => {
  it('draws one graph per service, in the order the API sorted them', () => {
    const graphs = toHostGraphs({
      metrics: [
        metric({ id: 1, serviceId: 20, serviceName: 'Cpu' }),
        metric({ id: 2, serviceId: 20, serviceName: 'Cpu' }),
        metric({ id: 3, serviceId: 10, serviceName: 'Disk' }),
        metric({ id: 4, serviceId: 30, serviceName: 'Ping' })
      ],
      total: 4
    });

    expect(
      graphs.map(({ serviceName, metrics }) => [
        serviceName,
        metrics.map(({ id }) => id)
      ])
    ).toEqual([
      ['Cpu', [1, 2]],
      ['Disk', [3]],
      ['Ping', [4]]
    ]);
    expect(graphs[0]).toMatchObject({
      hostId: 7,
      hostName: 'web-01',
      isCut: false,
      performanceServiceId: 20
    });
  });

  it('has no graph without metrics, and draws at most what the data endpoint accepts', () => {
    expect(toHostGraphs({ metrics: [], total: 0 })).toEqual([]);

    const many = Array.from({ length: maxSelectedMetrics + 5 }, (_, index) =>
      metric({ id: index + 1, serviceId: 1, serviceName: 'Interfaces' })
    );
    const [graph] = toHostGraphs({ metrics: many, total: many.length });
    expect(graph.metrics).toHaveLength(maxSelectedMetrics);
    expect(graph.metricCount).toBe(maxSelectedMetrics + 5);
  });

  describe('at the cut of the host', () => {
    /** `count` metrics, `perService` per service from service 1 on. */
    const listed = (
      count: number,
      perService: number
    ): Array<PerformanceMetric> =>
      Array.from({ length: count }, (_, index) => {
        const serviceId = Math.floor(index / perService) + 1;

        return metric({
          id: index + 1,
          serviceId,
          serviceName: `S${serviceId}`
        });
      });

    it('draws the metrics up to the cut, and flags the service it may split', () => {
      // 30 metrics per service: the listing stops at the cut, within the 67th service, with more to come
      const graphs = toHostGraphs({
        metrics: listed(maxHostGraphMetrics, 30),
        total: maxHostGraphMetrics + 100
      });
      const last = graphs[graphs.length - 1];

      expect(graphs.flatMap(({ metrics }) => metrics)).toHaveLength(
        maxHostGraphMetrics
      );
      expect(last.metrics).toHaveLength(maxHostGraphMetrics % 30);
      expect(last.isCut).toBe(true);
      expect(graphs.filter(({ isCut }) => isCut)).toEqual([last]);
    });

    it('counts the metrics of a service listed past the cut', () => {
      // a last page past the cut: the service split by the cut ends within it, and another starts there
      const metrics = listed(maxHostGraphMetrics + 30, 30);
      const graphs = toHostGraphs({ metrics, total: metrics.length + 100 });
      const last = graphs[graphs.length - 1];

      expect(graphs.flatMap(({ metrics: drawn }) => drawn)).toHaveLength(
        maxHostGraphMetrics
      );
      expect(last.metrics).toHaveLength(maxHostGraphMetrics % 30);
      expect(last.metricCount).toBe(30);
      // the last metric listed is of the service after it, which has no graph: it is whole
      expect(last.isCut).toBe(false);
    });

    it('flags no graph once every metric of the host is listed', () => {
      const metrics = listed(maxHostGraphMetrics, 30);

      expect(
        toHostGraphs({ metrics, total: metrics.length }).some(
          ({ isCut }) => isCut
        )
      ).toBe(false);
    });
  });
});

describe('findGraph', () => {
  const graphs = toHostGraphs({
    metrics: [
      metric({ id: 1, serviceId: 1, serviceName: 'Cpu' }),
      metric({ id: 2, serviceId: 2, serviceName: 'Disk;C:' })
    ],
    total: 2
  });

  it('finds the graph of a service as the database matches its name', () => {
    expect(
      findGraph({ graphs, serviceName: 'disk;c:' })?.performanceServiceId
    ).toBe(2);
    expect(findGraph({ graphs, serviceName: 'Memory' })).toBeUndefined();
    expect(findGraph({ graphs, serviceName: null })).toBeUndefined();
  });
});
