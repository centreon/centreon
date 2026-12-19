import SyncIcon from '@mui/icons-material/Sync';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import { labelSynchronizeLdap } from '../translatedLabels';
import { toSession } from './toSession';

// For an LDAP user only: asks for confirmation first.
const RefreshLdapButton = ({
  row
}: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const askConfirmation = useSetAtom(ldapSynchronizationUserAtom);
  const { ldap, user } = toSession(row);

  if (ldap === null) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelSynchronizeLdap)}
      onClick={() => askConfirmation(user)}
      size="small"
      title={t(labelSynchronizeLdap)}
    >
      <SyncIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshLdapButton;
