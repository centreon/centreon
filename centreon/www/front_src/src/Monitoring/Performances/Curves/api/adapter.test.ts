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
      is_default: false,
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

  it('keeps the engine transparency when the field is empty', () => {
    expect(
      adaptFormToApiPayload(values({ transparency: '' })).transparency
    ).toBe(80);
    expect(adaptFormToApiPayload(values({ order: 4 })).order).toBe(4);
  });
});
