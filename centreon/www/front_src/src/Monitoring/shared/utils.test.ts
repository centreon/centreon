import type { MonitoredResource } from './models';
import {
  getActionableRows,
  getResourceKind,
  getResourceLabel,
  readAddFormDeepLink,
  toReasons,
  toResourcesPayload,
  toSingleLine
} from './utils';

const resource = (
  overrides: Partial<MonitoredResource>
): MonitoredResource => ({
  host: { id: 10, name: 'web-01' },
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
    expect(getResourceLabel(resource({}))).toBe('web-01');
    expect(
      getResourceLabel(
        resource({
          resourceType: 'service',
          service: { description: 'HTTP', id: 20, name: 'HTTP' }
        })
      )
    ).toBe('web-01 / HTTP');
    expect(
      getResourceLabel(
        resource({
          host: { id: 30, name: '_Module_Meta' },
          resourceType: 'service',
          service: { description: 'meta_1', id: 40, name: 'Global latency' }
        })
      )
    ).toBe('Global latency');
  });
});

describe('getResourceKind', () => {
  it('tells a business activity from a plain service by its host', () => {
    expect(
      getResourceKind(
        resource({
          host: { id: 50, name: '_Module_BAM_1' },
          resourceType: 'service',
          service: { description: 'ba_1', id: 60, name: 'Web shop' }
        })
      )
    ).toBe('businessActivity');
    expect(
      getResourceKind(
        resource({
          host: { id: 50, name: '_Module_Other' },
          resourceType: 'service',
          service: { description: 'x', id: 60, name: 'x' }
        })
      )
    ).toBe('service');
  });
});

describe('readAddFormDeepLink', () => {
  const read = (query: string): ReturnType<typeof readAddFormDeepLink> =>
    readAddFormDeepLink(new URLSearchParams(query));

  it('reads a host, a service, or nothing, never the name given', () => {
    expect(read('mode=add&host_id=10&name=web-01')).toEqual({
      hostId: 10,
      isReadable: true,
      serviceId: null
    });
    expect(read('mode=add&host_id=10&service_id=20&name=a%20%2F%20b')).toEqual({
      hostId: 10,
      isReadable: true,
      serviceId: 20
    });
    expect(read('mode=add')).toEqual({
      hostId: null,
      isReadable: true,
      serviceId: null
    });
  });

  it.each([
    'mode=add&host_id=10&service_id=',
    'mode=add&host_id=abc',
    'mode=add&host_id=-3',
    'mode=add&host_id=1.5',
    'mode=add&host_id=1e1',
    'mode=add&host_id=0x10',
    'mode=add&host_id=%207%20',
    'mode=add&host_id=0',
    'mode=add&host_id=99999999999999999999',
    'mode=add&service_id=20'
  ])('refuses %s', (query) => {
    expect(read(query)).toEqual({ isReadable: false });
  });
});

describe('getActionableRows', () => {
  it('takes the selected rows as the listing shows them now, if allowed', () => {
    const rows = [
      { active: false, id: 1 },
      { active: true, id: 2 },
      { active: true, id: 3 }
    ];

    expect(
      getActionableRows({
        isAllowed: ({ active }) => active,
        rows,
        // As picked: row 1 was active then, row 4 is gone since.
        selected: [1, 2, 4].map((id) => ({ active: true, id }))
      })
    ).toEqual([{ active: true, id: 2 }]);
  });
});

describe('toReasons', () => {
  it('says once a reason the failures share, and at most three', () => {
    expect(toReasons(['Gone', 'Gone'])).toBe('Gone');
    expect(toReasons(['A', 'B', 'A'])).toBe('A; B');
    expect(toReasons(['A', 'B', 'C', 'D'])).toBe('A; B; C; …');
  });
});
