import { getFieldErrors } from './getFieldErrors';

const fieldNames = ['name', 'alias', 'geoCoords'];

describe('getFieldErrors', () => {
  it('puts a violation on the field its property path names', () => {
    expect(
      getFieldErrors(
        '[name] This name is already used by another service group.\n',
        fieldNames
      )
    ).toEqual({
      fields: { name: 'This name is already used by another service group.' },
      rest: null
    });
  });

  it('reads a snake_case property path as the camelCase field', () => {
    expect(
      getFieldErrors('[geo_coords] Invalid coordinates.\n', fieldNames)
    ).toEqual({
      fields: { geoCoords: 'Invalid coordinates.' },
      rest: null
    });
  });

  it('keeps a violation on a property the form has no field for', () => {
    expect(
      getFieldErrors(
        '[name] Already used.\n[service_ids] The service 12 cannot be used.\n',
        fieldNames
      )
    ).toEqual({
      fields: { name: 'Already used.' },
      rest: '[service_ids] The service 12 cannot be used.'
    });
  });

  it('keeps a message that names no property', () => {
    expect(
      getFieldErrors(
        'A service group took this name while the request was processed',
        fieldNames
      )
    ).toEqual({
      fields: {},
      rest: 'A service group took this name while the request was processed'
    });
  });

  it('shows every reason a field is refused for', () => {
    expect(
      getFieldErrors('[alias] Too long.\n[alias] Forbidden character.\n', [
        'alias'
      ])
    ).toEqual({
      fields: { alias: 'Too long.\nForbidden character.' },
      rest: null
    });
  });
});
