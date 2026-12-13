import type { DowntimeFormValues } from './models';
import {
  getWindowSeconds,
  hasHostTargets,
  isActive,
  resolveWallTime,
  toAddDowntimesPayload,
  toDurationInput,
  toDurationValue,
  toFieldViolations,
  toIsoWithOffset,
  toSeconds
} from './utils';

const values = (
  overrides: Partial<DowntimeFormValues> = {}
): DowntimeFormValues => ({
  comment: 'Disk\nreplacement ',
  duration: { unit: 'minutes', value: 30 },
  endTime: new Date('2030-01-10T12:00:42Z'),
  hostGroups: [],
  hosts: [{ id: 10, name: 'web-01' }],
  kind: 'fixed',
  pollers: [],
  serviceGroups: [],
  services: [],
  startTime: new Date('2030-01-10T10:00:17Z'),
  withServices: { checked: true },
  ...overrides
});

describe('isActive', () => {
  it.each([
    ['scheduled', true],
    ['in_progress', true],
    ['finished', false],
    ['cancelled', false]
  ] as const)('takes a %s downtime as active: %p', (status, expected) => {
    expect(isActive({ status })).toBe(expected);
  });
});

describe('toDurationInput', () => {
  it.each([
    [7200, { unit: 'hours', value: 2 }],
    [3600 * 48, { unit: 'days', value: 2 }],
    [5400, { unit: 'minutes', value: 90 }],
    [90, { unit: 'seconds', value: 90 }],
    [0, { unit: 'seconds', value: 0 }]
  ])('shows %i seconds as %p', (seconds, expected) => {
    expect(toDurationInput(seconds)).toEqual(expected);
  });
});

describe('toSeconds', () => {
  it('counts the duration typed in seconds', () => {
    expect(toSeconds({ unit: 'hours', value: 2 })).toBe(7200);
    expect(toSeconds({ unit: 'days', value: 1 })).toBe(86_400);
  });

  it('reads nothing from a value that is not a whole number', () => {
    expect(toSeconds({ unit: 'minutes', value: '' })).toBeNaN();
    expect(toSeconds({ unit: 'minutes', value: '1.5' })).toBeNaN();
  });
});

describe('toDurationValue', () => {
  it.each([
    ['20', 20],
    ['007', 7],
    ['1.5', '1.5'],
    ['2e1', '2e1'],
    ['', '']
  ])('keeps %p as %p', (typed, expected) => {
    expect(toDurationValue(typed)).toBe(expected);
  });
});

describe('getWindowSeconds', () => {
  it('measures the window to the minute', () => {
    expect(
      getWindowSeconds(
        new Date('2030-01-10T10:00:59Z'),
        new Date('2030-01-10T11:00:01Z')
      )
    ).toBe(3600);
  });

  it('measures nothing while a date is missing', () => {
    expect(getWindowSeconds(null, new Date())).toBeNaN();
  });
});

describe('toIsoWithOffset', () => {
  it("writes the date in the user's time zone, with its offset, to the minute", () => {
    const date = new Date('2030-07-01T10:00:35Z');

    expect(toIsoWithOffset(date, 'Europe/Paris')).toBe(
      '2030-07-01T12:00:00+02:00'
    );
    expect(toIsoWithOffset(date, 'UTC')).toBe('2030-07-01T10:00:00+00:00');
    expect(toIsoWithOffset(date, 'America/New_York')).toBe(
      '2030-07-01T06:00:00-04:00'
    );
  });
});

describe('daylight saving changes in Europe/Paris', () => {
  const paris = 'Europe/Paris';

  it('writes a winter date at +01:00 and a summer date at +02:00', () => {
    expect(toIsoWithOffset(new Date('2030-01-15T09:00:00Z'), paris)).toBe(
      '2030-01-15T10:00:00+01:00'
    );
    expect(toIsoWithOffset(new Date('2030-07-15T08:00:00Z'), paris)).toBe(
      '2030-07-15T10:00:00+02:00'
    );
  });

  it('counts two hours from 01:00 to 04:00 the night the clocks go forward', () => {
    // 2030-03-31: 02:00 becomes 03:00.
    const start = new Date('2030-03-31T00:00:00Z');
    const end = new Date('2030-03-31T02:00:00Z');

    expect(toIsoWithOffset(start, paris)).toBe('2030-03-31T01:00:00+01:00');
    expect(toIsoWithOffset(end, paris)).toBe('2030-03-31T04:00:00+02:00');
    expect(getWindowSeconds(start, end)).toBe(2 * 3600);
  });

  it('counts five hours from 00:00 to 04:00 the night the clocks go back', () => {
    // 2030-10-27: 03:00 becomes 02:00.
    const start = new Date('2030-10-26T22:00:00Z');
    const end = new Date('2030-10-27T03:00:00Z');

    expect(toIsoWithOffset(start, paris)).toBe('2030-10-27T00:00:00+02:00');
    expect(toIsoWithOffset(end, paris)).toBe('2030-10-27T04:00:00+01:00');
    expect(getWindowSeconds(start, end)).toBe(5 * 3600);
  });
});

