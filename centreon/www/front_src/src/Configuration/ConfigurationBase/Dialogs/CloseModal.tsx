import { UnsavedChangesDialog } from '@centreon/ui';

import { useFormikContext } from 'formik';
import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { useCallback } from 'react';
import { useSearchParams } from 'react-router';

import {
  formStateAtom,
  formStateOnDiscardAtom,
  isCloseConfirmationDialogOpenAtom,
  isMassChangeConfirmationDialogOpenAtom
} from '../atoms';
import { isFormInUrl, toSearchParams } from '../useSyncFormStateWithUrl';

const CloseModal = (): JSX.Element => {
  const { isValid, dirty, isSubmitting, submitForm } = useFormikContext();

  const [searchParams, setSearchParams] = useSearchParams();
  const [isDialogOpen, setIsDialogOpen] = useAtom(
    isCloseConfirmationDialogOpenAtom
  );
  const setFormState = useSetAtom(formStateAtom);
  const formState = useAtomValue(formStateAtom);
  const { mode } = formState;
  const [formStateOnDiscard, setFormStateOnDiscard] = useAtom(
    formStateOnDiscardAtom
  );
  const setIsMassChangeConfirmationDialogOpen = useSetAtom(
    isMassChangeConfirmationDialogOpenAtom
  );

  const discard = useCallback(() => {
    setIsDialogOpen(false);
    setFormStateOnDiscard(null);

    if (formStateOnDiscard) {
      // Back or Forward already put the URL on the form to open.
      if (!isFormInUrl(searchParams, formStateOnDiscard)) {
        setSearchParams(toSearchParams(formStateOnDiscard));
      }
      setFormState(formStateOnDiscard);

      return;
    }

    setSearchParams({});

    setFormState((formState) => ({ ...formState, isOpen: false }));
  }, [
    formStateOnDiscard,
    searchParams,
    setFormState,
    setFormStateOnDiscard,
    setIsDialogOpen,
    setSearchParams
  ]);

  const submitAndClose = useCallback(() => {
    setFormStateOnDiscard(null);

    // A mass change is written only once its count is confirmed, from here
    // too.
    if (equals(mode, 'massChange')) {
      setIsDialogOpen(false);
      setIsMassChangeConfirmationDialogOpen(true);

      return;
    }

    submitForm().then(() => {
      setIsDialogOpen(false);
      setSearchParams({});
    });
  }, [
    mode,
    setFormStateOnDiscard,
    setIsDialogOpen,
    setIsMassChangeConfirmationDialogOpen,
    setSearchParams,
    submitForm
  ]);

  const closeDialog = useCallback(() => {
    setIsDialogOpen(false);
    setFormStateOnDiscard(null);

    // Back or Forward moved the URL away from the form kept open: a new
    // entry puts it back, leaving the one it moved to reachable by Back.
    if (!isFormInUrl(searchParams, formState)) {
      setSearchParams(toSearchParams(formState));
    }
  }, [
    formState,
    searchParams,
    setFormStateOnDiscard,
    setIsDialogOpen,
    setSearchParams
  ]);

  return (
    <UnsavedChangesDialog
      closeDialog={closeDialog}
      dialogOpened={isDialogOpen && dirty}
      discardChanges={discard}
      isSubmitting={isSubmitting}
      isValidForm={isValid}
      saveChanges={submitAndClose}
    />
  );
};

export default CloseModal;
