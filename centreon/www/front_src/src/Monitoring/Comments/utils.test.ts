import type { Comment } from './models';
import { getResourceLabel, toResourcesPayload, toSingleLine } from './utils';

const comment = (overrides: Partial<Comment>): Comment => ({
  entryTime: '2026-12-10T09:30:00+00:00',
  host: { id: 10, name: 'web-01' },
  id: 1,
  persistent: true,
  resourceType: 'host',
  ...overrides
});

describe('toResourcesPayload', () => {
  it('turns the hosts and services picked into the resources the API takes', () => {
    expect(
      toResourcesPayload({
        hosts: [{ id: 10 }],
        services: [{ id: '10:20' }, { id: '11:21' }]
      })
    ).toEqual([
      { host_id: 10 },
      { host_id: 10, service_id: 20 },
      { host_id: 11, service_id: 21 }
    ]);
  });
});

describe('toSingleLine', () => {
  it('turns line breaks, tabulations and other control characters into single spaces', () => {
    expect(toSingleLine('  one\r\ntwo\n\nthree\tfour\u0000five  ')).toBe(
      'one two three four five'
    );
  });
});

describe('getResourceLabel', () => {
  it('names a host, a service on its host, and a meta service alone', () => {
    expect(getResourceLabel(comment({}))).toBe('web-01');
    expect(
      getResourceLabel(
        comment({
          resourceType: 'service',
          service: { description: 'HTTP', id: 20, name: 'HTTP' }
        })
      )
    ).toBe('web-01 / HTTP');
    expect(
      getResourceLabel(
        comment({
          host: { id: 30, name: '_Module_Meta' },
          resourceType: 'service',
          service: { description: 'meta_1', id: 40, name: 'Global latency' }
        })
      )
    ).toBe('Global latency');
  });
});
