import type { ResourceRow } from '../models';
import { isUnlocked } from './utils';

const row = (fields: Partial<ResourceRow>): ResourceRow =>
  ({ id: 1, name: 'template', ...fields }) as ResourceRow;

describe('isUnlocked', () => {
  it('lets a template known to be unlocked be changed', () => {
    expect(isUnlocked(row({ isLocked: false }))).toBe(true);
  });

  it('keeps a locked template read-only', () => {
    expect(isUnlocked(row({ isLocked: true }))).toBe(false);
  });

  it('keeps a template whose lock is not known yet read-only', () => {
    expect(isUnlocked(row({}))).toBe(false);
    expect(isUnlocked(undefined)).toBe(false);
  });
});
