import InsightsIcon from '@mui/icons-material/InsightsOutlined';
import ErrorIcon from '@mui/icons-material/ReportProblemOutlined';

import type { ReactElement, ReactNode } from 'react';

interface Props {
  children?: ReactNode;
  message: string;
  // an error the user should notice, read out when it shows
  isAlert?: boolean;
}

// In place of a report, or of a part of it: nothing picked yet, nothing to
// show, or a failure.
const Message = ({
  children,
  isAlert = false,
  message
}: Props): ReactElement => {
  const Icon = isAlert ? ErrorIcon : InsightsIcon;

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
