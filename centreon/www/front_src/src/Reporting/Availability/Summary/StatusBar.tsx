import { Box } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useStatusColors } from '../hooks/useStatusColors';
import type { StatusAvailability } from '../models';
import { statusLabels } from '../statusLabels';

// The share of the period of each status, as one bar.
const StatusBar = ({
  label,
  statuses
}: {
  label: string;
  statuses: Array<StatusAvailability>;
}): ReactElement => {
  const { t } = useTranslation();
  const colors = useStatusColors();

  return (
    <div
      aria-label={label}
      className="flex h-3 w-full min-w-24 overflow-hidden rounded-sm"
      role="img"
    >
      {statuses
        .filter(({ percentage }) => percentage > 0)
        .map(({ percentage, status }) => (
          <Box
            key={status}
            sx={{ backgroundColor: colors[status], flexGrow: percentage }}
            title={`${t(statusLabels[status])}: ${percentage}%`}
          />
        ))}
    </div>
  );
};

export default StatusBar;
