import { getActionOutcome } from './getActionOutcome';

describe('getActionOutcome', () => {
  it('takes a confirmed answer as done', () => {
    expect(getActionOutcome({ isError: false, message: '' })).toBe('done');
  });

  it.each([
    [403, 'Forbidden'],
    [409, 'LDAP authentication is disabled'],
    [500, 'Internal error']
  ])(
    'takes an error the API answered, %d, as refused',
    (statusCode, message) => {
      expect(getActionOutcome({ isError: true, message, statusCode })).toBe(
        'refused'
      );
    }
  );

  it.each([
    ['no response at all', 0],
    ['a bad gateway', 502],
    ['an unavailable server', 503],
    ['a gateway timeout', 504]
  ])('takes %s as unconfirmed', (_, statusCode) => {
    expect(
      getActionOutcome({ isError: true, message: 'Failed', statusCode })
    ).toBe('unconfirmed');
  });

  it.each([
    ['an unreadable error body', null],
    ['an HTML page', '<html></html>'],
    ['nothing', undefined]
  ])('takes %s as unconfirmed', (_, response) => {
    expect(getActionOutcome(response)).toBe('unconfirmed');
  });
});
