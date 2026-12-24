import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { MembersAvailability } from '../models';
import Section from '../Report/Section';
import { labelAlertCount } from '../translatedLabels';
import { getAvailability } from './getAvailability';
import StatusBar from './StatusBar';
import StatusLegend from './StatusLegend';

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
  const { toPercentage } = useFormat();
  const availability = getAvailability(members.statuses);

  return (
    <Section
      actions={
        <span className="text-xl font-medium">
          {availability === null ? '-' : toPercentage(availability)}
        </span>
      }
      description={description}
      title={title}
    >
      <StatusBar label={title} statuses={members.statuses} />
      <div className="flex flex-wrap items-center justify-between gap-4 text-sm">
        <StatusLegend
          items={members.statuses.map(({ percentage, status }) => ({
            status,
            value: toPercentage(percentage)
          }))}
        />
        <span>{t(labelAlertCount, { count: members.totalAlerts })}</span>
      </div>
    </Section>
  );
};

export default AverageMember;
