import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { logoutUserAtom } from '../atoms';
import { useLogoutUser } from '../hooks/useLogoutUser';
import {
  labelCancel,
  labelConfirm,
  labelDisconnectUser,
  labelLogoutConfirmation
} from '../translatedLabels';

// Logging out cannot be undone: the user must log in again. Stays open on a
// failure, which the snackbar tells.
const LogoutDialog = (): ReactElement => {
  const { t } = useTranslation();
  const [user, setUser] = useAtom(logoutUserAtom);
  const { isMutating, logoutUser } = useLogoutUser();

  const close = (): void => setUser(null);

  const confirm = async (): Promise<void> => {
    if (user === null) {
      return;
    }

    if (await logoutUser(user.id)) {
      close();
    }
  };

  return (
    <Modal onClose={close} open={user !== null} size="small">
      <Modal.Header>{t(labelDisconnectUser)}</Modal.Header>
      <Modal.Body>
        <Typography>
          {/* React escapes the name: i18next must not escape it again. */}
          {t(labelLogoutConfirmation, {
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

export default LogoutDialog;
