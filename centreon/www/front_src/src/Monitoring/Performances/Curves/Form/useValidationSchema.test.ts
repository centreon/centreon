import type { TFunction } from 'i18next';
import type { ValidationError } from 'yup';

import {
  labelBetween,
  labelForbiddenCharacters,
  labelInteger,
  labelInvalidColor,
  labelMaxBytes,
  labelMaxLength,
  labelRequired,
  labelUnreadableMetricName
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

  it('refuses the control characters the API refuses, but in the comment', () => {
    expect(errorsFor({ legend: 'a\tb', name: 'Ping\u007f' })).toEqual([
      labelForbiddenCharacters,
      labelForbiddenCharacters
    ]);
    expect(errorsFor({ comment: 'first\nsecond' })).toEqual([]);
  });

  it('bounds the comment in bytes, as the API stores it', () => {
    expect(errorsFor({ comment: 'é'.repeat(32767) + 'a' })).toEqual([]);
    expect(errorsFor({ comment: 'é'.repeat(32768) })).toEqual([labelMaxBytes]);
  });

  it('refuses a metric name the graphs cannot read as a regular expression', () => {
    expect(errorsFor({ metricName: 'disk[1' })).toEqual([
      labelUnreadableMetricName
    ]);
    expect(errorsFor({ metricName: 'disk\\[1\\]' })).toEqual([]);
    expect(errorsFor({ metricName: 'traffic_*' })).toEqual([]);
  });

  it('applies the rules of a field only while it is shown', () => {
    const hidden = {
      areaColor: 'blue',
      colorMode: 'random',
      lineColor: 'blue',
      order: 0,
      transparency: 0
    };

    expect(errorsFor(hidden)).toEqual([]);
    expect(
      errorsFor({
        ...hidden,
        colorMode: 'manual',
        isFilled: true,
        isStacked: true
      })
    ).toEqual([
      labelInvalidColor,
      labelInvalidColor,
      labelBetween,
      labelBetween
    ]);
    // The legend of the default curve is disabled, and saved empty.
    expect(errorsFor({ isDefault: true, legend: 'a>b' })).toEqual([]);
  });

  it('takes hexadecimal colours only, the line one required unless random', () => {
    expect(errorsFor({ lineColor: 'blue' })).toEqual([labelInvalidColor]);
    expect(errorsFor({ areaColor: '#ABCDEG', isFilled: true })).toEqual([
      labelInvalidColor
    ]);
    expect(errorsFor({ areaColor: '#abcdef', isFilled: true })).toEqual([]);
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
    expect(errorsFor({ isStacked: true, order: 0 })).toEqual([labelBetween]);
    expect(errorsFor({ isStacked: true, order: 1.5 })).toEqual([labelInteger]);
    expect(errorsFor({ isStacked: true, order: '' })).toEqual([]);
  });
});
