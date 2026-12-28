import { Box } from '@mui/material';

import { useSetAtom } from 'jotai';
import { type ReactElement, useCallback, useEffect, useState } from 'react';
import { type Layout, LayoutItem, ReactGridLayout } from 'react-grid-layout';

import { ParentSize, useMemoComponent } from '..';
import { isResizingItemAtom } from './atoms';
import { useDashboardLayoutStyles } from './Dashboard.styles';
import { getColumnsFromScreenSize, getLayout, rowHeight } from './utils';
import 'react-grid-layout/css/styles.css';

interface DashboardLayoutProps<T> {
  additionalMemoProps?: Array<unknown>;
  changeLayout?: (newLayout: Layout) => void;
  children: Array<ReactElement>;
  // Space between the grid edges, outlined while editing, and the items.
  containerPadding?: number;
  displayGrid?: boolean;
  isStatic?: boolean;
  layout: Array<T>;
}

const Handle = (axis: string, ref: React.Ref<HTMLSpanElement>) => {
  return (
    <span
      className={`react-resizable-handle react-resizable-handle-${axis}`}
      ref={ref}
    >
      <span className={`handle-content-${axis}`} />
    </span>
  );
};

const DashboardLayout = <T extends LayoutItem>({
  children,
  changeLayout,
  layout,
  isStatic = false,
  containerPadding = 12,
  displayGrid = false,
  additionalMemoProps = []
}: DashboardLayoutProps<T>): ReactElement => {
  const { classes, cx } = useDashboardLayoutStyles(isStatic);

  const [columns, setColumns] = useState(getColumnsFromScreenSize());

  const setIsResizingItem = useSetAtom(isResizingItemAtom);

  const resize = useCallback((): void => {
    setColumns(getColumnsFromScreenSize());
  }, [JSON.stringify(getColumnsFromScreenSize())]);

  const startResize = useCallback(
    (_: Layout, _e: LayoutItem | null, newItem: LayoutItem | null) => {
      setIsResizingItem((newItem as LayoutItem & { id: string })?.id ?? null);
    },
    [setIsResizingItem]
  );

  const stopResize = useCallback(() => {
    setIsResizingItem(null);
  }, [setIsResizingItem]);

  useEffect(() => {
    window.addEventListener('resize', resize);

    return (): void => {
      window.removeEventListener('resize', resize);
    };
  }, [resize]);

  const currentLayout = getLayout(layout);

  return useMemoComponent({
    Component: (
      <Box
        // An outline takes no room: toggling edition does not move the items.
        className={cx(
          'overflow-y-auto overflow-x-hidden rounded-lg outline outline-dashed -outline-offset-1 transition-[outline-color] ease-out',
          displayGrid ? 'outline-primary-main' : 'outline-transparent'
        )}
        data-editing={displayGrid}
      >
        <ParentSize>
          {({ width }): ReactElement => (
            <Box className={classes.container}>
              <ReactGridLayout
                // A drag starts from the handle only, with any pointer.
                dragConfig={{ handle: '.cf-widget-drag-handle' }}
                gridConfig={{
                  cols: columns,
                  containerPadding: [containerPadding, containerPadding],
                  margin: [12, 12],
                  rowHeight
                }}
                layout={currentLayout}
                onLayoutChange={changeLayout}
                onResizeStart={startResize}
                onResizeStop={stopResize}
                resizeConfig={{
                  handleComponent: Handle,
                  handles: ['s', 'e', 'se', 'sw', 'w']
                }}
                width={width}
              >
                {children}
              </ReactGridLayout>
            </Box>
          )}
        </ParentSize>
      </Box>
    ),
    memoProps: [
      columns,
      currentLayout,
      isStatic,
      displayGrid,
      containerPadding,
      ...additionalMemoProps
    ]
  });
};

export default DashboardLayout;
