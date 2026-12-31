import { Typography } from '@mui/material';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import type { Layout, LayoutItem } from 'react-grid-layout';

import { DashboardLayout } from '.';

interface CustomLayout extends LayoutItem {
  content: string;
  shouldUseFluidTypography?: boolean;
}

const dashboardLayout: Array<CustomLayout> = [
  {
    content: 'Panel 1',
    h: 4,
    i: 'a',
    shouldUseFluidTypography: false,
    w: 6,
    x: 0,
    y: 0
  },
  {
    content: 'Panel 2',
    h: 3,
    i: 'b',
    minW: 2,
    w: 7,
    x: 1,
    y: 7
  },
  {
    content: 'Panel 3',
    h: 7,
    i: 'c',
    w: 6,
    x: 6,
    y: 6
  },
  {
    content: 'Panel 4',
    h: 3,
    i: 'd',
    minW: 2,
    w: 5,
    x: 4,
    y: 10
  }
];

const initialize = (changeLayout?: (layout: Layout) => void): void => {
  render(
    <DashboardLayout.Layout
      changeLayout={changeLayout}
      layout={dashboardLayout}
    >
      {dashboardLayout.map(({ i, content }) => (
        <DashboardLayout.Item canMove header={<div>header</div>} id={i} key={i}>
          {[<Typography key="content">{content}</Typography>]}
        </DashboardLayout.Item>
      ))}
    </DashboardLayout.Layout>
  );
};

const panel = (content: string): HTMLElement =>
  screen.getByText(content).closest('.react-grid-item') as HTMLElement;

const panelBox = (content: string): DOMRect =>
  panel(content).getBoundingClientRect();

const dragBy = (element: Element, x: number, y: number): void => {
  const { left, top } = element.getBoundingClientRect();

  fireEvent.mouseDown(element, { clientX: left, clientY: top });
  fireEvent.mouseMove(document, {
    clientX: left + x / 2,
    clientY: top + y / 2
  });
  fireEvent.mouseMove(document, { clientX: left + x, clientY: top + y });
  fireEvent.mouseUp(document, { clientX: left + x, clientY: top + y });
};

// The grid first renders at a placeholder width, then at its measured one.
const waitForGridWidth = (): Promise<void> =>
  waitFor(() =>
    expect(panelBox('Panel 1').width).toBeGreaterThan(window.innerWidth / 5)
  );

const lastItem = (
  changeLayout: ReturnType<typeof rs.fn>,
  id: string
): LayoutItem | undefined =>
  (changeLayout.mock.lastCall?.[0] as Layout | undefined)?.find(
    ({ i }) => i === id
  );

describe('Dashboard', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays placeholder when panels is out of viewport', async () => {
    initialize();

    // The four panels render with their header. Panels 1 and 3 share the
    // first row (Panel 3 taller), Panel 2 sits below Panel 3 starting within
    // Panel 1's width, and Panel 4 is below Panel 2.
    expect(await screen.findByText('Panel 1')).toBeVisible();
    expect(screen.getByText('Panel 2')).toBeVisible();
    expect(screen.getByText('Panel 3')).toBeVisible();
    expect(screen.getByText('Panel 4')).toBeInTheDocument();
    expect(screen.getAllByText('header')).toHaveLength(4);

    await waitFor(() => {
      const panel1 = panelBox('Panel 1');
      const panel3 = panelBox('Panel 3');

      expect(panel1.width).toBeGreaterThan(0);
      expect(panel3.top).toBe(panel1.top);
      expect(panel3.left).toBeGreaterThan(panel1.right);
      expect(panel3.width).toBe(panel1.width);
      expect(panel3.height).toBeGreaterThan(panel1.height);
    });

    const panel1 = panelBox('Panel 1');
    const panel2 = panelBox('Panel 2');
    const panel3 = panelBox('Panel 3');
    const panel4 = panelBox('Panel 4');

    expect(panel2.top).toBeGreaterThan(panel3.bottom);
    expect(panel2.left).toBeGreaterThan(panel1.left);
    expect(panel2.left).toBeLessThan(panel1.right);
    expect(panel4.top).toBeGreaterThan(panel2.bottom);
  });

  it('moves a panel when its header is dragged', async () => {
    const changeLayout = rs.fn();
    initialize(changeLayout);

    await waitForGridWidth();
    const { left, width } = panelBox('Panel 1');

    dragBy(screen.getByTestId('a_move_panel'), width * 2.5, 0);

    await waitFor(() =>
      expect(lastItem(changeLayout, 'a')?.x).toBeGreaterThan(6)
    );
    await waitFor(() =>
      expect(panelBox('Panel 1').left).toBeGreaterThan(left + width)
    );
  });

  it('resizes a panel when its corner is dragged', async () => {
    const changeLayout = rs.fn();
    initialize(changeLayout);

    await waitForGridWidth();
    const { height, width } = panelBox('Panel 3');

    dragBy(
      panel('Panel 3').querySelector('.react-resizable-handle-se') as Element,
      width,
      150
    );

    await waitFor(() => {
      expect(lastItem(changeLayout, 'c')?.w).toBeGreaterThan(6);
      expect(lastItem(changeLayout, 'c')?.h).toBeGreaterThan(7);
    });
    await waitFor(() => {
      expect(panelBox('Panel 3').width).toBeGreaterThan(width);
      expect(panelBox('Panel 3').height).toBeGreaterThan(height);
    });
  });

  it('displays the content rendered from the viewport state', async () => {
    render(
      <DashboardLayout.Layout layout={[{ h: 4, i: 'a', w: 6, x: 0, y: 0 }]}>
        {[
          <DashboardLayout.Item
            id="a"
            key="a"
            renderContent={({ isInViewport }) => (
              <p>{isInViewport ? 'Visible content' : 'Hidden content'}</p>
            )}
          />
        ]}
      </DashboardLayout.Layout>
    );

    expect(await screen.findByText('Visible content')).toBeVisible();
  });
});
