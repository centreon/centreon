import { getUserInitials } from './getUserInitials';

describe('getUserInitials', () => {
  it.each([
    ['admin admin', 'AA'],
    ['John Doe', 'JD'],
    ['jane_doe', 'JD'],
    ['admin', 'AD'],
    ['  x  ', 'X'],
    ['', '?'],
    [null, '?']
  ])('pictures %p as %p', (name, expected) => {
    expect(getUserInitials(name)).toBe(expected);
  });
});
