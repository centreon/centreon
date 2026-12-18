import type { PerformanceMetric } from './models';
import { getUnresolvedResources } from './useDeepLink';

const metric = (hostName: string, serviceName: string): PerformanceMetric => ({
  hostId: 1,
  hostName,
  id: 1,
  name: 'rta',
  performanceServiceId: 1,
  serviceId: 1,
  serviceName,
  unit: 'ms'
});

describe('getUnresolvedResources', () => {
  it('names the hosts and services none of the metrics found belongs to', () => {
    expect(
      getUnresolvedResources(
        [
          { hostName: 'web-01', serviceName: 'Ping' },
          { hostName: 'web-01', serviceName: 'Disk' },
          { hostName: 'db-01' },
          { hostName: 'app-01' }
        ],
        [metric('web-01', 'Ping'), metric('db-01', 'Memory')]
      )
    ).toEqual([
      { hostName: 'web-01', serviceName: 'Disk' },
      { hostName: 'app-01' }
    ]);
  });

  it('compares names as the database does: regardless of case and accents', () => {
    expect(
      getUnresolvedResources(
        [{ hostName: 'WEB-01', serviceName: 'Mémoire ' }],
        [metric('web-01', 'memoire')]
      )
    ).toEqual([]);
  });

  it('cannot tell for meta services, found by name or by meta_<id>', () => {
    expect(
      getUnresolvedResources(
        [{ hostName: '_Module_Meta', serviceName: 'meta_3' }],
        [metric('_Module_Meta', 'Global traffic')]
      )
    ).toEqual([]);
  });
});
