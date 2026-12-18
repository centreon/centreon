import { defaultFilters } from '../utils';
import { getCommentsEndpoint, getFilterQueryParameters } from './endpoints';

describe('getFilterQueryParameters', () => {
  it('sends no parameter for the default filters', () => {
    expect(getFilterQueryParameters(defaultFilters)).toEqual([]);
  });

  it('sends each text filter that holds something, trimmed', () => {
    expect(
      getFilterQueryParameters({
        ...defaultFilters,
        author: 'jdoe',
        hostName: ' web ',
        search: 'disk',
        serviceName: '   ',
        text: 'replaced'
      })
    ).toEqual([
      { name: 'search', value: 'disk' },
      { name: 'host_name[lk]', value: 'web' },
      { name: 'author[lk]', value: 'jdoe' },
      { name: 'text[lk]', value: 'replaced' }
    ]);
  });

  it('narrows to one kind of resource only when one is picked', () => {
    expect(
      getFilterQueryParameters({ ...defaultFilters, types: ['service'] })
    ).toEqual([{ name: 'type', value: 'service' }]);
    expect(
      getFilterQueryParameters({
        ...defaultFilters,
        types: ['host', 'service']
      })
    ).toEqual([]);
  });

  it('keeps the persistent comments only when asked', () => {
    expect(
      getFilterQueryParameters({ ...defaultFilters, persistentOnly: true })
    ).toEqual([{ name: 'persistent', value: 'true' }]);
  });
});

describe('getCommentsEndpoint', () => {
  it('builds the listing endpoint with its pagination, sort and filters', () => {
    const endpoint = getCommentsEndpoint({
      filters: { ...defaultFilters, search: 'a&b' },
      limit: 30,
      page: 2,
      sortField: 'host_name',
      sortOrder: 'asc'
    });
    // A base only to parse the relative endpoint.
    const url = new URL(endpoint, 'https://centreon.example');

    expect(url.pathname).toBe('/monitoring/comments');
    expect(url.searchParams.get('page')).toBe('2');
    expect(url.searchParams.get('itemsPerPage')).toBe('30');
    expect(url.searchParams.get('sort[host_name]')).toBe('asc');
    // Encoded: the search cannot add a parameter of its own.
    expect(url.searchParams.get('search')).toBe('a&b');
  });
});
