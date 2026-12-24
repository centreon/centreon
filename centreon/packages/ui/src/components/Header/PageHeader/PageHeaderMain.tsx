import type { ReactElement, ReactNode } from 'react';

type PageHeaderMainProps = {
  children?: ReactNode;
};

const PageHeaderMain = ({ children }: PageHeaderMainProps): ReactElement => (
  <div className="flex min-w-0 grow items-center gap-2">{children}</div>
);

export { PageHeaderMain };
