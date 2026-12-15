import { useFormikContext } from 'formik';
import { useSetAtom } from 'jotai';
import { useEffect } from 'react';

import { commentFormActionsAtom, isCommentFormDirtyAtom } from '../atoms';
import type { CommentFormValues } from '../models';

// Renders nothing: hands the panel header, outside the Formik context, what it
// needs to save the comment and to know whether a close loses what was typed.
const PublishedActions = (): null => {
  const setIsFormDirty = useSetAtom(isCommentFormDirtyAtom);
  const setFormActions = useSetAtom(commentFormActionsAtom);

  const { dirty, isSubmitting, isValid, submitForm } =
    useFormikContext<CommentFormValues>();

  useEffect(() => {
    setIsFormDirty(dirty);
  }, [dirty, setIsFormDirty]);

  useEffect(() => {
    setFormActions({
      canSubmit: dirty && isValid && !isSubmitting,
      submit: () => {
        submitForm();
      }
    });
  }, [dirty, isValid, isSubmitting, submitForm, setFormActions]);

  useEffect(
    () => () => {
      setIsFormDirty(false);
      setFormActions(null);
    },
    [setIsFormDirty, setFormActions]
  );

  return null;
};

export default PublishedActions;
