import { type ResponseError, useSnackbar } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  folderNameTakenCode,
  isNameTaken,
  toFieldMessage
} from '../api/errors';
import { labelFolderExists } from '../translatedLabels';

// Tells a refused folder create or rename: a name taken, or refused by the
// API as a directory of that name already on the disk, on the name field;
// another conflict, such as a folder sharing its directory, in the API's
// words. Any other refusal is reported by the request itself.
export const useFolderFormErrors = (): ((
  error: ResponseError,
  setNameError: (message: string) => void
) => void) => {
  const { t } = useTranslation();
  const { showErrorMessage } = useSnackbar();

  return (error, setNameError) => {
    if (isNameTaken(error, folderNameTakenCode)) {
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
