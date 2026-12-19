import SyncIcon from '@mui/icons-material/Sync';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import {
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
  const askConfirmation = useSetAtom(ldapSynchronizationUserAtom);
  const { actions, ldap, user } = toSession(row);
  // the API refuses it too: it would end the session of this very page
  const isOwnSession = user.id === viewerId;

  if (ldap === null) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelSynchronizeLdap)}
      disabled={!actions?.requestLdapSynchronization}
      onClick={() => askConfirmation(user)}
      size="small"
      title={t(
        isOwnSession ? labelCannotSynchronizeYourself : labelSynchronizeLdap
      )}
    >
      <SyncIcon fontSize="small" />
    </IconButton>
  );
};

export default RefreshLdapButton;
