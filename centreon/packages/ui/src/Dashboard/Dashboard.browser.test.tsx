import { Typography } from '@mui/material';

import { render } from '@test-setup/render';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import type { LayoutItem } from 'react-grid-layout';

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

const initialize = (): void => {
  render(
    <DashboardLayout.Layout layout={dashboardLayout}>
      {dashboardLayout.map(({ i, content }) => (
        <DashboardLayout.Item header={<div>header</div>} id={i} key={i}>
          {[<Typography key="content">{content}</Typography>]}
        </DashboardLayout.Item>
      ))}
    </DashboardLayout.Layout>
  );
};

const panelBox = (content: string): DOMRect =>
  (
    screen.getByText(content).closest('.react-grid-item') as HTMLElement
  ).getBoundingClientRect();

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
      // Each edge is rounded on its own: equal spans may differ by 1px.
      expect(Math.abs(panel3.width - panel1.width)).toBeLessThanOrEqual(1);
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
});

const initializeMovable = (): void => {
  render(
    <DashboardLayout.Layout layout={dashboardLayout}>
      {dashboardLayout.map(({ i, content }) => (
        <DashboardLayout.Item
          canMove
          id={i}
          key={i}
          overlayActions={<button type="button">actions</button>}
        >
          {[<Typography key="content">{content}</Typography>]}
        </DashboardLayout.Item>
      ))}
    </DashboardLayout.Layout>
  );
};

const getGridItem = (content: string): HTMLElement =>
  screen.getByText(content).closest('.react-grid-item') as HTMLElement;

// Presses on the element, then moves the pointer away.
const pressAndMove = (element: HTMLElement): void => {
  const { left, top } = element.getBoundingClientRect();

  fireEvent.mouseDown(element, {
    button: 0,
    clientX: left + 2,
    clientY: top + 2
  });
  fireEvent.mouseMove(document, { clientX: left + 300, clientY: top + 200 });
};

