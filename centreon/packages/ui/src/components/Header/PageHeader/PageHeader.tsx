import type { ReactElement, ReactNode } from 'react';

type PageHeaderProps = {
  children?: ReactNode;
};

// The page title row of the Design System: 48px (6px, a 36px line, 6px), then a
// 1px divider across the page.
const PageHeader = ({ children }: PageHeaderProps): ReactElement => (
  <section className="box-border flex min-h-[49px] items-center gap-6 border-b border-divider px-4 py-1.5">
    {children}
  </section>
);

export { PageHeader };
