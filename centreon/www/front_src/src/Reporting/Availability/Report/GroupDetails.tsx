import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Report } from '../models';
import { labelGroupAverageOf } from '../translatedLabels';

// How many members the report of a group averages.
const GroupDetails = ({ memberCount = 0 }: Report): ReactElement => {
  const { t } = useTranslation();

  return (
    <>
      {' · '}
      {t(labelGroupAverageOf, { count: memberCount })}
    </>
  );
};

export default GroupDetails;
