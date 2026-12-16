import type { TFunction } from 'i18next';
import type { ValidationError } from 'yup';

import {
  labelMaxLength,
  labelMustBeNumber,
  labelRequired
} from '../translatedLabels';
import { defaultValues } from './defaultValues';
import { getValidationSchema } from './useValidationSchema';

const t = ((label: string) => label) as unknown as TFunction;

const schema = getValidationSchema(t);

const errorsFor = (values: Record<string, unknown>): Array<string> => {
  try {
    schema.validateSync(
      { ...defaultValues, name: 'Storage', ...values },
      { abortEarly: false }
    );

    return [];
  } catch (error) {
    return (error as ValidationError).errors;
  }
};

describe('graph template validation', () => {
  it('accepts a named template, with or without a minimum value', () => {
    expect(errorsFor({})).toEqual([]);
    expect(errorsFor({ minimumValue: '-40.5' })).toEqual([]);
    expect(errorsFor({ minimumValue: '0' })).toEqual([]);
  });

  it('requires a name, blanks included', () => {
    expect(errorsFor({ name: '  ' })).toEqual([labelRequired]);
  });

  it('keeps the name to what the API stores', () => {
    expect(errorsFor({ name: 'a'.repeat(200) })).toEqual([]);
    expect(errorsFor({ name: 'a'.repeat(201) })).toEqual([labelMaxLength]);
  });

  it('refuses a minimum value that is not a number', () => {
    expect(errorsFor({ minimumValue: 'low' })).toEqual([labelMustBeNumber]);
  });
});
