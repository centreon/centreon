import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import { useLastNonNull } from '../hooks/useLastNonNull';
import { useRequestLdapSynchronization } from '../hooks/useRequestLdapSynchronization';
import {
  labelCancel,
  labelConfirm,
  labelLdapSynchronizationConfirmation,
  labelRefreshLdap
} from '../translatedLabels';

// The user is logged out, which cannot be undone: confirm first. Stays open
// on a failure, which the snackbar tells.
const LdapSynchronizationDialog = (): ReactElement => {
  const { t } = useTranslation();
  const [user, setUser] = useAtom(ldapSynchronizationUserAtom);
  // the name stays while the dialog fades out
  const shownUser = useLastNonNull(user);
  const { isMutating, requestLdapSynchronization } =
    useRequestLdapSynchronization();

  const close = (): void => setUser(null);

  const confirm = async (): Promise<void> => {
    if (user === null) {
      return;
    }

    if (await requestLdapSynchronization(user.id)) {
      close();
    }
  };

  return (
    <Modal onClose={close} open={user !== null} size="small">
      <Modal.Header>{t(labelRefreshLdap)}</Modal.Header>
      <Modal.Body>
        <Typography>
          {/* React escapes the name: i18next must not escape it again. */}
          {t(labelLdapSynchronizationConfirmation, {
            interpolation: { escapeValue: false },
            name: shownUser?.name
          })}
        </Typography>
      </Modal.Body>
      <Modal.Actions
        disabled={isMutating}
        labels={{ cancel: t(labelCancel), confirm: t(labelConfirm) }}
        onCancel={close}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default LdapSynchronizationDialog;
