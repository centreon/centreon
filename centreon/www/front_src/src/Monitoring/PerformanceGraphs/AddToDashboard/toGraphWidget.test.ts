import { defaultDisplay, type GraphDisplay } from '../Display/models';
import type { PerformanceMetric } from '../models';
import { type GraphWidget, toGraphWidget } from './toGraphWidget';

const metric = (
  id: number,
  host: [number, string],
  serviceName: string,
  name: string
): PerformanceMetric => ({
  hostId: host[0],
  hostName: host[1],
  id,
  name,
  performanceServiceId: id * 10,
  serviceId: 1,
  serviceName,
  unit: 'ms'
});

const web: [number, string] = [1, 'srv-web'];
const db: [number, string] = [2, 'srv-db'];

const webPingRta = metric(11, web, 'Ping', 'rta');
const webPingPl = metric(12, web, 'Ping', 'pl');
const dbPingRta = metric(21, db, 'Ping', 'rta');
const dbCpu = metric(22, db, 'Cpu', 'used');
const webCpu = metric(13, web, 'Cpu', 'used');

const period = {
  end: '2026-12-10T12:00:00.000Z',
  id: 'last_7_days',
  start: '2026-12-03T12:00:00.000Z'
};

describe('toGraphWidget', () => {
  it('selects the hosts, the service names and the metric names', () => {
    const widget = toGraphWidget({
      candidates: [webPingRta, webPingPl, dbPingRta],
      display: defaultDisplay,
      metrics: [webPingRta, dbPingRta],
      period,
      showThresholds: false,
      title: 'Ping'
    });

    expect(widget.moduleName).toBe('centreon-widget-graph');
    expect(widget.data.resources).toEqual([
      {
        resources: [
          { id: 1, name: 'srv-web' },
          { id: 2, name: 'srv-db' }
        ],
        resourceType: 'host'
      },
      { resources: [{ id: 'Ping', name: 'Ping' }], resourceType: 'service' }
    ]);
    expect(
      widget.data.metrics.map(({ name, excludedMetrics }) => [
        name,
        excludedMetrics
      ])
    ).toEqual([['rta', []]]);
  });

  it('excludes the combinations that were not selected', () => {
    // Cpu on srv-db and Ping on srv-web: the widget would also draw Cpu on srv-web
    const widget = toGraphWidget({
      candidates: [webPingRta, webPingPl, webCpu, dbPingRta, dbCpu],
      display: defaultDisplay,
      metrics: [webPingRta, dbCpu],
      period,
      showThresholds: false,
      title: 'Mixed'
    });

    expect(
      widget.data.metrics.map(({ name, excludedMetrics }) => [
        name,
        excludedMetrics
      ])
    ).toEqual([
      ['rta', [dbPingRta.id]],
      ['used', [webCpu.id]]
    ]);
  });

  it('keeps a relative period relative, and a custom one as is', () => {
    const relative = toGraphWidget({
      candidates: [],
      display: defaultDisplay,
      metrics: [webPingRta],
      period,
      showThresholds: true,
      title: 'Ping'
    });
    const custom = toGraphWidget({
      candidates: [],
      display: defaultDisplay,
      metrics: [webPingRta],
      period: { ...period, id: null },
      showThresholds: true,
      title: 'Ping'
    });

    expect(relative.options.timeperiod).toEqual({
      end: null,
      start: null,
      timePeriodType: 168
    });
    expect(custom.options.timeperiod).toEqual({
      end: period.end,
      start: period.start,
      timePeriodType: -1
    });
    expect(relative.options.threshold.enabled).toBe(true);
    expect(relative.options.name).toBe('Ping');
  });

  it('draws every curve as most curves of the chart are drawn', () => {
    const widget = (display: GraphDisplay): GraphWidget =>
      toGraphWidget({
        candidates: [],
        display,
        metrics: [webPingRta],
        period,
        showThresholds: false,
        title: 'Ping'
      });

    expect(widget(defaultDisplay).options).toMatchObject({
      curveType: 'natural',
      displayType: 'line',
      showArea: 'auto'
    });
    expect(
      widget({ ...defaultDisplay, curve: 'step', type: 'stacked-bar' }).options
    ).toMatchObject({ curveType: 'step', displayType: 'bar-stacked' });
    expect(widget({ ...defaultDisplay, type: 'area' }).options).toMatchObject({
      displayType: 'line',
      showArea: 'show'
    });
  });
});
