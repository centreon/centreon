import { Divider, Typography } from '@mui/material';

import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { useDashboardStyles } from './Dashboard.styles';

const labelAction = 'Action';

interface Props {
  isEditing: boolean;
  isFullscreen: boolean;
}

// The action row of the dashboard header.
const HeaderActions = ({ isEditing, isFullscreen }: Props): JSX.Element => {
  const { classes } = useDashboardStyles();

  return (
    <div
      className={classes.headerActionsRow}
      data-editing={isEditing}
      data-fullscreen={isFullscreen}
      data-testid="header-actions"
    >
      <button type="button">{labelAction}</button>
    </div>
  );
};

const initialize = (props: Props): void => {
  render(<HeaderActions {...props} />);
};

const expectOpacity = (opacity: string): Promise<void> =>
  waitFor(() =>
    expect(getComputedStyle(screen.getByTestId('header-actions')).opacity).toBe(
      opacity
    )
  );

describe('Dashboard header actions', () => {
  beforeEach(() => {
    expect.hasAssertions();
    // A mouse: the row can be revealed on hover.
    expect(
      window.matchMedia('(hover: hover) and (pointer: fine)').matches
    ).toBe(true);
  });

  it('are visible out of fullscreen', async () => {
    initialize({ isEditing: false, isFullscreen: false });

    await expectOpacity('1');
  });

  // Revealed on hover too: synthetic events do not set the :hover state.
  it('are hidden in fullscreen', async () => {
    initialize({ isEditing: false, isFullscreen: true });

    await expectOpacity('0');
  });

  it('are shown in fullscreen when focused with the keyboard', async () => {
    initialize({ isEditing: false, isFullscreen: true });

    await expectOpacity('0');

    await userEvent.tab();

    expect(screen.getByText(labelAction)).toHaveFocus();
    await expectOpacity('1');
  });

  it('stay visible in fullscreen while editing', async () => {
    initialize({ isEditing: true, isFullscreen: true });

    await expectOpacity('1');
  });
});

const longName =
  'Production network infrastructure status overview of the datacenter';

interface TitleProps {
  description: string;
  name: string;
  width: number;
}

// The header row: the title group, then the actions.
const HeaderRow = ({ description, name, width }: TitleProps): JSX.Element => {
  const { classes } = useDashboardStyles();

  return (
    <div className={classes.headerRow} style={{ width }}>
      <div className={classes.headerStart}>
        <div className={classes.titleGroup}>
          <Typography className={classes.titleText} variant="h1">
            {name}
          </Typography>
          <Divider
            className={classes.titleSeparator}
            flexItem
            orientation="vertical"
          />
          <Typography className={classes.titleDescription} variant="body2">
            {description}
          </Typography>
        </div>
      </div>
      <div className={classes.headerActionsRow} data-testid="header-actions">
        <button type="button">{labelAction}</button>
      </div>
    </div>
  );
};

const isTruncated = (element: HTMLElement): boolean =>
  element.scrollWidth > element.clientWidth;

describe('Dashboard header title', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('is shortened before reaching the actions on a narrow page', () => {
    render(<HeaderRow description="Description" name={longName} width={400} />);

    const title = screen.getByText(longName);

    expect(isTruncated(title)).toBe(true);
    expect(title.getBoundingClientRect().right).toBeLessThanOrEqual(
      screen.getByTestId('header-actions').getBoundingClientRect().left
    );
  });

  it('gives its room to the title before the description', () => {
    render(
      <HeaderRow
        description="A long description of what the dashboard displays"
        name="My dashboard"
        width={500}
      />
    );

    expect(isTruncated(screen.getByText('My dashboard'))).toBe(false);
    expect(
      isTruncated(
        screen.getByText('A long description of what the dashboard displays')
      )
    ).toBe(true);
  });
});
