import type { ReactElement, ReactNode } from 'react';

type PageHeaderProps = {
  children?: ReactNode;
};

const PageHeader = ({ children }: PageHeaderProps): ReactElement => (
  <section className="flex items-center gap-8 border-b border-divider pb-2">
    {children}
  </section>
);

export { PageHeader };
