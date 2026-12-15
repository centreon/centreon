import {
  curveFormDecoder,
  metricNamesDecoder,
  serviceOptionsDecoder
} from './decoders';

describe('curveFormDecoder', () => {
  it('opens a curve whose unset values the API left out', async () => {
    const values = await curveFormDecoder.decodeToPromise({
      color_mode: 'random',
      id: 3,
      is_default: true,
      is_filled: false,
      is_inverted: true,
      is_stacked: false,
      legend_values: { average: true, maximum: false, minimum: true },
      metric_name: 'pl',
      name: 'Packet loss',
      round_min_max: false,
      transparency: 80
    });

    expect(values).toMatchObject({
      areaColor: '',
      comment: '',
      legend: '',
      lineColor: '',
      order: '',
      scope: 'all',
      service: null,
      showAverage: true,
      showMinimum: true,
      wasDefault: true
    });
  });

  it('names a deleted host or service by its id', async () => {
    const values = await curveFormDecoder.decodeToPromise({
      color_mode: 'manual',
      id: 4,
      is_default: false,
      is_filled: false,
      is_inverted: false,
      is_stacked: false,
      legend_values: { average: true, maximum: false, minimum: false },
      line_color: '#4CAF50',
      metric_name: 'rta',
      name: 'Latency',
      round_min_max: false,
      service: { host_id: 10, service_id: 20 },
      transparency: 80
    });

    expect(values.service?.name).toBe('#10 / #20');
  });

  it('names the service by its host', async () => {
    const values = await curveFormDecoder.decodeToPromise({
      color_mode: 'manual',
      id: 2,
      is_default: false,
      is_filled: true,
      is_inverted: false,
      is_stacked: true,
      legend_values: { average: true, maximum: true, minimum: true },
      line_color: '#4CAF50',
      metric_name: 'traffic_in',
      name: 'Traffic in',
      order: 2,
      round_min_max: true,
      service: {
        host_id: 10,
        host_name: 'router-01',
        service_id: 20,
        service_name: 'Interfaces'
      },
      transparency: 60
    });

    expect(values.scope).toBe('service');
    expect(values.service).toEqual({
      hostId: 10,
      hostName: 'router-01',
      id: '10_20',
      name: 'router-01 / Interfaces',
      serviceId: 20,
      serviceName: 'Interfaces'
    });
  });

  it('refuses an unknown colour mode', async () => {
    await expect(
      curveFormDecoder.decodeToPromise({ color_mode: 'gradient' })
    ).rejects.toBeDefined();
  });
});

describe('serviceOptionsDecoder', () => {
  it('reads the services the selector offers, host and service apart', async () => {
    const listing = await serviceOptionsDecoder.decodeToPromise({
      member: [
        { host: { id: 11, name: 'web-01' }, id: 31, name: 'web-01 / Ping' }
      ],
      totalItems: 1
    });

    expect(listing.result).toEqual([
      {
        hostId: 11,
        hostName: 'web-01',
        id: '11_31',
        name: 'web-01 / Ping',
        serviceId: 31,
        serviceName: 'Ping'
      }
    ]);
  });
});

describe('metricNamesDecoder', () => {
  it('reads the metric names alone', async () => {
    const listing = await metricNamesDecoder.decodeToPromise({
      member: [{ name: 'rta' }, { name: 'pl' }],
      totalItems: 2
    });

    expect(listing.result).toEqual(['rta', 'pl']);
  });
});
