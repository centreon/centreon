import {
  membersPageDecoder,
  pickerOptionsDecoder,
  reportDecoder
} from './decoders';

const status = (
  value: string,
  alerts: number | null,
  percentageOfKnownTime: number | null
) => ({
  '@type': 'StatusAvailabilityOutput',
  alerts,
  duration: 3600,
  percentage: 4.17,
  percentage_of_known_time: percentageOfKnownTime,
  status: value
});

describe('availability decoders', () => {
  it('reads a report, its period and the average of its services', async () => {
    const report = await reportDecoder.decodeToPromise({
      '@id': '/centreon/api/reporting/availability/hosts/14',
      '@type': 'HostAvailability',
      id: 14,
      name: 'web-01',
      period: {
        end: '2026-11-09T00:00:00+00:00',
        preset: null,
        reported_duration: 604_800,
        start: '2026-11-02T00:00:00+00:00',
        timezone: 'UTC'
      },
      services: {
        count: 2,
        statuses: [status('ok', 1, 100)],
        total_alerts: 1
      },
      statuses: [status('up', 2, 95.45), status('undetermined', null, null)],
      total_alerts: 2
    });

    expect(report.period.reportedDuration).toBe(604_800);
    expect(report.statuses[1]).toEqual({
      alerts: null,
      duration: 3600,
      percentage: 4.17,
      percentageOfKnownTime: null,
      status: 'undetermined'
    });
    expect(report.services?.count).toBe(2);
    expect(report.memberCount).toBeUndefined();
  });

  it('refuses an unknown status', async () => {
    await expect(
      membersPageDecoder.decodeToPromise({
        member: [
          {
            id: 1,
            name: 'web-01',
            statuses: [status('flapping', 0, 0)],
            total_alerts: 0
          }
        ],
        totalItems: 1
      })
    ).rejects.toBeDefined();
  });

  it('reads the options of a picker as the autocomplete expects them', async () => {
    expect(
      await pickerOptionsDecoder.decodeToPromise({
        member: [{ '@type': 'ResourceReferenceOutput', id: 3, name: 'hg' }],
        totalItems: 41
      })
    ).toEqual({
      meta: { limit: 30, page: 1, total: 41 },
      result: [{ id: 3, name: 'hg' }]
    });
  });
});
