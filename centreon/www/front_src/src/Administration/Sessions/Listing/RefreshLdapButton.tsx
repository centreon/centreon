import SyncIcon from '@mui/icons-material/Sync';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import { useIsBusy } from '../hooks/useIsBusy';
import {
  labelAdministratorSessionsProtected,
  labelCannotSynchronizeYourself,
  labelSynchronizeLdap
} from '../translatedLabels';
import { toSession } from './toSession';

// For an LDAP user only: asks for confirmation first.
const RefreshLdapButton = ({
  row
}: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const { id: viewerId } = useAtomValue(userAtom);
  const isBusy = useIsBusy();
  const askConfirmation = useSetAtom(ldapSynchronizationUserAtom);
  const { actions, ldap, user } = toSession(row);

  // The API refuses what it does not offer: say why.
  const getTitle = (): string => {
    if (user.id === viewerId) {
      return labelCannotSynchronizeYourself;
    }

    return actions?.requestLdapSynchronization
      ? labelSynchronizeLdap
      : labelAdministratorSessionsProtected;
  };

  if (ldap === null) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelSynchronizeLdap)}
      disabled={isBusy || !actions?.requestLdapSynchronization}
      onClick={() => askConfirmation(user)}
      size="small"
      title={t(getTitle())}
    >
      <SyncIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshLdapButton;
