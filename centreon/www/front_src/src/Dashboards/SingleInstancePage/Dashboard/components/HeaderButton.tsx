import { IconButton, type IconButtonProps } from '@mui/material';

// The toolbar icon buttons of the Design System: round, 32px with a 16px icon,
// without a frame.
export const headerButtonClassName =
  'size-8 rounded-full text-text-primary hover:bg-action-hover [&_svg]:text-base';

const HeaderButton = (
  props: Omit<IconButtonProps, 'className' | 'size'>
): JSX.Element => (
  <IconButton {...props} className={headerButtonClassName} size="small" />
);

export default HeaderButton;
