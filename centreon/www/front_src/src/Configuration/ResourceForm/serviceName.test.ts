import type { TFunction } from 'i18next';

import { getServiceNameSchema, serviceNameMaxLength } from './serviceName';

const t = ((label: string): string => label) as TFunction;

const schema = getServiceNameSchema({ label: 'Name', t });

const isValid = (value: string): boolean => schema.isValidSync(value);

describe('getServiceNameSchema', () => {
  it('accepts a name of the maximum length', () => {
    expect(isValid('a'.repeat(serviceNameMaxLength))).toBe(true);
  });

  it('refuses a name one character over the maximum length', () => {
    expect(isValid('a'.repeat(serviceNameMaxLength + 1))).toBe(false);
  });

  it('measures the length of the name the server stores', () => {
    // Trimmed and with inner runs of spaces collapsed, this is 200 long.
    const half = 'a'.repeat(serviceNameMaxLength / 2);
    const name = `  ${half}    ${half.slice(1)}  `;

    expect(isValid(name)).toBe(true);
    expect(isValid(`${name}ab`)).toBe(false);
  });

  it.each([
    ['a tab', 'cpu\tload'],
    ['a line feed', 'cpu\nload'],
    ['a delete character', 'cpu\u007Fload']
  ])('refuses a name with %s', (_case, name) => {
    expect(isValid(name)).toBe(false);
  });

  it('refuses a character the legacy configuration strips', () => {
    expect(isValid('cpu$load')).toBe(false);
  });

  it('refuses a blank name', () => {
    expect(isValid('   ')).toBe(false);
  });
});
