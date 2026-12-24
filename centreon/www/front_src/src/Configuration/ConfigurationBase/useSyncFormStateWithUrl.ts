import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { useEffect, useRef } from 'react';
import { useSearchParams } from 'react-router';

import {
  formStateAtom,
  formStateOnDiscardAtom,
  isCloseConfirmationDialogOpenAtom,
  isFormDirtyAtom,
  isMassChangeConfirmationDialogOpenAtom
} from './atoms';
import { FormState } from './models';

interface Props {
  hasFormAccess: boolean;
}

// The query string that describes a form, so the URL can be put back on it.
export const toSearchParams = ({
  id,
  mode
}: FormState): Record<string, string> => {
  if (equals(mode, 'edit')) {
    return { id: String(id), mode };
  }

  return equals(mode, 'add') ? { mode } : {};
};

// Whether the query string already names this form. Ids compare as the
// numbers the page opens, so `id=01` names record 1.
export const isFormInUrl = (
  searchParams: URLSearchParams,
  { id, mode }: FormState
): boolean => {
  const urlMode = searchParams.get('mode');
  const urlId = searchParams.get('id');

  if (equals(mode, 'edit')) {
    return equals(urlMode, 'edit') && !!urlId && equals(Number(urlId), id);
  }

  return equals(mode, 'add') ? equals(urlMode, 'add') : !urlMode;
};

// Deep links (`?mode=`, `?id=`) are handled here rather than in the form: the
// panel is mounted only while open, so it cannot react to the URL opening it.
const useSyncFormStateWithUrl = ({ hasFormAccess }: Props): void => {
  const [searchParams] = useSearchParams();

  const [formState, setFormState] = useAtom(formStateAtom);
  const isFormDirty = useAtomValue(isFormDirtyAtom);
  const setFormStateOnDiscard = useSetAtom(formStateOnDiscardAtom);
  const setIsCloseConfirmationDialogOpen = useSetAtom(
    isCloseConfirmationDialogOpenAtom
  );
  const setIsMassChangeConfirmationDialogOpen = useSetAtom(
    isMassChangeConfirmationDialogOpenAtom
  );

  // Read at call time, never depended on: waking on the state this effect
  // writes races react-router, which publishes the URL a commit later.
  const formStateRef = useRef(formState);
  formStateRef.current = formState;
  const isFormDirtyRef = useRef(isFormDirty);
  isFormDirtyRef.current = isFormDirty;
  // A record Back or Forward moved to, waiting on the discard prompt.
  const hasPendingHistoryTargetRef = useRef(false);

  useEffect(() => {
    const mode = searchParams.get('mode');
    const id = searchParams.get('id');

    if (!hasFormAccess) {
      return;
    }

    const currentFormState = formStateRef.current;

    if (!mode) {
      // Back or Forward to a URL naming no form while a prompt waits on a
      // record: back to a mass change still open, nothing is left to discard
      // for; back to the listing, discarding closes the form instead.
      if (hasPendingHistoryTargetRef.current) {
        hasPendingHistoryTargetRef.current = false;
        setFormStateOnDiscard(null);

        if (isFormInUrl(searchParams, currentFormState)) {
          setIsCloseConfirmationDialogOpen(false);
        }
      }

      return;
    }

    if (
      currentFormState.isOpen &&
      isFormInUrl(searchParams, currentFormState)
    ) {
      // Back to the form still open while its prompt waits: nothing is left
      // to discard for.
      if (hasPendingHistoryTargetRef.current) {
        hasPendingHistoryTargetRef.current = false;
        setFormStateOnDiscard(null);
        setIsCloseConfirmationDialogOpen(false);
      }

      return;
    }

    // A bulk change waiting on its count is abandoned with the form it
    // belongs to: confirming it later would submit another form.
    setIsMassChangeConfirmationDialogOpen(false);

    const urlFormState: FormState = {
      id: id ? Number(id) : null,
      isOpen: true,
      mode: mode as 'add' | 'edit',
      resource: null
    };

    // Back or Forward to another record asks before dropping unsaved edits,
    // as a row click does. The history entry it landed on is left alone:
    // discarding opens that record, cancelling pushes the open form back on
    // top of it (see `CloseModal`), so Back can still reach it.
    if (currentFormState.isOpen && isFormDirtyRef.current) {
      hasPendingHistoryTargetRef.current = true;
      setFormStateOnDiscard(urlFormState);
      setIsCloseConfirmationDialogOpen(true);

      return;
    }

    hasPendingHistoryTargetRef.current = false;
    setFormState(urlFormState);
  }, [
    searchParams,
    setFormState,
    hasFormAccess,
    setFormStateOnDiscard,
    setIsCloseConfirmationDialogOpen,
    setIsMassChangeConfirmationDialogOpen
  ]);
};

export default useSyncFormStateWithUrl;
