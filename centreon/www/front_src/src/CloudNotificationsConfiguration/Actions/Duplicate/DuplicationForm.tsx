// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Formik } from 'formik';
import { useAtomValue, useSetAtom } from 'jotai';
import { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { duplicatedNotificationAtom, isPanelOpenAtom } from '../../atom';
import {
  labelFailedToDuplicateNotification,
  labelNotificationDuplicated
} from '../../translatedLabels';
import useDuplicateRequest from '../api/useDuplicateRequest';
import { DuplicateConfirmationDialog, useDuplicate } from '.';
import useValidateName from './useValidateName';

const DuplicationForm = (): ReactElement => {
  const { validationSchema } = useValidateName();
  const { t } = useTranslation();
  const { closeDialog } = useDuplicate();
  const notification = useAtomValue(duplicatedNotificationAtom);
  const setIsPanelOpen = useSetAtom(isPanelOpenAtom);

  const onSettled = (): void => {
    closeDialog();
    setIsPanelOpen(false);
  };

  // Here only: each use of it loads the rule, and tells its failure.
  const { isNotificationLoaded, submit } = useDuplicateRequest({
    labelFailed: t(labelFailedToDuplicateNotification),
    labelSuccess: t(labelNotificationDuplicated),
    notificationId: notification?.id,
    onSettled,
    payload: notification?.notification
  });

  return (
    <Formik
      initialValues={{ name: '' }}
      onSubmit={submit}
      validationSchema={validationSchema}
    >
      <DuplicateConfirmationDialog
        isNotificationLoaded={isNotificationLoaded}
      />
    </Formik>
  );
};

export default DuplicationForm;
