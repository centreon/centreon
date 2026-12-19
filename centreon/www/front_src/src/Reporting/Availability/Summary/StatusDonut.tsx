import { PieChart } from '@centreon/ui';

import { filter } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useStatusColors } from '../hooks/useStatusColors';
import type { StatusAvailability } from '../models';
import { statusLabels } from '../statusLabels';

// The share of the period of each status.
const StatusDonut = ({
  statuses,
  title
}: {
  statuses: Array<StatusAvailability>;
  title: string;
}): ReactElement => {
  const { t } = useTranslation();
  const colors = useStatusColors();

  const arcs = filter(({ percentage }) => percentage > 0, statuses).map(
    ({ percentage, status }) => ({
      color: colors[status],
      label: t(statusLabels[status]),
      value: percentage
    })
  );

  return (
    <div aria-label={title} className="h-48 w-48 shrink-0" role="img">
      <PieChart
        data={arcs}
        displayLegend={false}
        opacity={1}
        unit="percentage"
        variant="donut"
      />
    </div>
  );
};

export default StatusDonut;
