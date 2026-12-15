import { Form, useSnackbar } from '@centreon/ui';

import type { FormikHelpers } from 'formik';
import { useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import FormPanel from '../../shared/Form/FormPanel';
import {
  addFormResourcesAtom,
  closeAddFormAtom,
  commentFormActionsAtom,
  isAddFormOpenAtom,
  isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom
} from '../atoms';
import { useAddComments } from '../hooks/useAddComments';
import type { CommentFormValues } from '../models';
import {
  labelAddComment,
  labelClose,
  labelCommentAdditionRequested,
  labelDiscard,
  labelDiscardChangesDescription,
  labelDiscardChangesTitle,
  labelKeepEditing,
  labelSave
} from '../translatedLabels';
import { toResourcesPayload, toSingleLine } from '../utils';
import PublishedActions from './PublishedActions';
import { useFormInputs } from './useFormInputs';
import { useValidationSchema } from './useValidationSchema';

const defaultValues: CommentFormValues = {
  hosts: [],
  persistent: { checked: true },
  services: [],
  text: ''
};

const AddCommentPanel = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const closeForm = useSetAtom(closeAddFormAtom);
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
    if ((response as { isError?: boolean } | null)?.isError) {
      return;
    }

    showSuccessMessage(t(labelCommentAdditionRequested));
    closeForm();
  };

  return (
    <FormPanel
      atoms={{
        closeAtom: closeAddFormAtom,
        formActionsAtom: commentFormActionsAtom,
        isDirtyAtom: isCommentFormDirtyAtom,
        isDiscardConfirmationOpenAtom,
        isOpenAtom: isAddFormOpenAtom
      }}
      labels={{
        close: labelClose,
        discard: labelDiscard,
        discardDescription: labelDiscardChangesDescription,
        discardTitle: labelDiscardChangesTitle,
        keepEditing: labelKeepEditing,
        save: labelSave,
        title: labelAddComment
      }}
      submitTestId="submit-comment"
    >
      <Form<CommentFormValues>
        Buttons={PublishedActions}
        groups={groups}
        initialValues={{ ...defaultValues, ...addFormResources }}
        inputs={inputs}
        submit={submit}
        validationSchema={validationSchema}
      />
    </FormPanel>
  );
};

export default AddCommentPanel;
