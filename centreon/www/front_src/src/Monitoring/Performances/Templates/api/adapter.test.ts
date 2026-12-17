import { defaultValues } from '../Form/defaultValues';
import type { FormValues } from '../models';
import { adaptFormToApiPayload } from './adapter';

const values = (overrides: Partial<FormValues> = {}): FormValues => ({
  ...defaultValues,
  name: ' Storage ',
  ...overrides
});

describe('adaptFormToApiPayload', () => {
  it('sends the template with its texts trimmed and nothing typed as null', () => {
    expect(adaptFormToApiPayload(values({ comment: '  ' }))).toEqual({
      base: 1000,
      comment: null,
      minimum_value: null,
      name: 'Storage'
    });
  });

  it('sends the default flag only once switched on', () => {
    expect(adaptFormToApiPayload(values({ isDefault: true })).is_default).toBe(
      true
    );
    // Left as opened: a template made the default meanwhile stays it, the
    // default one stays it whatever was made the default meanwhile.
    expect(adaptFormToApiPayload(values())).not.toHaveProperty('is_default');
    expect(
      adaptFormToApiPayload(values({ isDefault: true, wasDefault: true }))
    ).not.toHaveProperty('is_default');
  });

  it('sends the minimum value as a number, zero and decimals included', () => {
    expect(
      adaptFormToApiPayload(values({ minimumValue: '0' })).minimum_value
    ).toBe(0);
    expect(
      adaptFormToApiPayload(values({ minimumValue: '-40.5' })).minimum_value
    ).toBe(-40.5);
  });

  it('leaves the usage out, as it is read only', () => {
    expect(
      adaptFormToApiPayload(
        values({ usage: { commands: 1, metaServices: 2, services: 3 } })
      )
    ).not.toHaveProperty('usage');
  });
});