describe('resolveWallTime', () => {
  const paris = 'Europe/Paris';
  const wall = (month: number, day: number, hour: number, minute = 0) => ({
    day,
    hour,
    minute,
    month,
    year: 2030
  });

  it('reads an ordinary time with the offset of the day', () => {
    expect(resolveWallTime(wall(0, 15, 10), paris).toISOString()).toBe(
      '2030-01-15T09:00:00.000Z'
    );
    expect(resolveWallTime(wall(6, 15, 10), paris).toISOString()).toBe(
      '2030-07-15T08:00:00.000Z'
    );
    // Hours after the change, the new offset.
    expect(resolveWallTime(wall(2, 31, 5), paris).toISOString()).toBe(
      '2030-03-31T03:00:00.000Z'
    );
  });

  it('moves a time the clocks skip to the hour after', () => {
    const resolved = resolveWallTime(wall(2, 31, 2, 30), paris);

    expect(toIsoWithOffset(resolved, paris)).toBe('2030-03-31T03:30:00+02:00');
  });

  it('takes the earlier of a time the clocks repeat', () => {
    const resolved = resolveWallTime(wall(9, 27, 2, 30), paris);

    expect(toIsoWithOffset(resolved, paris)).toBe('2030-10-27T02:30:00+02:00');
    expect(resolved.toISOString()).toBe('2030-10-27T00:30:00.000Z');
  });

  it('reads a time in UTC as is', () => {
    expect(resolveWallTime(wall(2, 31, 2, 30), 'UTC').toISOString()).toBe(
      '2030-03-31T02:30:00.000Z'
    );
  });
});

describe('hasHostTargets', () => {
  it('finds hosts among hosts, host groups and pollers only', () => {
    expect(
      hasHostTargets({
        hostGroups: [],
        hosts: [],
        pollers: [{ id: 5, name: 'p' }]
      })
    ).toBe(true);
    expect(hasHostTargets({ hostGroups: [], hosts: [], pollers: [] })).toBe(
      false
    );
  });
});

describe('toAddDowntimesPayload', () => {
  const options = { canScheduleServices: true, timezone: 'UTC' };

  it('sends a fixed downtime without a duration, its comment on one line', () => {
    expect(toAddDowntimesPayload(values(), options)).toEqual({
      comment: 'Disk replacement',
      end_time: '2030-01-10T12:00:00+00:00',
      fixed: true,
      host_group_ids: [],
      poller_ids: [],
      resources: [{ host_id: 10 }],
      service_group_ids: [],
      start_time: '2030-01-10T10:00:00+00:00',
      with_services: true
    });
  });

  it('sends a flexible downtime for the duration typed', () => {
    expect(
      toAddDowntimesPayload(values({ kind: 'flexible' }), options)
    ).toMatchObject({ duration: 1800, fixed: false });
  });

  it('sends every kind of target, the groups and pollers by id', () => {
    expect(
      toAddDowntimesPayload(
        values({
          hostGroups: [{ id: 3, name: 'Linux' }],
          pollers: [{ id: '5', name: 'Paris' }],
          serviceGroups: [{ id: 4, name: 'Web' }],
          services: [{ id: '11:21', name: 'db-01 / MySQL' }]
        }),
        options
      )
    ).toMatchObject({
      host_group_ids: [3],
      poller_ids: [5],
      resources: [{ host_id: 10 }, { host_id: 11, service_id: 21 }],
      service_group_ids: [4]
    });
  });

  it('asks for the services of the hosts only with hosts and the service right', () => {
    expect(
      toAddDowntimesPayload(values({ hosts: [] }), options).with_services
    ).toBe(false);
    expect(
      toAddDowntimesPayload(values(), {
        ...options,
        canScheduleServices: false
      }).with_services
    ).toBe(false);
  });
});

describe('toFieldViolations', () => {
  it('puts each violation on the fields of its property, the rest aside', () => {
    expect(
      toFieldViolations(
        '[end_time] The end must be in the future.\n[resources[0].host_id] Unknown host.\n[poller_ids] Unknown poller.\n[with_services] Not allowed.\nSomething else.\n'
      )
    ).toEqual({
      fields: {
        endTime: 'The end must be in the future.',
        hosts: 'Unknown host.',
        pollers: 'Unknown poller.',
        services: 'Unknown host.'
      },
      others: ['Not allowed.', 'Something else.']
    });
  });

  it('keeps the first violation of a field', () => {
    expect(
      toFieldViolations('[duration] Too long.\n[duration] Not whole.').fields
    ).toEqual({ duration: 'Too long.' });
  });
});
