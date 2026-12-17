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
import {
  type KeyboardEvent,
  type ReactNode,
  useEffect,
  useId,
  useRef,
  useState
} from 'react';
import { useTranslation } from 'react-i18next';
import { makeStyles } from 'tss-react/mui';

import useAvailableWidth from '../../../Configuration/ConfigurationBase/Panel/useAvailableWidth';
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

// Narrower than the configuration form panel: these forms hold a few fields.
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
  // The shared panel caps its width by the window only, and the page is
  // narrower: past its edge, the resize handle could no longer be reached.
  const { availableWidth, ref: pageRef } = useAvailableWidth();
  const panelWidth = availableWidth ? Math.min(width, availableWidth) : width;

  const titleId = useId();
  const panelRef = useRef<HTMLDivElement>(null);

  // Focus moves into the panel as it opens, and back to what opened it.
  useEffect(() => {
    if (!isOpen) {
      return undefined;
    }

    const opener =
      document.activeElement instanceof HTMLElement
        ? document.activeElement
        : null;
    panelRef.current?.focus();

    return () => {
      if (opener?.isConnected) {
        opener.focus();
      }
    };
  }, [isOpen]);

  // Leaving the page closes the form: it would otherwise reopen on return.
  useEffect(() => () => close(), [close]);

  const requestClose = (): void => {
    if (isFormDirty) {
      setIsDiscardConfirmationOpen(true);

      return;
    }

    close();
  };

  const closeOnEscape = (event: KeyboardEvent): void => {
    // A field handling Escape itself, such as an open list of choices.
    if (event.key !== 'Escape' || event.defaultPrevented) {
      return;
    }

    requestClose();
  };

  const canSubmit = !!formActions?.canSubmit;
  const labelSubmit = t(labels.submit ?? labelSave);

  return (
    <>
      {/* Transparent to the pointer: the listing beside the panel stays usable. */}
      <Box
        ref={pageRef}
        sx={{ inset: 0, pointerEvents: 'none', position: 'absolute' }}
      >
        {isOpen && (
          <Box
            aria-labelledby={titleId}
            onKeyDown={closeOnEscape}
            ref={panelRef}
            role="region"
            sx={{
              bottom: 0,
              outline: 'none',
              pointerEvents: 'auto',
              position: 'absolute',
              right: 0,
              top: 0,
              zIndex: 10
            }}
            tabIndex={-1}
          >
            <Panel
              className={cx(classes.panel, 'shadow-lg')}
              header={
                <Box className="flex min-w-0 items-center gap-2 py-1">
                  <Typography className="truncate" id={titleId} variant="h6">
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
              minWidth={Math.min(minWidth, panelWidth)}
              onClose={requestClose}
              onResize={setWidth}
              // Unmounted on close: the form starts afresh at each opening.
              selectedTab={
                <div className="px-5 pt-3 pb-5" data-testid={formPanelTestId}>
                  {children}
                </div>
              }
              width={panelWidth}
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
