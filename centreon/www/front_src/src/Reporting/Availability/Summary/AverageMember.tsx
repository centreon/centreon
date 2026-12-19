import { Typography } from '@mui/material';

import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { MembersAvailability } from '../models';
import { statusLabels } from '../statusLabels';
import { labelAlerts } from '../translatedLabels';
import { formatPercentage } from './formatPercentage';
import StatusBar from './StatusBar';
import StatusDot from './StatusDot';

// The availability of the average member of a set, in one line: as the
// legacy "Average" row of the services of a host.
const AverageMember = ({
  description,
  members,
  title
}: {
  description: string;
  members: MembersAvailability;
  title: string;
}): ReactElement => {
  const { t } = useTranslation();
  const { locale } = useAtomValue(userAtom);

  return (
    <section
      aria-label={title}
      className="flex flex-col gap-2 rounded-sm border border-solid border-divider bg-background-paper p-4"
    >
      <div>
        <Typography component="h2" variant="h6">
          {title}
        </Typography>
        <Typography className="text-text-secondary" variant="body2">
          {description}
        </Typography>
      </div>
      <StatusBar label={title} statuses={members.statuses} />
      <ul className="m-0 flex list-none flex-wrap gap-4 p-0 text-sm">
        {members.statuses.map(({ percentage, status }) => (
          <li className="flex items-center gap-1" key={status}>
            <StatusDot status={status} />
            {t(statusLabels[status])}{' '}
            {formatPercentage({ locale: locale ?? 'en', value: percentage })}
          </li>
        ))}
        <li>
          {t(labelAlerts)} {members.totalAlerts}
        </li>
      </ul>
    </section>
  );
};

export default AverageMember;
