import { defaultFilters } from '../utils';
import { getFoldersEndpoint, getImagesEndpoint } from './endpoints';

const parse = (endpoint: string): URL =>
  new URL(endpoint, 'https://centreon.example');

const listing = {
  filters: defaultFilters,
  limit: 30,
  page: 2,
  sortField: 'folder' as const,
  sortOrder: 'asc' as const
};

describe('getImagesEndpoint', () => {
  it('asks for a page of images sorted by folder, then by name, without any filter', () => {
    const url = parse(getImagesEndpoint(listing));

    expect(url.pathname).toBe('/administration/images');
    expect(url.searchParams.get('page')).toBe('2');
    expect(url.searchParams.get('itemsPerPage')).toBe('30');
    expect(url.searchParams.get('sort[folder]')).toBe('asc');
    expect(url.searchParams.get('sort[name]')).toBe('asc');
    expect(url.searchParams.has('search')).toBe(false);
    expect(url.searchParams.has('folder_id')).toBe(false);
  });

  it('sorts by name alone', () => {
    const url = parse(
      getImagesEndpoint({ ...listing, sortField: 'name', sortOrder: 'desc' })
    );

    expect(url.searchParams.get('sort[name]')).toBe('desc');
    expect(url.searchParams.has('sort[folder]')).toBe(false);
  });

  it('sends the search, trimmed, and the folder', () => {
    const url = parse(
      getImagesEndpoint({
        ...listing,
        filters: { folderId: 4, search: ' logo ' }
      })
    );

    expect(url.searchParams.get('search')).toBe('logo');
    expect(url.searchParams.get('folder_id')).toBe('4');
  });

  it('sends no search made of spaces only', () => {
    const url = parse(
      getImagesEndpoint({
        ...listing,
        filters: { folderId: null, search: '  ' }
      })
    );

    expect(url.searchParams.has('search')).toBe(false);
  });
});

describe('getFoldersEndpoint', () => {
  it('asks for a page of the largest size the API serves, sorted by name', () => {
    const url = parse(getFoldersEndpoint(3));

    expect(url.pathname).toBe('/administration/images/folders');
    expect(url.searchParams.get('page')).toBe('3');
    expect(url.searchParams.get('itemsPerPage')).toBe('100');
    expect(url.searchParams.get('sort[name]')).toBe('asc');
  });
});
