import { ConfirmDialog } from '@centreon/ui';

import { FormikValues, useFormikContext } from 'formik';
import { useTranslation } from 'react-i18next';

import {
  labelDiscard,
  labelDuplicate,
  labelPleaseEnterNameForDuplicatedNotification
} from '../../translatedLabels';
import NotificationName from './NotificationName';
import useDuplicate from './useDuplicate';

interface Props {
  isNotificationLoaded: boolean;
}

const DuplicateConfirmationDialog = ({
  isNotificationLoaded
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const { closeDialog, isDialogOpen } = useDuplicate();

  const { isSubmitting, isValid, dirty, resetForm, submitForm } =
    useFormikContext<FormikValues>();

  const disabled = !isNotificationLoaded || !isValid || !dirty || isSubmitting;

  const discard = (): void => {
    closeDialog();
    resetForm();
  };

  return (
    <ConfirmDialog
      cancelDisabled={isSubmitting}
      confirmDisabled={disabled}
      labelCancel={t(labelDiscard)}
      labelConfirm={t(labelDuplicate)}
      labelTitle={t(labelPleaseEnterNameForDuplicatedNotification)}
      onCancel={discard}
      onConfirm={submitForm}
      open={isDialogOpen}
      submitting={isSubmitting}
    >
      <NotificationName />
    </ConfirmDialog>
  );
};

export default DuplicateConfirmationDialog;
