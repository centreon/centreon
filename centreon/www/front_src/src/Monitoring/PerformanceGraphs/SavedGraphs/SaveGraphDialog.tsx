import { Typography } from '@mui/material';

import {
  Method,
  type ResponseError,
  TextField,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';
import { Button, Modal } from '@centreon/ui/components';

import { useAtom, useAtomValue } from 'jotai';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { savedGraphDecoder } from '../api/decoders';
import {
  getSavedGraphEndpoint,
  performanceBaseEndpoint,
  savedGraphsEndpoint
} from '../api/endpoints';
import {
  currentSavedGraphAtom,
  displayAtom,
  isSavedGraphCompleteAtom,
  periodAtom,
  selectedMetricsAtom
} from '../atoms';
import type { SavedGraph } from '../models';
import {
  labelCancel,
  labelGraphSaved,
  labelName,
  labelNameAlreadyUsed,
  labelSave,
  labelSaveAsNew,
  labelSaveGraph,
  labelSaveIncompleteGraphAsNew
} from '../translatedLabels';
import { type SavedGraphPayload, toSavedGraphPayload } from './savedGraphState';
import useSavedGraphs from './useSavedGraphs';

interface Props {
  defaultName: string;
  onClose: () => void;
}

/** useMutationQuery types the payload and the response alike: the payload is sent, the saved graph comes back. */
type SavedGraphMutation = SavedGraph | SavedGraphPayload;

/** The mutation resolves, rather than rejects, with a ResponseError when the request fails. */
const isError = (
  value: SavedGraphMutation | ResponseError
): value is ResponseError => (value as ResponseError).isError === true;

/**
 * The "Save" dialog: names and saves the chart on display, see toSavedGraphPayload. A chart opened from a saved
 * graph updates it, or "Save as new" creates a copy; an incomplete one (some metrics no longer available) can only
 * be saved as new, so that saving does not drop those metrics from the original for good. A name already used is
 * reported on the field (409) rather than in a snackbar.
 */
const SaveGraphDialog = ({ defaultName, onClose }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const { refresh } = useSavedGraphs();
  const [currentSavedGraph, setCurrentSavedGraph] = useAtom(
    currentSavedGraphAtom
  );
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const display = useAtomValue(displayAtom);
  const period = useAtomValue(periodAtom);
  const [isSavedGraphComplete, setIsSavedGraphComplete] = useAtom(
    isSavedGraphCompleteAtom
  );
  const canUpdate = Boolean(currentSavedGraph) && isSavedGraphComplete;
  const [name, setName] = useState(currentSavedGraph?.name ?? defaultName);
  const [nameError, setNameError] = useState<string>();

  const mutationOptions = {
    baseEndpoint: performanceBaseEndpoint,
    decoder: savedGraphDecoder,
    httpCodesBypassErrorSnackbar: [409]
  };
  const create = useMutationQuery<SavedGraphMutation, undefined>({
    ...mutationOptions,
    getEndpoint: () => savedGraphsEndpoint,
    method: Method.POST
  });
  const update = useMutationQuery<SavedGraphMutation, { id: number }>({
    ...mutationOptions,
    getEndpoint: (meta) => getSavedGraphEndpoint(meta.id),
    method: Method.PATCH
  });

  const isSaving = create.isPending || update.isPending;
  const trimmedName = name.trim();

  const save = async (asNew: boolean): Promise<void> => {
    const isUpdate = canUpdate && !asNew;
    const payload = toSavedGraphPayload({
      display,
      metricIds: selectedMetrics.map(({ id }) => id),
      name: trimmedName,
      period
    });
    const result =
      isUpdate && currentSavedGraph
        ? await update.mutateAsync({
            _meta: { id: currentSavedGraph.id },
            payload
          })
        : await create.mutateAsync({ payload });

    if (isError(result)) {
      if (result.statusCode === 409) {
        setNameError(t(labelNameAlreadyUsed));
      }

      return;
    }

    // decoded by savedGraphDecoder
    setCurrentSavedGraph(result as SavedGraph);
    setIsSavedGraphComplete(true);
    refresh();
    showSuccessMessage(t(labelGraphSaved));
    onClose();
  };

  const submit = (event: FormEvent): void => {
    event.preventDefault();
    save(!canUpdate);
  };

  return (
    <Modal onClose={onClose} open size="small">
      <Modal.Header>{t(labelSaveGraph)}</Modal.Header>
      <form onSubmit={submit}>
        <Modal.Body>
          {/* room for the label of the outlined field */}
          <div className="pt-2">
            <TextField
              autoFocus
              dataTestId="saved-graph-name"
              error={nameError}
              fullWidth
              label={t(labelName)}
              onChange={(event): void => {
                setName(event.target.value);
                setNameError(undefined);
              }}
              required
              slotProps={{ htmlInput: { maxLength: 255 } }}
              value={name}
            />
          </div>
          {currentSavedGraph && !isSavedGraphComplete && (
            <Typography className="mt-2" color="text.secondary" variant="body2">
              {t(labelSaveIncompleteGraphAsNew)}
            </Typography>
          )}
        </Modal.Body>
        <Modal.Actions>
          <Button onClick={onClose} size="small" variant="ghost">
            {t(labelCancel)}
          </Button>
          {canUpdate && (
            <Button
              disabled={isSaving || trimmedName === ''}
              onClick={(): void => {
                save(true);
              }}
              size="small"
              variant="secondary"
            >
              {t(labelSaveAsNew)}
            </Button>
          )}
          <Button
            disabled={isSaving || trimmedName === ''}
            size="small"
            type="submit"
            variant="primary"
          >
            {t(labelSave)}
          </Button>
        </Modal.Actions>
      </form>
    </Modal>
  );
};

export default SaveGraphDialog;
