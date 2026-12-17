import { defaultValues } from '../Form/defaultValues';
import type { FormValues } from '../models';
import { adaptFormToApiPayload } from './adapter';

const values = (overrides: Partial<FormValues> = {}): FormValues => ({
  ...defaultValues,
  metricName: ' traffic_* ',
  name: ' Traffic ',
  ...overrides
});

describe('adaptFormToApiPayload', () => {
  it('sends the curve with its texts trimmed and nothing typed as null', () => {
    expect(adaptFormToApiPayload(values())).toEqual({
      area_color: null,
      color_mode: 'manual',
      comment: null,
      is_filled: false,
      is_inverted: false,
      is_stacked: false,
      legend: null,
      legend_values: { average: true, maximum: false, minimum: false },
      line_color: '#0000FF',
      metric_name: 'traffic_*',
      name: 'Traffic',
      order: null,
      round_min_max: false,
      service: null,
      transparency: 80
    });
  });

  it('sends the service by its host and its own id', () => {
    const service = {
      hostId: 10,
      hostName: 'router-01',
      id: '10_20',
      name: 'router-01 / Interfaces',
      serviceId: 20,
      serviceName: 'Interfaces'
    };

    expect(
      adaptFormToApiPayload(values({ scope: 'service', service })).service
    ).toEqual({ host_id: 10, service_id: 20 });
    // A service left in the form of a curve for all services is not sent.
    expect(
      adaptFormToApiPayload(values({ scope: 'all', service })).service
    ).toBeNull();
  });

  it('sends no legend for the default curve', () => {
    expect(
      adaptFormToApiPayload(values({ isDefault: true, legend: 'Traffic' }))
        .legend
    ).toBeNull();
    expect(adaptFormToApiPayload(values({ legend: ' Traffic ' })).legend).toBe(
      'Traffic'
    );
  });

  it('only sends the default flag to make the curve the default', () => {
    expect(adaptFormToApiPayload(values({ isDefault: true })).is_default).toBe(
      true
    );
    // Already the default, which may have moved since the form was opened.
    expect(
      adaptFormToApiPayload(values({ isDefault: true, wasDefault: true }))
    ).not.toHaveProperty('is_default');
    expect(adaptFormToApiPayload(values())).not.toHaveProperty('is_default');
  });

  it('sends no area colour when the area takes the line colour', () => {
    expect(
      adaptFormToApiPayload(values({ areaColor: ' ', isFilled: true }))
        .area_color
    ).toBeNull();
    expect(
      adaptFormToApiPayload(values({ areaColor: '#00FF00', isFilled: true }))
        .area_color
    ).toBe('#00FF00');
  });

  it('leaves out what a hidden field holds when the API would refuse it', () => {
    const payload = adaptFormToApiPayload(
      values({
        areaColor: 'blue',
        colorMode: 'random',
        lineColor: '#12',
        order: 0,
        transparency: 0
      })
    );

    expect(payload).not.toHaveProperty('area_color');
    expect(payload).not.toHaveProperty('line_color');
    expect(payload).not.toHaveProperty('order');
    expect(payload).not.toHaveProperty('transparency');
    // What it holds is still sent when valid: switching back restores it.
    expect(
      adaptFormToApiPayload(values({ colorMode: 'random' })).line_color
    ).toBe('#0000FF');
  });

  it('keeps the engine transparency when the field is empty', () => {
    expect(
      adaptFormToApiPayload(values({ transparency: '' })).transparency
    ).toBe(80);
    expect(adaptFormToApiPayload(values({ order: 4 })).order).toBe(4);
  });
});
