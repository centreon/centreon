import { Form, useSnackbar } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import type { FormikHelpers } from 'formik';
import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { folderFormAtom } from '../atoms';
import { useFolderFormErrors } from '../hooks/useFolderFormErrors';
import { useFolderMutations } from '../hooks/useFolderMutations';
import type { FolderFormValues } from '../models';
import {
  labelCreate,
  labelEditFolderTitle,
  labelFolderCreated,
  labelFolderUpdated,
  labelNewFolderTitle,
  labelSave
} from '../translatedLabels';
import { toFolderPayload } from '../utils';
import FormFooter from './FormFooter';
import {
  useFolderFormInputs,
  useFolderValidationSchema
} from './useFolderForm';

const Buttons = (): ReactElement => {
  const { folder } = useAtomValue(folderFormAtom);
  const setFolderForm = useSetAtom(folderFormAtom);

  return (
    <FormFooter
      onCancel={() => setFolderForm((form) => ({ ...form, isOpen: false }))}
      submitLabel={folder === null ? labelCreate : labelSave}
    />
  );
};

// Creates a folder, or renames and comments one: an empty directory on the
// server, which the images are then uploaded or moved to.
const FolderFormModal = (): ReactElement => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const [{ folder, isOpen }, setFolderForm] = useAtom(folderFormAtom);
  const { createFolder, updateFolder } = useFolderMutations();
  const tellFolderError = useFolderFormErrors();

  const { groups, inputs } = useFolderFormInputs();
  const validationSchema = useFolderValidationSchema();

  const close = (): void => setFolderForm({ folder, isOpen: false });

  const submit = async (
    values: FolderFormValues,
    { setFieldError, setSubmitting }: FormikHelpers<FolderFormValues>
  ): Promise<void> => {
    const payload = toFolderPayload({ folder, values });
    const outcome =
      folder === null
        ? await createFolder(payload)
        : await updateFolder(folder.id, payload);

    setSubmitting(false);

    if (outcome.error) {
      tellFolderError(outcome.error, (message) =>
        setFieldError('name', message)
      );

      return;
    }

    showSuccessMessage(
      t(folder === null ? labelFolderCreated : labelFolderUpdated)
    );
    close();
  };

  return (
    <Modal onClose={close} open={isOpen} size="medium">
      <Modal.Header>
        {t(folder === null ? labelNewFolderTitle : labelEditFolderTitle)}
      </Modal.Header>
      <Modal.Body>
        <Form<FolderFormValues>
          Buttons={Buttons}
          groups={groups}
          initialValues={{
            comment: folder?.comment ?? '',
            name: folder?.name ?? ''
          }}
          inputs={inputs}
          submit={submit}
          validationSchema={validationSchema}
        />
      </Modal.Body>
    </Modal>
  );
};

export default FolderFormModal;
