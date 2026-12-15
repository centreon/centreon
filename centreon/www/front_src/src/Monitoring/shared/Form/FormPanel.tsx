import { SaveOutlined as SaveIcon } from '@mui/icons-material';
import { Box, Typography, useTheme } from '@mui/material';

import { IconButton, Panel } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import {
  type PrimitiveAtom,
  useAtom,
  useAtomValue,
  useSetAtom,
  type WritableAtom
} from 'jotai';
import { type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { makeStyles } from 'tss-react/mui';

import {
  labelClose,
  labelDiscard,
  labelKeepEditing,
  labelSave
} from '../translatedLabels';

// What the form publishes for the header, which sits outside its Formik context.
export interface FormActions {
  canSubmit: boolean;
  submit: () => void;
}

export const formPanelTestId = 'add-form-panel';

// The widths of the configuration form panel, so the pages look alike.
const defaultWidth = 720;
const minWidth = 480;

// Not Tailwind: the shared `Panel` exposes its surface only through
// `className`, and a utility sits in a cascade layer an emotion class beats.
const useStyles = makeStyles()((theme) => ({
  panel: {
    backgroundColor: theme.palette.background.paper,
    // Only the corners that show: the panel is flush right and bottom.
    borderRadius: theme.spacing(1.5, 0, 0, 1.5)
  }
}));

interface Props {
  atoms: {
    closeAtom: WritableAtom<null, [], void>;
    formActionsAtom: PrimitiveAtom<FormActions | null>;
    isDirtyAtom: PrimitiveAtom<boolean>;
    isDiscardConfirmationOpenAtom: PrimitiveAtom<boolean>;
    isOpenAtom: PrimitiveAtom<boolean>;
  };
  children: ReactNode;
  // `submit` names the save action, "Save" by default.
  labels: {
    discardDescription: string;
    discardTitle: string;
    submit?: string;
    title: string;
  };
  submitTestId: string;
}

// An add form in a side panel over the listing, like the configuration forms.
// The page must be `relative`: the panel spans it. Closing a changed form asks
// first, so what was typed is not lost.
const FormPanel = ({
  atoms,
  children,
  labels,
  submitTestId
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const theme = useTheme();
  const { classes, cx } = useStyles();

  const isOpen = useAtomValue(atoms.isOpenAtom);
  const close = useSetAtom(atoms.closeAtom);
  const isFormDirty = useAtomValue(atoms.isDirtyAtom);
  const formActions = useAtomValue(atoms.formActionsAtom);
  const [isDiscardConfirmationOpen, setIsDiscardConfirmationOpen] = useAtom(
    atoms.isDiscardConfirmationOpenAtom
  );

  const [width, setWidth] = useState(() =>
    Math.min(defaultWidth, window.innerWidth * 0.85)
  );

  const requestClose = (): void => {
    if (isFormDirty) {
      setIsDiscardConfirmationOpen(true);

      return;
    }

    close();
  };

  const canSubmit = !!formActions?.canSubmit;
  const labelSubmit = t(labels.submit ?? labelSave);

  return (
    <>
      {/* Transparent to the pointer: the listing beside the panel stays usable. */}
      <Box sx={{ inset: 0, pointerEvents: 'none', position: 'absolute' }}>
        {isOpen && (
          <Box
            sx={{
              bottom: 0,
              pointerEvents: 'auto',
              position: 'absolute',
              right: 0,
              top: 0,
              zIndex: 10
            }}
          >
            <Panel
              className={cx(classes.panel, 'shadow-lg')}
              header={
                <Box className="flex min-w-0 items-center gap-2 py-1">
                  <Typography className="truncate" variant="h6">
                    {t(labels.title)}
                  </Typography>
                  <Box className="ml-auto flex items-center gap-1">
                    <IconButton
                      ariaLabel={labelSubmit}
                      dataTestid={submitTestId}
                      disabled={!canSubmit}
                      onClick={() => formActions?.submit()}
                      title={labelSubmit}
                    >
                      <SaveIcon color={canSubmit ? 'primary' : 'disabled'} />
                    </IconButton>
                  </Box>
                </Box>
              }
              headerBackgroundColor={theme.palette.background.default}
              labelClose={t(labelClose)}
              // Already below its minimum on a narrow page: dragging must not
              // push it back out.
              minWidth={Math.min(minWidth, width)}
              onClose={requestClose}
              onResize={setWidth}
              // Unmounted on close: the form starts afresh at each opening.
              selectedTab={
                <div className="px-5 pt-3 pb-5" data-testid={formPanelTestId}>
                  {children}
                </div>
              }
              width={width}
            />
          </Box>
        )}
      </Box>
      <Modal
        onClose={() => setIsDiscardConfirmationOpen(false)}
        open={isDiscardConfirmationOpen}
        size="small"
      >
        <Modal.Header>{t(labels.discardTitle)}</Modal.Header>
        <Modal.Body>{t(labels.discardDescription)}</Modal.Body>
        <Modal.Actions
          isDanger
          labels={{ cancel: t(labelKeepEditing), confirm: t(labelDiscard) }}
          onCancel={() => setIsDiscardConfirmationOpen(false)}
          onConfirm={close}
        />
      </Modal>
    </>
  );
};

export default FormPanel;
