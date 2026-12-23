import {
  aiAlertCorrelationEndpoint,
  aiAvailabilityEndpoint,
  aiGraphExplanationEndpoint,
  aiIncidentSummaryEndpoint,
  aiResourceExplanationEndpoint,
  aiResourceFilterEndpoint,
  buildTimelineWindowEndpoint
} from './endpoints';

describe('AI assistance endpoints', () => {
  it('are relative to the new kernel base, which the calls pass as baseEndpoint', () => {
    const urls = [
      aiAlertCorrelationEndpoint,
      aiAvailabilityEndpoint,
      aiGraphExplanationEndpoint,
      aiIncidentSummaryEndpoint,
      aiResourceExplanationEndpoint,
      aiResourceFilterEndpoint
    ];

    expect(urls.every((url) => url.startsWith('/ai/'))).toBe(true);
  });
});

describe('buildTimelineWindowEndpoint', () => {
  const endpoint = '/centreon/api/latest/monitoring/hosts/1/timeline';

  it('filters the events of the resource on the start of the window', () => {
    const url = buildTimelineWindowEndpoint({
      endpoint,
      limit: 100,
      since: '2026-12-15T10:00:00.000Z'
    });

    expect(url.startsWith(`${endpoint}?`)).toBe(true);

    const search = new URLSearchParams(url.split('?')[1]);

    expect(search.get('limit')).toBe('100');
    expect(search.get('page')).toBe('1');
    expect(JSON.parse(search.get('search') as string)).toEqual({
      $and: [{ $or: [{ date: { $gt: '2026-12-15T10:00:00.000Z' } }] }]
    });
  });

  it('sends no date filter when the start of the window is empty', () => {
    const url = buildTimelineWindowEndpoint({
      endpoint,
      limit: 100,
      since: ''
    });

    expect(url.includes('search=')).toBe(false);
  });
});
