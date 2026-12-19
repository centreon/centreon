import type { ReactElement, ReactNode } from 'react';

type PageHeaderActionsProps = {
  children?: ReactNode;
};

const PageHeaderActions = ({
  children
}: PageHeaderActionsProps): ReactElement => (
  <header className="flex gap-4 [&>button:hover]:bg-header-page-action-background-active [&>button:hover]:text-header-page-action-color-active [&>button]:bg-header-page-action-background-default [&>button]:text-header-page-action-color-default">
    {children}
  </header>
);

export { PageHeaderActions };
