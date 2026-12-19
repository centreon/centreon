import { Link } from '@mui/material';

import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { toSession } from './toSession';

// The page the user last loaded, under its translated menu name, linking to
// it. Empty when the page is unknown.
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
