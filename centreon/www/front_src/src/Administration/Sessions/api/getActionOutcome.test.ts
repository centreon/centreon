import { getActionOutcome } from './getActionOutcome';

describe('getActionOutcome', () => {
  it('takes a confirmed answer as done', () => {
    expect(getActionOutcome({ isError: false, message: '' })).toBe('done');
  });

  it('takes an error the API answered as refused', () => {
    expect(
      getActionOutcome({ isError: true, message: 'Forbidden', statusCode: 403 })
    ).toBe('refused');
  });

  it.each([
    ['an unreadable error body', null],
    ['an HTML page', '<html></html>'],
    ['nothing', undefined]
  ])('takes %s as unconfirmed', (_, response) => {
    expect(getActionOutcome(response)).toBe('unconfirmed');
  });
});
