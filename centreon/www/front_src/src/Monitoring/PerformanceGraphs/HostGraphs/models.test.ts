import { maxSelectedMetrics, type PerformanceMetric } from '../models';
import {
  findGraph,
  getNextAdmittedCount,
  printBatchSize,
  toHostGraphs
} from './models';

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
    const graphs = toHostGraphs([
      metric({ id: 1, serviceId: 20, serviceName: 'Cpu' }),
      metric({ id: 2, serviceId: 20, serviceName: 'Cpu' }),
      metric({ id: 3, serviceId: 10, serviceName: 'Disk' }),
      metric({ id: 4, serviceId: 30, serviceName: 'Ping' })
    ]);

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
      performanceServiceId: 20
    });
  });

  it('has no graph without metrics, and draws at most what the data endpoint accepts', () => {
    expect(toHostGraphs([])).toEqual([]);

    const many = Array.from({ length: maxSelectedMetrics + 5 }, (_, index) =>
      metric({ id: index + 1, serviceId: 1, serviceName: 'Interfaces' })
    );
    expect(toHostGraphs(many)[0].metrics).toHaveLength(maxSelectedMetrics);
    expect(toHostGraphs(many)[0].metricCount).toBe(maxSelectedMetrics + 5);
  });
});

describe('findGraph', () => {
  const graphs = toHostGraphs([
    metric({ id: 1, serviceId: 1, serviceName: 'Cpu' }),
    metric({ id: 2, serviceId: 2, serviceName: 'Disk;C:' })
  ]);

  it('finds the graph of a service as the database matches its name', () => {
    expect(
      findGraph({ graphs, serviceName: 'disk;c:' })?.performanceServiceId
    ).toBe(2);
    expect(findGraph({ graphs, serviceName: 'Memory' })).toBeUndefined();
    expect(findGraph({ graphs, serviceName: null })).toBeUndefined();
  });
});

describe('getNextAdmittedCount', () => {
  it('lets the next batch of graphs draw, never past the last one', () => {
    expect(getNextAdmittedCount({ admitted: 0, total: 10 })).toBe(
      printBatchSize
    );
    expect(getNextAdmittedCount({ admitted: 8, total: 10 })).toBe(10);
    expect(getNextAdmittedCount({ admitted: 10, total: 10 })).toBe(10);
  });
});
