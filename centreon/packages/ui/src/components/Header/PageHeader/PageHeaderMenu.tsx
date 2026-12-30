import type { ReactElement, ReactNode } from 'react';

type PageHeaderMenuProps = {
  children?: ReactNode;
};

const PageHeaderMenu = ({ children }: PageHeaderMenuProps): ReactElement => (
  <nav className="relative flex items-center">{children}</nav>
);

export { PageHeaderMenu };
