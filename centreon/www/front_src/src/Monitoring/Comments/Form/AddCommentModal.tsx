import { Form, useSnackbar } from '@centreon/ui';

import type { FormikHelpers } from 'formik';
import { useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import FormModal from '../../shared/Form/FormModal';
import { toResourcesPayload, toSingleLine } from '../../shared/utils';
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
  labelDiscardChangesDescription,
  labelDiscardChangesTitle
} from '../translatedLabels';
import Buttons from './Buttons';
import { useFormInputs } from './useFormInputs';
import { useValidationSchema } from './useValidationSchema';

const defaultValues: CommentFormValues = {
  hosts: [],
  persistent: { checked: true },
  services: [],
  text: ''
};

const atoms = {
  closeModalAtom: closeAddModalAtom,
  isDirtyAtom: isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom,
  isOpenAtom: isAddModalOpenAtom
};
const labels = {
  discardDescription: labelDiscardChangesDescription,
  discardTitle: labelDiscardChangesTitle,
  title: labelAddComment
};

const AddCommentModal = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const closeModal = useSetAtom(closeAddModalAtom);
  const addFormResources = useAtomValue(addFormResourcesAtom);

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
    if (response) {
      return;
    }

    showSuccessMessage(t(labelCommentAdditionRequested));
    closeModal();
  };

  return (
    <FormModal atoms={atoms} labels={labels} size="medium">
      <Form<CommentFormValues>
        Buttons={Buttons}
        groups={groups}
        initialValues={{ ...defaultValues, ...addFormResources }}
        inputs={inputs}
        submit={submit}
        validationSchema={validationSchema}
      />
    </FormModal>
  );
};

export default AddCommentModal;
