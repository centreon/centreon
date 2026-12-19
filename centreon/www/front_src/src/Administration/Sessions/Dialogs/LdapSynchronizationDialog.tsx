import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom } from '../atoms';
import { useRequestLdapSynchronization } from '../hooks/useRequestLdapSynchronization';
import {
  labelCancel,
  labelConfirm,
  labelLdapSynchronizationConfirmation,
  labelRefreshLdap
} from '../translatedLabels';

// The legacy confirmation, before the LDAP user's sessions end. Stays open on
// a refusal, which the API's message tells.
const LdapSynchronizationDialog = (): ReactElement => {
  const { t } = useTranslation();
  const [user, setUser] = useAtom(ldapSynchronizationUserAtom);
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
            name: user?.name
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
