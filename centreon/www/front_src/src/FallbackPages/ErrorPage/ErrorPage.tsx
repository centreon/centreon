import { Typography } from '@mui/material';

import { type ReactElement, type ReactNode, useId } from 'react';

interface Props {
  actions: ReactNode;
  children?: ReactNode;
  message: string;
  title: string;
}

// The layout of the error pages, in the page area.
const ErrorPage = ({
  actions,
  children,
  message,
  title
}: Props): ReactElement => {
  const titleId = useId();

  return (
    <section
      aria-labelledby={titleId}
      className="flex h-full flex-col items-center justify-center gap-6 p-6 text-center"
    >
      <Typography
        color="primary"
        component="h1"
        fontWeight="bold"
        id={titleId}
        variant="h3"
      >
        {title}
      </Typography>
      <Typography variant="h5">{message}</Typography>
      <div className="flex flex-wrap justify-center gap-4">{actions}</div>
      {children}
    </section>
  );
};

export default ErrorPage;
