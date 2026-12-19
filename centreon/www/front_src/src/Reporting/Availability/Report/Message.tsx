import type { ReactElement, ReactNode } from 'react';

interface Props {
  children?: ReactNode;
  message: string;
  // an error the user should notice, read out when it shows
  isAlert?: boolean;
}

// In place of a report: nothing picked yet, nothing to show, or a failure.
const Message = ({
  children,
  isAlert = false,
  message
}: Props): ReactElement => (
  <div
    className="flex flex-col items-center gap-4 rounded-sm border border-solid border-divider bg-background-paper py-10"
    role={isAlert ? 'alert' : 'status'}
  >
    <p className="m-0 text-base text-text-secondary">{message}</p>
    {children}
  </div>
);

export default Message;
