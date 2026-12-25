import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { severityDotClasses } from './appearanceClasses';
import HandledStateIcons from './HandledStateIcons';
import type { ServiceProblem } from './models';
import { severityLabels } from './statusLabels';

interface Props {
  problem: ServiceProblem;
}

const ServiceProblemRow = ({ problem }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <li className="flex min-w-0 items-center gap-1.5">
      <span
        aria-hidden
        className={`size-2 shrink-0 rounded-full ${severityDotClasses[problem.status]}`}
      />
      <Typography className="min-w-0 flex-1 truncate" variant="caption">
        {problem.name}
      </Typography>
      <HandledStateIcons
        isAcknowledged={problem.isAcknowledged}
        isInDowntime={problem.isInDowntime}
      />
      <Typography className="shrink-0 text-text-secondary" variant="caption">
        {t(severityLabels[problem.status])}
      </Typography>
    </li>
  );
};

export default ServiceProblemRow;
