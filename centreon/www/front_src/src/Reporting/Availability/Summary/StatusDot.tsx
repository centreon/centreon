import { Box } from '@mui/material';

import type { ReactElement } from 'react';

import { useStatusColors } from '../hooks/useStatusColors';
import type { AvailabilityStatus } from '../models';

// The colour of a status, as a legend.
const StatusDot = ({
  status
}: {
  status: AvailabilityStatus;
}): ReactElement => {
  const colors = useStatusColors();

  return (
    <Box
      aria-hidden
      className="inline-block h-3 w-3 shrink-0 rounded-full"
      sx={{ backgroundColor: colors[status] }}
    />
  );
};

export default StatusDot;
