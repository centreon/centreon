import type { TFunction } from 'i18next';

import { getDeleteWarning } from './deleteWarning';
import {
  labelLosesActionsFromRulesWarning,
  labelLosesActionsWarning
} from './translatedLabels';

const t = ((label: string) => label) as TFunction;
const buildRow = (accessGroupsCount: number) => ({
  accessGroupsCount,
  id: 1,
  isActivated: true,
  name: 'Operators'
});

describe('Deletion warning of an action access', () => {
  it('agrees with the number of rules', () => {
    expect(getDeleteWarning({ rows: [buildRow(1)], t })).toBe(
      labelLosesActionsWarning
    );
    expect(getDeleteWarning({ rows: [buildRow(2)], t })).toBe(
      labelLosesActionsFromRulesWarning
    );
  });
});
