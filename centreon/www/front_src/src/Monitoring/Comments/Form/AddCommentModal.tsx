import { Form, useSnackbar } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import type { FormikHelpers } from 'formik';
import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import {
  addFormResourcesAtom,
  closeAddModalAtom,
  isAddModalOpenAtom,
  isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom
} from '../atoms';
import { useAddComments } from '../hooks/useAddComments';
import type { CommentFormValues } from '../models';
import {
  labelAddComment,
  labelCommentAdditionRequested,
  labelDiscard,
  labelDiscardChangesDescription,
  labelDiscardChangesTitle,
  labelKeepEditing
} from '../translatedLabels';
import { toResourcesPayload, toSingleLine } from '../utils';
import Buttons from './Buttons';
import { useFormInputs } from './useFormInputs';
import { useValidationSchema } from './useValidationSchema';

const defaultValues: CommentFormValues = {
  hosts: [],
  persistent: { checked: true },
  services: [],
  text: ''
};

const AddCommentModal = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const isOpen = useAtomValue(isAddModalOpenAtom);
  const closeModal = useSetAtom(closeAddModalAtom);
  const addFormResources = useAtomValue(addFormResourcesAtom);
  const isFormDirty = useAtomValue(isCommentFormDirtyAtom);
  const [isDiscardConfirmationOpen, setIsDiscardConfirmationOpen] = useAtom(
    isDiscardConfirmationOpenAtom
  );

  const { groups, inputs } = useFormInputs();
  const validationSchema = useValidationSchema();
  const { addComments } = useAddComments();

  const submit = async (
    values: CommentFormValues,
    { setSubmitting }: FormikHelpers<CommentFormValues>
  ): Promise<void> => {
    const response = await addComments({
      persistent: values.persistent.checked,
      resources: toResourcesPayload(values),
      text: toSingleLine(values.text)
    });

    setSubmitting(false);

    // A refused request is reported by the request itself: the form stays open
    // with what was typed.
    if ((response as { isError?: boolean } | null)?.isError) {
      return;
    }

    showSuccessMessage(t(labelCommentAdditionRequested));
    closeModal();
  };

  // A started comment is not lost on a stray Escape or backdrop click.
  const requestClose = (): void => {
    if (isFormDirty) {
      setIsDiscardConfirmationOpen(true);

      return;
    }

    closeModal();
  };

  return (
    <>
      <Modal onClose={requestClose} open={isOpen} size="medium">
        <Modal.Header>{t(labelAddComment)}</Modal.Header>
        <Modal.Body>
          <Form<CommentFormValues>
            Buttons={Buttons}
            groups={groups}
            initialValues={{ ...defaultValues, ...addFormResources }}
            inputs={inputs}
            submit={submit}
            validationSchema={validationSchema}
          />
        </Modal.Body>
      </Modal>
      <Modal
        onClose={() => setIsDiscardConfirmationOpen(false)}
        open={isDiscardConfirmationOpen}
        size="small"
      >
        <Modal.Header>{t(labelDiscardChangesTitle)}</Modal.Header>
        <Modal.Body>{t(labelDiscardChangesDescription)}</Modal.Body>
        <Modal.Actions
          isDanger
          labels={{ cancel: t(labelKeepEditing), confirm: t(labelDiscard) }}
          onCancel={() => setIsDiscardConfirmationOpen(false)}
          onConfirm={closeModal}
        />
      </Modal>
    </>
  );
};

export default AddCommentModal;
