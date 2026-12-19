import { useTheme } from '@mui/material';

import type { AvailabilityStatus } from '../models';

// The status colours of the theme, as the status chart widget draws them;
// the undetermined time, when no state is known, as a pending resource.
export const useStatusColors = (): Record<AvailabilityStatus, string> => {
  const { palette } = useTheme();

  return {
    critical: palette.statusBackground.error,
    down: palette.statusBackground.error,
    downtime: palette.action.inDowntimeBackground,
    ok: palette.statusBackground.success,
    undetermined: palette.statusBackground.pending,
    unknown: palette.statusBackground.unknown,
    unreachable: palette.statusBackground.unknown,
    up: palette.statusBackground.success,
    warning: palette.statusBackground.warning
  };
};
