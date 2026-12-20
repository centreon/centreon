import { Link } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { toSession } from './toSession';

// The menu page the browser was last on, under its translated name, linking
// to it. Empty when unknown, or withheld from the viewer.
const PositionCell = ({ row }: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const { position } = toSession(row);

  if (position === null) {
    return null;
  }

  return (
    <Link component={RouterLink} to={position.url} underline="hover">
      {t(position.name)}
    </Link>
  );
};

export default PositionCell;
