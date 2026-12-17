import type { TFunction } from 'i18next';

import {
  labelCommentTooLong,
  labelRequired
} from '../../shared/translatedLabels';
import type { DowntimeFormValues } from '../models';
import {
  labelDurationFitsWindow,
  labelDurationPositive,
  labelEndAfterStart,
  labelEndBefore2100,
  labelEndInFuture,
  labelInvalidDate,
  labelTargetsRequired
} from '../translatedLabels';
import { getValidationSchema } from './useValidationSchema';

// The labels as they are, untranslated.
const t = ((label: string) => label) as unknown as TFunction;
const schema = getValidationSchema(t);

const hour = 3600 * 1000;
const inAnHour = (): Date => new Date(Date.now() + hour);

const values = (
  overrides: Partial<DowntimeFormValues> = {}
): DowntimeFormValues => ({
  comment: 'Disk replacement',
  duration: { unit: 'hours', value: 1 },
  endTime: new Date(Date.now() + 2 * hour),
  hostGroups: [],
  hosts: [{ id: 10, name: 'web-01' }],
  kind: 'fixed',
  pollers: [],
  serviceGroups: [],
  services: [],
  startTime: new Date(),
  withServices: { checked: false },
  ...overrides
});

const errorsOf = async (
  formValues: DowntimeFormValues
): Promise<Array<string>> => {
  try {
    await schema.validate(formValues, { abortEarly: false });

    return [];
  } catch (error) {
    return (error as { errors: Array<string> }).errors;
  }
};

describe('getValidationSchema', () => {
  it('accepts a fixed downtime on a target, ending later', async () => {
    expect(await errorsOf(values())).toEqual([]);
  });

  it('asks for a target of any kind', async () => {
    expect(await errorsOf(values({ hosts: [] }))).toContain(
      labelTargetsRequired
    );
    expect(
      await errorsOf(values({ hosts: [], pollers: [{ id: 5, name: 'p' }] }))
    ).toEqual([]);
  });

  it('asks for an end after the start, to come, before 2100', async () => {
    expect(
      await errorsOf(values({ endTime: new Date(), startTime: inAnHour() }))
    ).toContain(labelEndAfterStart);
    expect(
      await errorsOf(
        values({
          endTime: new Date(Date.now() - hour),
          startTime: new Date(Date.now() - 2 * hour)
        })
      )
    ).toContain(labelEndInFuture);
    expect(
      await errorsOf(values({ endTime: new Date(Date.UTC(2100, 0, 1)) }))
    ).toContain(labelEndBefore2100);
    // The last minute of 2099, in UTC whatever the zone.
    expect(
      await errorsOf(
        values({ endTime: new Date(Date.UTC(2099, 11, 31, 23, 59)) })
      )
    ).not.toContain(labelEndBefore2100);
    expect(await errorsOf(values({ endTime: null }))).toContain(labelRequired);
  });

  it('asks for an end to come once rounded down to the minute, as it is sent', async () => {
    const now = new Date(2030, 5, 15, 10, 0, 20).getTime();
    const clock = jest.spyOn(Date, 'now').mockReturnValue(now);

    try {
      // 10:00:50 is sent as 10:00, already past at 10:00:20
      expect(
        await errorsOf(
          values({
            endTime: new Date(now + 30 * 1000),
            startTime: new Date(now - hour)
          })
        )
      ).toContain(labelEndInFuture);
      expect(
        await errorsOf(
          values({
            endTime: new Date(now + 60 * 1000),
            startTime: new Date(now - hour)
          })
        )
      ).not.toContain(labelEndInFuture);
    } finally {
      clock.mockRestore();
    }
  });

  it('asks a flexible downtime for a positive duration that fits the window', async () => {
    expect(
      await errorsOf(
        values({ duration: { unit: 'hours', value: 3 }, kind: 'flexible' })
      )
    ).toContain(labelDurationFitsWindow);
    expect(
      await errorsOf(
        values({ duration: { unit: 'hours', value: '' }, kind: 'flexible' })
      )
    ).toContain(labelDurationPositive);
    expect(
      await errorsOf(
        values({ duration: { unit: 'hours', value: '1.5' }, kind: 'flexible' })
      )
    ).toContain(labelDurationPositive);
    expect(
      await errorsOf(
        values({ duration: { unit: 'hours', value: 0 }, kind: 'flexible' })
      )
    ).toContain(labelDurationPositive);
    expect(
      await errorsOf(
        values({ duration: { unit: 'minutes', value: 90 }, kind: 'flexible' })
      )
    ).toEqual([]);
  });

  it('ignores the duration of a fixed downtime', async () => {
    expect(
      await errorsOf(values({ duration: { unit: 'hours', value: '' } }))
    ).toEqual([]);
  });

  it('asks for a comment', async () => {
    expect(await errorsOf(values({ comment: '   ' }))).toContain(labelRequired);
  });

  it('takes a comment up to 4096 characters, as the API counts them', async () => {
    expect(await errorsOf(values({ comment: 'é'.repeat(4096) }))).toEqual([]);
    expect(await errorsOf(values({ comment: 'é'.repeat(4097) }))).toContain(
      labelCommentTooLong
    );
    // Counted once trimmed, as sent.
    expect(
      await errorsOf(values({ comment: ` ${'a'.repeat(4096)} ` }))
    ).toEqual([]);
  });

  it('refuses a date it cannot read, saying so rather than asking for one', async () => {
    const errors = await errorsOf(
      values({ startTime: new Date('not a date') })
    );

    expect(errors).toContain(labelInvalidDate);
    expect(errors).not.toContain(labelRequired);
    expect(
      await errorsOf(values({ endTime: new Date('not a date') }))
    ).toContain(labelInvalidDate);
  });
});
