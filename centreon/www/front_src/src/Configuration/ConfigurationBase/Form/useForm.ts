// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { capitalize } from '@mui/material';

import { ResponseError, useBulkResponse, useSnackbar } from '@centreon/ui';

import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import pluralize from 'pluralize';
import { equals, has, includes, isEmpty, isNil, keys, toPairs } from 'ramda';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router';

import type { MassChangeForm } from '../../models';
import {
  useCreate as useCreateRequest,
  useGetOne as useGetDetails,
  useMassUpdate,
  useUpdate as useUpdateRequest
} from '../api';
import { isConflict } from '../api/conflict';
import {
  configurationAtom,
  formStateAtom,
  isCloseConfirmationDialogOpenAtom,
  isFormDirtyAtom
} from '../atoms';
import { selectedRowsAtom } from '../Listing/atoms';
import type { FormMode } from '../models';
import {
  labelAlreadyExists,
  labelFailedToUpdateResources,
  labelFailedToUpdateSomeResources,
  labelMassChange,
  labelModalTitle,
  labelResourceCreated,
  labelResourceUpdated
} from '../translatedLabels';
import { getFieldErrors } from './getFieldErrors';

interface UseFormState {
  labelHeader: string;
  submit: (
    values,
    {
      setSubmitting
    }: {
      setSubmitting;
    }
  ) => void;
  close: () => void;
  isOpen: boolean;
  mode: FormMode;
  id: number;
  initialValues;
  isLoading: boolean;
  // The detail of the record in edit has answered: `initialValues` describe
  // it, not the creation defaults.
  hasDetail: boolean;
}

interface Props {
  defaultValues: object;
  hasWriteAccess: boolean;
  massChangeForm?: MassChangeForm;
}

const useForm = ({
  defaultValues,
  hasWriteAccess,
  massChangeForm
}: Props): UseFormState => {
  const { t } = useTranslation();

  const { showErrorMessage, showSuccessMessage } = useSnackbar();
  const handleBulkResponse = useBulkResponse();
  const setSelectedRows = useSetAtom(selectedRowsAtom);

  const [, setSearchParams] = useSearchParams(window.location.search);

  const [formState, setFormState] = useAtom(formStateAtom);
  const isFormDirty = useAtomValue(isFormDirtyAtom);
  const setIsCloseConfirmationDialogOpen = useSetAtom(
    isCloseConfirmationDialogOpenAtom
  );
  const configuration = useAtomValue(configurationAtom);

  const resourceType = configuration?.resourceType;
  const adapter = configuration?.api?.adapter;
  const fieldErrorStatuses = configuration?.api?.fieldErrorStatuses ?? [];
  const conflictField = configuration?.api?.conflictField;

  const labelResourceType = capitalize(resourceType as string);
  const isAddMode = equals(formState.mode, 'add');
  const isMassChangeMode = equals(formState.mode, 'massChange');
  const selection = formState.selection ?? [];
  const massChangeIds = selection.map(({ id }) => id);

  const { data, isLoading } = useGetDetails({
    id: formState.id
  });

  const getInitialValues = () => {
    if (isMassChangeMode) {
      return massChangeForm?.defaultValues;
    }

    return data && equals(formState.mode, 'edit') ? data : defaultValues;
  };

  const initialValues = getInitialValues();

  const { createMutation } = useCreateRequest();
  const { updateMutation } = useUpdateRequest();
  const { massUpdateMutation } = useMassUpdate();

  const reset = (): void => {
    setSearchParams({});
    setFormState({ ...formState, id: null, isOpen: false });
  };

  const close = () => {
    if (isFormDirty) {
      setIsCloseConfirmationDialogOpen(true);

      return;
    }

    reset();
  };

  const handleApiSuccess = (response): void => {
    const { isError } = response as ResponseError;

    if (isError) {
      return;
    }

    reset();

    showSuccessMessage(
      t(
        isAddMode
          ? labelResourceCreated(labelResourceType)
          : labelResourceUpdated(labelResourceType)
      )
    );
  };

  const submitMassChange = (values, { setSubmitting }): void => {
    const count = massChangeIds.length;

    // Built inside the chain, so a payload that cannot be built is reported
    // like a failed request instead of leaving the form submitting.
    Promise.resolve()
      .then(() =>
        massUpdateMutation({
          ids: massChangeIds,
          payload: massChangeForm.adapter(values)
        })
      )
      .then(({ results }) => {
        // One message for the whole selection, naming the rows that failed.
        handleBulkResponse({
          data: results,
          items: selection,
          labelFailed: t(
            labelFailedToUpdateResources(pluralize(resourceType, count))
          ),
          labelSuccess: t(
            labelResourceUpdated(pluralize(labelResourceType, count))
          ),
          labelWarning: t(labelFailedToUpdateSomeResources)
        });

        const failedIds = massChangeIds.filter(
          (_id, index) => results[index]?.status !== 204
        );

        if (isEmpty(failedIds)) {
          setSelectedRows([]);
          reset();

          return;
        }

        // The panel stays open on what was typed, now aimed at the rows that
        // failed only: applying again leaves the updated ones alone.
        setFormState((current) => ({
          ...current,
          selection: selection.filter(({ id }) => failedIds.includes(id))
        }));
        setSelectedRows((rows) =>
          rows.filter(({ id }) => failedIds.includes(id))
        );
      })
      .catch(() => {
        showErrorMessage(
          t(labelFailedToUpdateResources(pluralize(resourceType, count)))
        );
      })
      .finally(() => {
        setSubmitting(false);
      });
  };

  // A refusal the module reports on the form's fields: what names no field
  // still reaches the snackbar, which the request left alone.
  const showFieldErrors = (response, values, setFieldError): void => {
    const { isError, message, statusCode } = (response ?? {}) as ResponseError;

    if (!isError || !includes(statusCode, fieldErrorStatuses)) {
      return;
    }

    const { fields, rest } = getFieldErrors(message ?? '', keys(values));

    toPairs(fields).forEach(([fieldName, error]) => {
      setFieldError(fieldName, error);
    });

    if (rest) {
      showErrorMessage(rest);
    }
  };

  const submit = (values, { setSubmitting, setFieldError }): void => {
    if (isMassChangeMode) {
      submitMassChange(values, { setSubmitting });

      return;
    }

    // A form that reads the activation sends back the latest one, which the
    // panel header may have changed since the detail loaded.
    const activation = formState.resource?.isActivated;
    const payload = adapter(
      has('isActivated', values) && !isNil(activation)
        ? { ...values, isActivated: activation }
        : values
    );
    const mutate = isAddMode
      ? createMutation
      : updateMutation(formState.id as number);

    mutate(payload)
      .then((response) => {
        if (isConflict({ conflictField, response })) {
          setFieldError(conflictField, t(labelAlreadyExists));

          return;
        }

        handleApiSuccess(response);
        showFieldErrors(response, values, setFieldError);
      })
      .finally(() => {
        setSubmitting(false);
      });
  };

  const labelHeader = isMassChangeMode
    ? `${t(labelMassChange)} (${massChangeIds.length})`
    : t(
        labelModalTitle({
          action: !hasWriteAccess ? 'View' : isAddMode ? 'Add' : 'Modify',
          type: resourceType
        })
      );

  return {
    close,
    hasDetail: !!data && equals(formState.mode, 'edit'),
    id: formState.id,
    initialValues,
    isLoading,
    isOpen: formState.isOpen,
    labelHeader,
    mode: formState.mode,
    submit
  };
};

export default useForm;
