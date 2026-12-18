import { type ResponseError, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  folderNameTakenCode,
  isNameTaken,
  toFieldMessage
} from '../api/errors';
import { labelFolderExists } from '../translatedLabels';

// Taken name or 422 → name field; other 409 → snackbar with the API message.
export const useFolderFormErrors = (): ((
  error: ResponseError,
  setNameError: (message: string) => void
) => void) => {
  const { t } = useTranslation();
  const { showErrorMessage } = useSnackbar();

  return (error, setNameError) => {
    if (isNameTaken({ code: folderNameTakenCode, error })) {
      setNameError(t(labelFolderExists));

      return;
    }

    if (error.statusCode === 422) {
      setNameError(toFieldMessage(error.message));

      return;
    }

    if (error.statusCode === 409) {
      showErrorMessage(error.message);
    }
  };
};
