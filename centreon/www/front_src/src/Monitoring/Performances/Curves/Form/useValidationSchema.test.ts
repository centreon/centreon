import type { TFunction } from 'i18next';
import type { ValidationError } from 'yup';

import {
  labelBetween,
  labelForbiddenCharacters,
  labelInteger,
  labelInvalidColor,
  labelMaxLength,
  labelRequired
} from '../translatedLabels';
import { defaultValues } from './defaultValues';
import { getValidationSchema } from './useValidationSchema';

const t = ((label: string) => label) as unknown as TFunction;

const schema = getValidationSchema(t);

const errorsFor = (values: Record<string, unknown>): Array<string> => {
  try {
    schema.validateSync(
      { ...defaultValues, metricName: 'rta', name: 'Ping', ...values },
      { abortEarly: false }
    );

    return [];
  } catch (error) {
    return (error as ValidationError).errors;
  }
};

describe('curve validation', () => {
  it('accepts a curve named and aimed at a metric', () => {
    expect(errorsFor({})).toEqual([]);
  });

  it('requires a name and a metric name, blanks included', () => {
    expect(errorsFor({ metricName: '  ', name: '' })).toEqual([
      labelRequired,
      labelRequired
    ]);
  });

  it('keeps the texts to what the API stores', () => {
    expect(errorsFor({ name: 'a'.repeat(256) })).toEqual([labelMaxLength]);
    expect(errorsFor({ metricName: 'a'.repeat(201) })).toEqual([
      labelMaxLength
    ]);
    expect(errorsFor({ legend: 'a'.repeat(201) })).toEqual([labelMaxLength]);
  });

  it('refuses the angle brackets the API refuses', () => {
    expect(
      errorsFor({ legend: 'a>b', metricName: '<rta', name: 'Ping <b>' })
    ).toEqual([
      labelForbiddenCharacters,
      labelForbiddenCharacters,
      labelForbiddenCharacters
    ]);
    expect(errorsFor({ comment: '<free text>' })).toEqual([]);
  });

  it('takes hexadecimal colours only, the line one required unless random', () => {
    expect(errorsFor({ lineColor: 'blue' })).toEqual([labelInvalidColor]);
    expect(errorsFor({ areaColor: '#ABCDEG' })).toEqual([labelInvalidColor]);
    expect(errorsFor({ areaColor: '#abcdef' })).toEqual([]);
    expect(errorsFor({ lineColor: '' })).toEqual([labelRequired]);
    expect(errorsFor({ colorMode: 'random', lineColor: '' })).toEqual([]);
  });

  it('requires the service of a curve for one service', () => {
    expect(errorsFor({ scope: 'service' })).toEqual([labelRequired]);
  });

  it('keeps the transparency and the order in their ranges', () => {
    expect(errorsFor({ isFilled: true, transparency: 101 })).toEqual([
      labelBetween
    ]);
    // The graphs read 0 as no transparency set.
    expect(errorsFor({ isFilled: true, transparency: 0 })).toEqual([
      labelBetween
    ]);
    expect(errorsFor({ isFilled: true, transparency: 1 })).toEqual([]);
    expect(errorsFor({ isFilled: true, transparency: '' })).toEqual([
      labelRequired
    ]);
    // Not asked for a curve that is not filled.
    expect(errorsFor({ transparency: '' })).toEqual([]);
    expect(errorsFor({ order: 0 })).toEqual([labelBetween]);
    expect(errorsFor({ order: 1.5 })).toEqual([labelInteger]);
    expect(errorsFor({ order: '' })).toEqual([]);
  });
});
