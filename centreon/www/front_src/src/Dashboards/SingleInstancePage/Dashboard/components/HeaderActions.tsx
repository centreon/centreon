import type { ReactNode } from 'react';

interface Props {
  children: ReactNode;
  isEditing: boolean;
  isFullscreen: boolean;
}

// In fullscreen, out of the way of the widgets until hovered or focused. Kept
// visible while editing and on devices that cannot hover, such as touch
// screens.
const discreetClassName =
  '[@media(hover:hover)_and_(pointer:fine)]:not-hover:not-focus-within:opacity-0';

const HeaderActions = ({
  children,
  isEditing,
  isFullscreen
}: Props): JSX.Element => (
  <div
    className={`flex shrink-0 items-center gap-3 transition-opacity ${isFullscreen && !isEditing ? discreetClassName : ''}`}
    data-testid="header-actions"
  >
    {children}
  </div>
);

export default HeaderActions;
