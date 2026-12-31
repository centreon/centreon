import { isFormInUrl, toSearchParams } from './useSyncFormStateWithUrl';

const params = (search: string): URLSearchParams => new URLSearchParams(search);

describe('isFormInUrl', () => {
  const editForm = { id: 1, isOpen: true, mode: 'edit' as const };

  it('finds a record named by the URL', () => {
    expect(isFormInUrl(params('?id=1&mode=edit'), editForm)).toBe(true);
  });

  it('compares ids as numbers', () => {
    expect(isFormInUrl(params('?id=01&mode=edit'), editForm)).toBe(true);
  });

  it('tells another record apart', () => {
    expect(isFormInUrl(params('?id=3&mode=edit'), editForm)).toBe(false);
    expect(isFormInUrl(params('?mode=edit'), editForm)).toBe(false);
    expect(isFormInUrl(params('?mode=add'), editForm)).toBe(false);
  });

  it('finds a creation form, which names no record', () => {
    const addForm = { id: null, isOpen: true, mode: 'add' as const };

    expect(isFormInUrl(params('?mode=add'), addForm)).toBe(true);
    expect(isFormInUrl(params('?id=1&mode=edit'), addForm)).toBe(false);
  });

  it('finds a mass change, which the URL does not name', () => {
    const massChange = { id: null, isOpen: true, mode: 'massChange' as const };

    expect(isFormInUrl(params(''), massChange)).toBe(true);
    expect(isFormInUrl(params('?id=1&mode=edit'), massChange)).toBe(false);
  });
});

describe('toSearchParams', () => {
  it('names a record by its id', () => {
    expect(toSearchParams({ id: 4, isOpen: true, mode: 'edit' })).toEqual({
      id: '4',
      mode: 'edit'
    });
  });

  it('names a creation form without an id', () => {
    expect(toSearchParams({ id: null, isOpen: true, mode: 'add' })).toEqual({
      mode: 'add'
    });
  });
});
