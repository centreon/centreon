import { Typography } from '@mui/material';

import { DashboardLayout } from '@centreon/ui';
import { PageLayout } from '@centreon/ui/components';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';

import { useDashboardStyles } from './Dashboard.styles';
import { dashboardGridPadding } from './Layout/constants';

const layout = [
  { h: 3, i: 'a', w: 6, x: 0, y: 0 },
  { h: 3, i: 'b', w: 6, x: 6, y: 0 },
  { h: 30, i: 'c', w: 12, x: 0, y: 3 }
];

// The structure of the dashboard page: its header row, then the grid.
const Page = ({ isEditing }: { isEditing: boolean }): JSX.Element => {
  const { classes } = useDashboardStyles();

  return (
    <PageLayout>
      <PageLayout.Header>
        <div className={classes.headerRow} data-testid="header-row">
          <div className={classes.headerStart}>
            <Typography
              aria-label="page header title"
              className={classes.titleText}
              variant="h1"
            >
              My dashboard
            </Typography>
          </div>
        </div>
      </PageLayout.Header>
      <PageLayout.Body>
        <div className={classes.body}>
          <DashboardLayout.Layout
            containerPadding={dashboardGridPadding}
            displayGrid={isEditing}
            isStatic={!isEditing}
            layout={layout}
          >
            {layout.map(({ i }) => (
              <DashboardLayout.Item id={i} key={i}>
                {[<Typography key="content">{`Widget ${i}`}</Typography>]}
              </DashboardLayout.Item>
            ))}
          </DashboardLayout.Layout>
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

const labelEdit = 'Edit';

const Frame = ({ isEditing }: { isEditing: boolean }): JSX.Element => {
  const [editing, setEditing] = useState(isEditing);

  return (
    <div
      style={{ height: 900, left: 0, position: 'fixed', top: 0, width: 1440 }}
    >
      <button
        onClick={() => setEditing(true)}
        style={{ position: 'fixed', right: 0, top: 0 }}
        type="button"
      >
        {labelEdit}
      </button>
      <Page isEditing={editing} />
    </div>
  );
};

const initialize = (isEditing: boolean): void => {
  render(<Frame isEditing={isEditing} />);
};

const getWidget = (): DOMRect =>
  (
    screen.getByText('Widget a').closest('.react-grid-item') as HTMLElement
  ).getBoundingClientRect();

const getDividerBottom = (): number =>
  screen.getByTestId('header-row').getBoundingClientRect().bottom;

const getEditZone = (): HTMLElement =>
  document.querySelector('[data-editing]') as HTMLElement;

describe('Dashboard spacing', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('places the widgets 12px below the header divider, aligned with the header content', async () => {
    initialize(false);

    await waitFor(() => {
      expect(
        Math.abs(getWidget().top - getDividerBottom() - 12)
      ).toBeLessThanOrEqual(1);
    });

    const title = screen.getByLabelText('page header title');

    expect(
      Math.abs(getWidget().left - title.getBoundingClientRect().left)
    ).toBeLessThanOrEqual(1);
  });

  it('outlines the grid just around the widgets while editing, without moving them', async () => {
    initialize(false);

    await waitFor(() => expect(getWidget().width).toBeGreaterThan(0));
    const viewPosition = getWidget();

    await userEvent.click(screen.getByText(labelEdit));

    await waitFor(() =>
      expect(getEditZone()).toHaveAttribute('data-editing', 'true')
    );

    const editZone = getEditZone().getBoundingClientRect();
    const { outlineStyle, outlineWidth } = getComputedStyle(getEditZone());

    expect([outlineStyle, outlineWidth]).toEqual(['dashed', '1px']);
    expect(getWidget().top).toBe(viewPosition.top);
    expect(getWidget().left).toBe(viewPosition.left);
    // The outline 8px below the divider, the widget 4px inside it.
    expect(Math.round(editZone.top - getDividerBottom())).toBe(8);
    expect(Math.round(getWidget().top - editZone.top)).toBe(4);
    expect(Math.round(getWidget().left - editZone.left)).toBe(4);
  });

  it('keeps the bottom of the grid within the page', async () => {
    initialize(false);

    await waitFor(() => expect(getWidget().width).toBeGreaterThan(0));

    const pageBody = document.querySelector('#page-body') as HTMLElement;

    expect(getEditZone().getBoundingClientRect().bottom).toBeLessThanOrEqual(
      pageBody.getBoundingClientRect().bottom
    );
  });
});
