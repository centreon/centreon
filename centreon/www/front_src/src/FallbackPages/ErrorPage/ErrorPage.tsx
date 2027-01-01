import { Typography } from '@mui/material';

import { CentreonLogo } from '@centreon/ui';

import { type ReactElement, type ReactNode, useId } from 'react';

interface Props {
  actions: ReactNode;
  children?: ReactNode;
  fullPage?: boolean;
  message: string;
  title: string;
}

// The layout of the error pages: in the page area, or on the whole window
// with the Centreon logo when the application shell itself failed.
const ErrorPage = ({
  actions,
  children,
  fullPage = false,
  message,
  title
}: Props): ReactElement => {
  const titleId = useId();

  return (
    <section
      aria-labelledby={titleId}
      className={`flex flex-col items-center justify-center-safe gap-6 overflow-auto p-6 text-center ${fullPage ? 'h-screen' : 'h-full'}`}
    >
      {fullPage && (
        <div className="h-11">
          <CentreonLogo />
        </div>
      )}
      <Typography
        color="primary"
        component="h1"
        fontWeight="bold"
        id={titleId}
        variant="h3"
      >
        {title}
      </Typography>
      <Typography component="p" variant="h5">
        {message}
      </Typography>
      <div className="flex flex-wrap justify-center gap-4">{actions}</div>
      {children}
    </section>
  );
};

export default ErrorPage;
