import { customFetch } from '@centreon/ui';

import fetchMock from 'jest-fetch-mock';

import { getActionOutcome, unconfirmedStatusCodes } from './getActionOutcome';

describe('getActionOutcome', () => {
  it('takes a confirmed answer as done', () => {
    expect(getActionOutcome({ isError: false, message: '' })).toBe('done');
  });

  it.each([
    [403, 'Forbidden'],
    [404, 'User not found'],
    [409, 'A user may not end their own sessions this way']
  ])(
    'takes a client error the API answered, %d, as refused',
    (statusCode, message) => {
      expect(getActionOutcome({ isError: true, message, statusCode })).toBe(
        'refused'
      );
    }
  );

  it.each([
    ['no response at all', 0],
    ['an internal error, after which the action may be committed', 500],
    ['a bad gateway', 502],
    ['an unavailable server', 503],
    ['a gateway timeout', 504]
  ])('takes %s as unconfirmed', (_, statusCode) => {
    expect(
      getActionOutcome({ isError: true, message: 'Failed', statusCode })
    ).toBe('unconfirmed');
  });

  it.each([
    ['an unreadable answer', null],
    ['nothing', undefined]
  ])('takes %s as unconfirmed', (_, response) => {
    expect(getActionOutcome(response)).toBe('unconfirmed');
  });

  it('takes an HTML error page as unconfirmed: customFetch reads it as an error with its status', async () => {
    fetchMock.mockResponseOnce('<html><body>Internal error</body></html>', {
      headers: { 'Content-Type': 'text/html' },
      status: 500
    });

    const response = await customFetch({
      endpoint: '/administration/sessions/users/2',
      isMutation: true,
      method: 'DELETE'
    });

    expect(response).toMatchObject({ isError: true, statusCode: 500 });
    expect(getActionOutcome(response)).toBe('unconfirmed');
  });

  it('takes every status the mutation leaves to the page as unconfirmed', () => {
    expect(unconfirmedStatusCodes).toEqual(
      expect.arrayContaining([0, 500, 502, 503, 504, 599])
    );
    unconfirmedStatusCodes.forEach((statusCode) => {
      expect(
        getActionOutcome({ isError: true, message: 'Failed', statusCode })
      ).toBe('unconfirmed');
    });
    expect(unconfirmedStatusCodes).not.toContain(403);
  });
});
