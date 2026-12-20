import SyncIcon from '@mui/icons-material/Sync';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import { useIsBusy } from '../hooks/useIsBusy';
import { SessionActionRefusal } from '../models';
import {
  labelAdministratorSessionsProtected,
  labelCannotSynchronizeYourself,
  labelLdapAuthenticationDisabled,
  labelSynchronizeLdap
} from '../translatedLabels';
import { toSession } from './toSession';

const refusalLabels: Partial<Record<SessionActionRefusal, string>> = {
  [SessionActionRefusal.AdministratorSessions]:
    labelAdministratorSessionsProtected,
  [SessionActionRefusal.LdapAuthenticationDisabled]:
    labelLdapAuthenticationDisabled,
  [SessionActionRefusal.OwnSessions]: labelCannotSynchronizeYourself
};

// For an LDAP user only: asks for confirmation first.
const RefreshLdapButton = ({
  row
}: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const isBusy = useIsBusy();
  const askConfirmation = useSetAtom(ldapSynchronizationUserAtom);
  const { actions, ldap, user } = toSession(row);

  // Tell why the action is disabled: the user is the viewer, or an
  // administrator whom only an administrator may act on, or LDAP
  // authentication is disabled. The API tells which.
  const getTitle = (): string => {
    const refusal = actions?.requestLdapSynchronizationRefusal;

    return (refusal && refusalLabels[refusal]) || labelSynchronizeLdap;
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
