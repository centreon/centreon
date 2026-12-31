import InfoIcon from '@mui/icons-material/InfoOutlined';
import ErrorIcon from '@mui/icons-material/ReportProblemOutlined';

import type { ReactElement, ReactNode } from 'react';

interface Props {
  children?: ReactNode;
  // an error the user should notice, read out when it shows
  isAlert?: boolean;
  message: string;
}

// In place of what cannot be shown: nothing there, or a failure.
const Message = ({
  children,
  isAlert = false,
  message
}: Props): ReactElement => {
  const Icon = isAlert ? ErrorIcon : InfoIcon;

  return (
    <div
      className="flex flex-col items-center gap-4 rounded-lg border border-solid border-divider bg-background-paper px-4 py-12 text-center"
      role={isAlert ? 'alert' : 'status'}
    >
      <Icon className="text-text-secondary" fontSize="large" />
      <p className="m-0 text-base">{message}</p>
      {children}
    </div>
  );
};

export default Message;
