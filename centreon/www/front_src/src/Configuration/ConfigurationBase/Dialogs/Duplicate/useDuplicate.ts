// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { capitalize } from '@mui/material';

import { ResponseError, truncate, useSnackbar } from '@centreon/ui';

import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import pluralize from 'pluralize';
import { equals, isEmpty, pluck } from 'ramda';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useDuplicate as useDuplicateRequest } from '../../api';
import { configurationAtom } from '../../atoms';
import {
  resourcesToDuplicateAtom,
  selectedRowsAtom
} from '../../Listing/atoms';
import {
  labelDuplicateResource,
  labelDuplicateResourceConfirmation,
  labelDuplicateResourcesConfirmation,
  labelFailedToDuplicateResources,
  labelFailedToDuplicateSomeResources,
  labelResourceDuplicated,
  labelResourcesNotDuplicated,
  labelSingleDuplicateResourceConfirmation,
  labelSingleDuplicateResourcesConfirmation
} from '../../translatedLabels';
import { getDuplicateFeedback } from './duplicateFeedback';

interface UseDuplicateState {
  confirm: () => void;
  close: () => void;
  isMutating: boolean;
  duplicatesCount: number;
  changeDuplicateCount: (inputValue: number) => void;
  isOpened: boolean;
  getBodyContent: () => { label: string; value: object };
  headerContent: string;
  isSingleDuplicate?: boolean;
}

const useDuplicate = (): UseDuplicateState => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage, showWarningMessage } =
    useSnackbar();

  const [duplicatesCount, setDuplicatesCount] = useState(1);
  const [resourcesToDuplicate, setResourcesToDuplicate] = useAtom(
    resourcesToDuplicateAtom
  );
  const configuration = useAtomValue(configurationAtom);
  const setSelectedRows = useSetAtom(selectedRowsAtom);

  const isSingleDuplicate = configuration?.api?.isSingleDuplicate;

  const name = truncate({
    content: resourcesToDuplicate[0]?.name,
    maxLength: 40
  });
  const count = resourcesToDuplicate.length;

  const resourceType = configuration?.resourceType as string;
  const labelResourceType = pluralize(resourceType, count);

  const isOpened = useMemo(
    () => !isEmpty(resourcesToDuplicate),
    [resourcesToDuplicate]
  );

  const resetSelections = (): void => {
    setSelectedRows([]);
    setResourcesToDuplicate([]);
  };

  const changeDuplicateCount = (inputValue: number): void =>
    setDuplicatesCount(inputValue);

  const { duplicateMutation, isMutating } = useDuplicateRequest();

  const payload = useMemo(
    () => ({
      ids: pluck('id', resourcesToDuplicate),
      nbDuplicates: duplicatesCount
    }),
    [resourcesToDuplicate, duplicatesCount]
  );

  const handleApiResponse = (response) => {
    if ((response as ResponseError).isError) {
      return;
    }

    const { message, severity } = getDuplicateFeedback({
      items: resourcesToDuplicate,
      labels: {
        failedAll: t(labelFailedToDuplicateResources(labelResourceType)),
        failedSome: t(labelFailedToDuplicateSomeResources),
        notCopied: (notCopiedCount) =>
          t(labelResourcesNotDuplicated, { count: notCopiedCount }),
        success: t(labelResourceDuplicated(capitalize(labelResourceType)))
      },
      response
    });

    const show = {
      error: showErrorMessage,
      success: showSuccessMessage,
      warning: showWarningMessage
    }[severity];
    show(message);

    resetSelections();
  };

  const confirm = (): void => {
    duplicateMutation(payload).then(handleApiResponse);
  };

  const getBodyContent = () => {
    const isSingleResource = equals(count, 1);

    const getLabel = isSingleDuplicate
      ? isSingleResource
        ? labelSingleDuplicateResourceConfirmation
        : labelSingleDuplicateResourcesConfirmation
      : isSingleResource
        ? labelDuplicateResourceConfirmation
        : labelDuplicateResourcesConfirmation;

    return {
      label: getLabel(labelResourceType),
      value: isSingleResource ? { name } : { count }
    };
  };

  const headerContent = useMemo(
    () => t(labelDuplicateResource(labelResourceType)),
    [labelResourceType]
  );

  return {
    changeDuplicateCount,
    close: resetSelections,
    confirm,
    duplicatesCount,
    getBodyContent,
    headerContent,
    isMutating,
    isOpened,
    isSingleDuplicate
  };
};

export default useDuplicate;
