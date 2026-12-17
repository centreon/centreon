import { MemoizedPanel } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { type ReactElement, useCallback, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import {
  discardChangesAtom,
  isDiscardConfirmationOpenAtom,
  panelAtom,
  panelWidthAtom,
  requestPanelAtom
} from '../atoms';
import ImageDetails from '../Details/ImageDetails';
import { useEscapeKey } from '../hooks/useEscapeKey';
import {
  labelClose,
  labelDiscard,
  labelDiscardChangesDescription,
  labelDiscardChangesTitle,
  labelImageDetails,
  labelKeepEditing,
  labelUploadImages
} from '../translatedLabels';
import UploadPanel from '../Upload/UploadPanel';

// The design system's detail panel, as Resource Status opens it: on the
// right, over the listing, resizable up to 85 % of the window, its width
// remembered. Escape closes it, as the close button does.
const ImagesPanel = (): ReactElement | null => {
  const { t } = useTranslation();
  const panel = useAtomValue(panelAtom);
  const [width, setWidth] = useAtom(panelWidthAtom);
  const requestPanel = useSetAtom(requestPanelAtom);
  const requestClose = useCallback(
    () => requestPanel({ mode: 'closed' }),
    [requestPanel]
  );
  const discardChanges = useSetAtom(discardChangesAtom);
  const [isDiscardConfirmationOpen, setIsDiscardConfirmationOpen] = useAtom(
    isDiscardConfirmationOpenAtom
  );

  const isOpen = panel.mode !== 'closed';

  useEscapeKey({ isActive: isOpen, onEscape: requestClose });

  // The panel takes the focus when it opens, and gives it back to what had
  // it when it closes.
  const sectionRef = useRef<HTMLElement>(null);
  useEffect(() => {
    if (!isOpen) {
      return undefined;
    }

    const previous =
      document.activeElement instanceof HTMLElement
        ? document.activeElement
        : null;
    sectionRef.current?.focus();

    return () => previous?.focus();
  }, [isOpen]);

  const title = panel.mode === 'upload' ? labelUploadImages : labelImageDetails;

  return (
    <>
      {isOpen && (
        // Spans the page, so the panel reaches the top of it. Transparent to
        // the pointer: the listing underneath stays usable.
        <div className="pointer-events-none absolute inset-0">
          <section
            aria-label={t(title)}
            className="pointer-events-auto absolute top-0 right-0 bottom-0 z-10 shadow-lg outline-none"
            ref={sectionRef}
            tabIndex={-1}
          >
            <MemoizedPanel
              header={
                <h2 className="m-0 px-2 text-xl font-bold text-text-primary">
                  {t(title)}
                </h2>
              }
              labelClose={t(labelClose)}
              memoProps={[panel, width]}
              onClose={requestClose}
              // Kept within 550 pixels and 85 % of the window by the panel.
              onResize={(newWidth) => setWidth(Math.round(newWidth))}
              selectedTab={
                panel.mode === 'upload' ? (
                  <UploadPanel />
                ) : (
                  <ImageDetails imageId={panel.imageId} key={panel.imageId} />
                )
              }
              width={width}
            />
          </section>
        </div>
      )}
      <Modal
        onClose={() => setIsDiscardConfirmationOpen(false)}
        open={isDiscardConfirmationOpen}
        size="small"
      >
        <Modal.Header>{t(labelDiscardChangesTitle)}</Modal.Header>
        <Modal.Body>{t(labelDiscardChangesDescription)}</Modal.Body>
        <Modal.Actions
          isDanger
          labels={{ cancel: t(labelKeepEditing), confirm: t(labelDiscard) }}
          onCancel={() => setIsDiscardConfirmationOpen(false)}
          onConfirm={discardChanges}
        />
      </Modal>
    </>
  );
};

export default ImagesPanel;