describe('Dashboard item drag', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  afterEach(() => {
    fireEvent.mouseUp(document);
  });

  it('displays a drag handle on movable items', async () => {
    initializeMovable();

    expect(await screen.findByTestId('a_move_panel')).toBeInTheDocument();
    expect(screen.getAllByTestId(/_move_panel$/)).toHaveLength(4);
  });

  it('keeps the actions visible on items that do not hide them', async () => {
    initializeMovable();

    const [actions] = await screen.findAllByText('actions');

    expect(getComputedStyle(actions.parentElement as HTMLElement).opacity).toBe(
      '1'
    );
  });

  it('starts a drag from the handle', async () => {
    initializeMovable();

    pressAndMove(await screen.findByTestId('a_move_panel'));

    await waitFor(() =>
      expect(getGridItem('Panel 1')).toHaveClass('react-draggable-dragging')
    );
  });

  it('does not start a drag from the content of the item', async () => {
    initializeMovable();

    await screen.findByTestId('a_move_panel');
    pressAndMove(screen.getByText('Panel 1'));

    expect(getGridItem('Panel 1')).not.toHaveClass('react-draggable-dragging');
  });

  it('reveals the item actions when one of them has the keyboard focus', async () => {
    render(
      <DashboardLayout.Layout layout={dashboardLayout}>
        {dashboardLayout.map(({ i, content }) => (
          <DashboardLayout.Item
            hasActionsOnHover
            id={i}
            key={i}
            overlayActions={<button type="button">actions</button>}
          >
            {[<Typography key="content">{content}</Typography>]}
          </DashboardLayout.Item>
        ))}
      </DashboardLayout.Layout>
    );

    const [actions] = await screen.findAllByText('actions');
    const overlayActions = actions.parentElement as HTMLElement;

    expect(getComputedStyle(overlayActions).opacity).toBe('0');

    actions.focus();

    await waitFor(() =>
      expect(getComputedStyle(overlayActions).opacity).toBe('1')
    );
  });

  it('lets a click reach the item actions without hovering the item first', async () => {
    render(
      <DashboardLayout.Layout layout={dashboardLayout}>
        {dashboardLayout.map(({ i, content }) => (
          <DashboardLayout.Item
            id={i}
            key={i}
            overlayActions={<button type="button">actions</button>}
            overlayInfo={<span>info</span>}
          >
            {[<Typography key="content">{content}</Typography>]}
          </DashboardLayout.Item>
        ))}
      </DashboardLayout.Layout>
    );

    const [actions] = await screen.findAllByText('actions');

    // Once the grid has laid the items out.
    await waitFor(() => {
      const { height, left, top, width } = actions.getBoundingClientRect();

      expect(
        document.elementFromPoint(left + width / 2, top + height / 2)
      ).toBe(actions);
    });
  });

  it('keeps the item actions above a widget content stacked on its own', async () => {
    render(
      <DashboardLayout.Layout layout={dashboardLayout}>
        {dashboardLayout.map(({ i, content }) => (
          <DashboardLayout.Item
            id={i}
            key={i}
            overlayActions={<button type="button">actions</button>}
          >
            {[
              <div
                key="content"
                style={{ height: '100%', position: 'relative', zIndex: 1 }}
              >
                {content}
              </div>
            ]}
          </DashboardLayout.Item>
        ))}
      </DashboardLayout.Layout>
    );

    const [actions] = await screen.findAllByText('actions');

    await waitFor(() => {
      const { height, left, top, width } = actions.getBoundingClientRect();

      expect(
        document.elementFromPoint(left + width / 2, top + height / 2)
      ).toBe(actions);
    });
  });

  it('keeps 12px between the grid edges and the items by default', async () => {
    initializeMovable();

    await screen.findByTestId('a_move_panel');

    const grid = document.querySelector('.react-grid-layout') as HTMLElement;

    expect(
      getGridItem('Panel 1').getBoundingClientRect().left -
        grid.getBoundingClientRect().left
    ).toBe(12);
  });

  it('starts a touch drag from the handle only', async () => {
    initializeMovable();

    const handle = await screen.findByTestId('a_move_panel');
    const touch = (element: Element, x: number, y: number) => {
      const point = new Touch({
        clientX: x,
        clientY: y,
        identifier: 0,
        target: element
      });

      return { changedTouches: [point], touches: [point] };
    };

    const content = screen.getByText('Panel 1');
    fireEvent.touchStart(content, touch(content, 20, 20));
    fireEvent.touchMove(content, touch(content, 300, 200));

    expect(getGridItem('Panel 1')).not.toHaveClass('react-draggable-dragging');
    fireEvent.touchEnd(content, touch(content, 300, 200));

    const { left, top } = handle.getBoundingClientRect();
    fireEvent.touchStart(handle, touch(handle, left + 2, top + 2));
    fireEvent.touchMove(handle, touch(handle, left + 300, top + 200));

    await waitFor(() =>
      expect(getGridItem('Panel 1')).toHaveClass('react-draggable-dragging')
    );
    fireEvent.touchEnd(handle, touch(handle, left + 300, top + 200));
  });
});

describe('Dashboard edit zone', () => {
  it('outlines the grid while editing, without moving the items', async () => {
    expect.hasAssertions();

    const getLayout = (displayGrid: boolean): JSX.Element => (
      <DashboardLayout.Layout
        displayGrid={displayGrid}
        layout={dashboardLayout}
      >
        {dashboardLayout.map(({ i, content }) => (
          <DashboardLayout.Item id={i} key={i}>
            {[<Typography key="content">{content}</Typography>]}
          </DashboardLayout.Item>
        ))}
      </DashboardLayout.Layout>
    );
    const getEditZone = (): HTMLElement =>
      document.querySelector('[data-editing]') as HTMLElement;

    const { rerender } = render(getLayout(false));

    await waitFor(() => expect(panelBox('Panel 1').width).toBeGreaterThan(0));
    const { left, top } = panelBox('Panel 1');
    const { outlineColor } = getComputedStyle(getEditZone());

    rerender(getLayout(true));

    await waitFor(() =>
      expect(getComputedStyle(getEditZone()).outlineColor).not.toBe(
        outlineColor
      )
    );
    expect(getComputedStyle(getEditZone()).outlineStyle).toBe('dashed');
    expect(panelBox('Panel 1').left).toBe(left);
    expect(panelBox('Panel 1').top).toBe(top);
  });
});
