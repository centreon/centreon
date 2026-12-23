import type { TFunction } from 'i18next';

import type { ResourceRow } from '../../Configuration/models';
import {
  labelLosesActionsFromRulesWarning,
  labelLosesActionsWarning,
  labelSomeLoseActionsWarning
} from './translatedLabels';

const getCount = (row: ResourceRow): number =>
  (row.accessGroupsCount as number | undefined) ?? 0;

export const getDeleteWarning = ({
  rows,
  t
}: {
  rows: Array<ResourceRow>;
  t: TFunction;
}): string | null => {
  // A disabled action access allows nothing to lose.
  const linkedRows = rows.filter((row) => row.isActivated && getCount(row) > 0);

  if (linkedRows.length === 0) {
    return null;
  }

  // No total over several rows: a rule they share would count twice.
  if (rows.length > 1) {
    return t(labelSomeLoseActionsWarning);
  }

  const count = getCount(linkedRows[0]);

  return t(
    count === 1 ? labelLosesActionsWarning : labelLosesActionsFromRulesWarning,
    { count }
  );
};
