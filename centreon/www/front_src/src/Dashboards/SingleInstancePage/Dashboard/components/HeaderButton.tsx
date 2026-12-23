import { IconButton, type IconButtonProps } from '@mui/material';

// The frame shared by the buttons of the dashboard header.
export const headerFrameClassName =
  'rounded-sm border border-solid border-divider bg-background-paper text-primary-main hover:bg-action-hover';

const HeaderButton = (
  props: Omit<IconButtonProps, 'className' | 'size'>
): JSX.Element => (
  <IconButton {...props} className={headerFrameClassName} size="small" />
);

export default HeaderButton;
