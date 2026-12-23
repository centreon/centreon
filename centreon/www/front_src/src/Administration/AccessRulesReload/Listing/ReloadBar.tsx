import { Refresh as ReloadIcon } from '@mui/icons-material';

import { Button } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReloadAccessRules } from '../hooks/useReloadAccessRules';
import type { ConnectedUser } from '../models';
import {
  labelReloadForEveryone,
  labelReloadForSelection
} from '../translatedLabels';

interface Props {
  onReloaded: () => void;
  selectedUsers: Array<ConnectedUser>;
}

// One button, whose label tells who it reloads the access rules for.
const ReloadBar = ({ onReloaded, selectedUsers }: Props): ReactElement => {
  const { t } = useTranslation();
  const { isReloading, reload } = useReloadAccessRules();
  const hasSelection = selectedUsers.length > 0;

  const reloadUsers = async (): Promise<void> => {
    const isAccepted = await reload(
      hasSelection ? selectedUsers.map(({ id }) => id) : undefined
    );

    if (isAccepted) {
      onReloaded();
    }
  };

  return (
    <Button
      disabled={isReloading}
      icon={<ReloadIcon />}
      iconVariant="start"
      onClick={reloadUsers}
      size="small"
    >
      {t(hasSelection ? labelReloadForSelection : labelReloadForEveryone)}
    </Button>
  );
};

export default ReloadBar;
