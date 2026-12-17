import { defaultFilters } from '../utils';
import { getDowntimesEndpoint, getFilterQueryParameters } from './endpoints';

const activeStatus = { name: 'status', value: 'scheduled,in_progress' };

describe('getFilterQueryParameters', () => {
  it('sends the active statuses alone for the default filters', () => {
    expect(getFilterQueryParameters(defaultFilters)).toEqual([activeStatus]);
  });

  it('sends each text filter that holds something, trimmed', () => {
    expect(
      getFilterQueryParameters({
        ...defaultFilters,
        author: 'jdoe',
        comment: 'disk',
        hostName: ' web ',
        search: 'backup',
        serviceName: '   '
      })
    ).toEqual([
      { name: 'search', value: 'backup' },
      { name: 'host_name[lk]', value: 'web' },
      { name: 'author[lk]', value: 'jdoe' },
      { name: 'comment[lk]', value: 'disk' },
      activeStatus
    ]);
  });

  it('narrows to one kind of resource only when one is picked', () => {
    expect(
      getFilterQueryParameters({ ...defaultFilters, types: ['host'] })
    ).toContainEqual({ name: 'type', value: 'host' });
    expect(
      getFilterQueryParameters({
        ...defaultFilters,
        types: ['host', 'service']
      }).map(({ name }) => name)
    ).not.toContain('type');
  });

  it('sends the statuses picked in their order, and every status for none', () => {
    expect(
      getFilterQueryParameters({
        ...defaultFilters,
        statuses: ['cancelled', 'scheduled']
      })
    ).toEqual([{ name: 'status', value: 'scheduled,cancelled' }]);
    expect(
      getFilterQueryParameters({ ...defaultFilters, statuses: [] })
    ).toEqual([
      { name: 'status', value: 'scheduled,in_progress,finished,cancelled' }
    ]);
  });

  it('narrows on recurrence only when asked', () => {
    expect(
      getFilterQueryParameters({ ...defaultFilters, recurrence: 'recurrent' })
    ).toContainEqual({ name: 'recurrent', value: 'true' });
    expect(
      getFilterQueryParameters({ ...defaultFilters, recurrence: 'oneOff' })
    ).toContainEqual({ name: 'recurrent', value: 'false' });
    expect(
      getFilterQueryParameters({ ...defaultFilters, recurrence: 'all' }).map(
        ({ name }) => name
      )
    ).not.toContain('recurrent');
  });
});

describe('getDowntimesEndpoint', () => {
  it('builds the listing endpoint with its pagination, sort and filters', () => {
    const endpoint = getDowntimesEndpoint({
      filters: { ...defaultFilters, search: 'a&b' },
      limit: 30,
      page: 2,
      sortField: 'end_time',
      sortOrder: 'asc'
    });
    // A base only to parse the relative endpoint.
    const url = new URL(endpoint, 'https://centreon.example');

    expect(url.pathname).toBe('/monitoring/downtimes');
    expect(url.searchParams.get('page')).toBe('2');
    expect(url.searchParams.get('itemsPerPage')).toBe('30');
    expect(url.searchParams.get('sort[end_time]')).toBe('asc');
    expect(url.searchParams.get('status')).toBe('scheduled,in_progress');
    // Encoded: the search cannot add a parameter of its own.
    expect(url.searchParams.get('search')).toBe('a&b');
  });
});
