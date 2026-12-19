import type { ReactElement, ReactNode } from 'react';

type PageHeaderMenuProps = {
  children?: ReactNode;
};

const PageHeaderMenu = ({ children }: PageHeaderMenuProps): ReactElement => (
  <nav className="relative flex -translate-y-0.5 items-start self-center">
    {children}
  </nav>
);

export { PageHeaderMenu };
