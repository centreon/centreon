import type { TFunction } from 'i18next';

import { getDeleteWarning } from './deleteWarning';
import {
  labelHidesResourcesFromRulesWarning,
  labelHidesResourcesWarning
} from './translatedLabels';

const t = ((label: string) => label) as TFunction;
const buildRow = (accessGroupsCount: number) => ({
  accessGroupsCount,
  id: 1,
  isActivated: true,
  name: 'Operators'
});

describe('Deletion warning of a resource access', () => {
  it('agrees with the number of rules', () => {
    expect(getDeleteWarning({ rows: [buildRow(1)], t })).toBe(
      labelHidesResourcesWarning
    );
    expect(getDeleteWarning({ rows: [buildRow(2)], t })).toBe(
      labelHidesResourcesFromRulesWarning
    );
  });
});
