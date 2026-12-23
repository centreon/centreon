import type { ReactElement, ReactNode } from 'react';

type DataTableProps = {
  children?: ReactNode | Array<ReactNode>;
  isEmpty?: boolean;
  variant: 'grid' | 'listing';
};

const emptyClassName = 'flex w-full justify-center *:w-auto';

const variantClassNames = {
  // Five equal columns, fewer when they would be narrower than 220px.
  grid: 'grid grid-cols-[repeat(auto-fill,minmax(max(220px,calc((100%-64px)/5)),1fr))] gap-4 *:w-auto',
  listing: 'flex h-full'
};

/** *
 * @description DataTable component is used to display a list of items.
 * It supports grids (as cards) and tables (as rows) with filtering, pagination, sorting, and other features
 */
const DataTable = ({
  children,
  variant = 'grid',
  isEmpty = false
}: DataTableProps): ReactElement => {
  return (
    <div className="h-full overflow-y-auto">
      <div
        className={isEmpty ? emptyClassName : variantClassNames[variant]}
        data-is-empty={isEmpty}
        data-variant={variant}
      >
        {children}
      </div>
    </div>
  );
};

export { DataTable };
