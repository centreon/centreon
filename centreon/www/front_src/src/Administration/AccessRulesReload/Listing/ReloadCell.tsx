import { Refresh as ReloadIcon } from '@mui/icons-material';

import type { ComponentColumnProps } from '@centreon/ui';
import { IconButton } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadAccessRules } from '../hooks/useReloadAccessRules';
import { labelReloadForUser } from '../translatedLabels';
import { toConnectedUser } from './toConnectedUser';

const ReloadCell = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { isReloading, reload } = useReloadAccessRules();
  const { id, name } = toConnectedUser(row);
  const label = t(labelReloadForUser, {
    interpolation: { escapeValue: false },
    name
  });

  return (
    <IconButton
      aria-label={label}
      disabled={isReloading}
      icon={<ReloadIcon fontSize="small" />}
      onClick={() => reload([id])}
      size="small"
      title={label}
      variant="ghost"
    />
  );
};

export default ReloadCell;
