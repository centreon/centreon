import { useTheme } from '@mui/material';

import { Panel } from '@centreon/ui';

import { type ReactElement, type ReactNode, useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import { labelClose } from '../translatedLabels';
import { minPanelWidth } from './usePanelWidth';

interface Props {
  children: ReactNode;
  close: () => void;
  // changes with what the panel is about
  contentId: number | string;
  header: ReactElement;
  label: string;
  resize: (width: number) => void;
  width: number;
}

// Beside the map, which stays usable.
const SidePanel = ({
  children,
  close,
  contentId,
  header,
  label,
  resize,
  width
}: Props): ReactElement => {
  const { t } = useTranslation();
  const theme = useTheme();
  const panel = useRef<HTMLElement>(null);
  const opener = useRef<Element | null>(null);

  // To the panel each time its content is picked out of it.
  useEffect(() => {
    const active = document.activeElement;
    if (panel.current?.contains(active)) {
      return;
    }
    // the body when what was picked, in the panel, is gone
    if (active !== document.body) {
      opener.current = active;
    }
    panel.current?.focus();
  }, [contentId]);

  // Back to what opened it.
  useEffect(
    () => () => {
      if (opener.current instanceof HTMLElement) {
        opener.current.focus();
      }
    },
    []
  );

  useEffect(() => {
    const element = panel.current;
    const closeOnEscape = (event: KeyboardEvent): void => {
      if (event.key === 'Escape' && !event.defaultPrevented) {
        close();
      }
    };
    element?.addEventListener('keydown', closeOnEscape);

    return () => element?.removeEventListener('keydown', closeOnEscape);
  }, [close]);

  return (
    <aside
      aria-label={label}
      className="absolute inset-y-0 right-0 z-10 text-text-primary outline-none"
      ref={panel}
      tabIndex={-1}
    >
      <Panel
        className="shadow-lg"
        header={header}
        headerBackgroundColor={theme.palette.background.default}
        labelClose={t(labelClose)}
        minWidth={Math.min(minPanelWidth, width)}
        onClose={close}
        onResize={resize}
        selectedTab={
          <div className="@container flex flex-col gap-4 p-5">{children}</div>
        }
        width={width}
      />
    </aside>
  );
};

export default SidePanel;
