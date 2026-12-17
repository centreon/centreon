import {
  getByteLength,
  hasForbiddenCharacters,
  isReadableByTheGraphs,
  toGraphPattern
} from './metricPattern';

describe('metric pattern', () => {
  it('builds the pattern the graphs build', () => {
    expect(toGraphPattern('disk_*_used')).toBe('^disk_.*_used$');
    expect(toGraphPattern('/var')).toBe('^\\/var$');
  });

  it.each([
    ['traffic_in', true],
    ['disk_*_used', true],
    ['/var', true],
    ['disk\\[1\\]', true],
    ['disk[1', false],
    ['used(', false],
    ['+used', false]
  ])('tells whether the graphs can read %s', (value, isReadable) => {
    expect(isReadableByTheGraphs(value)).toBe(isReadable);
  });

  it('leaves to the API what only PCRE reads', () => {
    expect(isReadableByTheGraphs('(?>atomic)')).toBe(true);
    expect(isReadableByTheGraphs('a++')).toBe(true);
  });

  it('spots the characters the API refuses', () => {
    expect(hasForbiddenCharacters('traffic_in')).toBe(false);
    expect(hasForbiddenCharacters('a<b')).toBe(true);
    expect(hasForbiddenCharacters('a\tb')).toBe(true);
    expect(hasForbiddenCharacters('a\u007fb')).toBe(true);
  });

  it('counts the bytes of the UTF-8 encoding', () => {
    expect(getByteLength('abc')).toBe(3);
    expect(getByteLength('é')).toBe(2);
    expect(getByteLength('€')).toBe(3);
    expect(getByteLength('😀')).toBe(4);
  });
});
