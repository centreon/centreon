import Delete from '@mui/icons-material/Delete';
import { Box } from '@mui/material';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { IconButton } from '../..';
import { ColumnType, type RowRecord } from '../../Listing/models';
import { DataTable } from '.';

interface Entity {
  description: string;
  id: number;
  title: string;
}

// More items than the five grid columns, so that the grid wraps.
const data: Array<Entity> = Array(7)
  .fill(0)
  .map((_, idx) => ({
    description: `Description ${idx}`,
    id: idx,
    title: `Entity ${idx}`
  }));

const CardActions = (): JSX.Element => {
  return (
    <IconButton ariaLabel="Delete" onClick={rs.fn()} title="Delete">
      <Delete fontSize="small" />
    </IconButton>
  );
};

interface InitializeDataTableGridProps {
  hasActions: boolean;
  hasCardAction: boolean;
  onClick?: () => void;
}

const initializeDataTableGrid = ({
  hasActions,
  hasCardAction,
  onClick
}: InitializeDataTableGridProps): void => {
  // A 1200px-wide parent: the viewport width is fixed.
  render(
    <div style={{ width: 1200 }}>
      <DataTable variant="grid">
        {data.map(({ title, description }) => (
          <DataTable.Item
            Actions={<CardActions />}
            description={description}
            hasActions={hasActions}
            hasCardAction={hasCardAction}
            key={title}
            onClick={onClick}
            title={title}
          />
        ))}
      </DataTable>
    </div>
  );
};

const initializeDataTableEmpty = (canCreate = false): void => {
  render(
    <DataTable isEmpty variant="grid">
      <DataTable.EmptyState
        canCreate={canCreate}
        labels={{
          actions: {
            create: 'Create'
          },
          description: 'Description',
          title: 'Welcome'
        }}
        onCreate={rs.fn()}
      />
    </DataTable>
  );
};

const initializeDataTableListing = (): void => {
  render(
    <Box sx={{ height: '100vh' }}>
      <DataTable variant="listing">
        <DataTable.Listing
          columns={[
            {
              getFormattedString: (row: RowRecord): string =>
                (row as unknown as Entity).title,
              id: 'title',
              label: 'Title',
              type: ColumnType.string
            },
            {
              getFormattedString: (row: RowRecord): string =>
                (row as unknown as Entity).description,
              id: 'description',
              label: 'Description',
              type: ColumnType.string
            }
          ]}
          rows={data}
        />
      </DataTable>
    </Box>
  );
};

const getCards = (): Array<HTMLElement> =>
  Array.from(document.querySelectorAll<HTMLElement>('[data-item-title]'));

// The cards in order, each with its title and description, laid out as a grid.
const expectCardsInOrder = (): void => {
  const cards = getCards();

  expect(cards.map((card) => card.dataset.itemTitle)).toEqual(
    data.map(({ title }) => title)
  );
  cards.forEach((card, index) => {
    expect(within(card).getByText(data[index].title)).toBeVisible();
    expect(within(card).getByText(data[index].description)).toBeVisible();
  });

  // A grid: equal cards, five per row, the last ones wrapping onto a second
  // row, in reading order.
  const boxes = cards.map((card) => card.getBoundingClientRect());
  const columns = boxes.filter(({ top }) => top === boxes[0].top).length;

  expect(columns).toBe(5);
  boxes.forEach((box, index) => {
    const column = index % columns;
    const row = Math.floor(index / columns);

    // Fractional columns: widths may differ below the pixel.
    expect(box.width).toBeCloseTo(boxes[0].width, 0);
    expect(box.left).toBe(boxes[column].left);
    expect(box.top).toBe(boxes[row * columns].top);
    expect(box.top).toBeGreaterThanOrEqual(
      boxes[0].top + row * boxes[0].height
    );
  });
};

describe('DataTable: Grid', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays items with title and description only', async () => {
    initializeDataTableGrid({
      hasActions: false,
      hasCardAction: false
    });

    for (const { title, description } of data) {
      expect(await screen.findByText(title)).toBeVisible();
      expect(screen.getByText(description)).toBeVisible();
    }

    expectCardsInOrder();
    expect(screen.queryByLabelText('Delete')).not.toBeInTheDocument();
    expect(screen.queryByLabelText('view')).not.toBeInTheDocument();
  });

  it('displays items with actions', async () => {
    initializeDataTableGrid({
      hasActions: true,
      hasCardAction: false
    });

    expect(await screen.findAllByLabelText('Delete')).toHaveLength(data.length);

    expectCardsInOrder();
    getCards().forEach((card) => {
      expect(within(card).getByLabelText('Delete')).toBeVisible();
    });
    expect(screen.queryByLabelText('view')).not.toBeInTheDocument();
  });

  it('displays items with card action only', async () => {
    initializeDataTableGrid({
      hasActions: false,
      hasCardAction: true
    });

    expect(await screen.findAllByLabelText('view')).toHaveLength(data.length);

    expectCardsInOrder();
    expect(screen.queryByLabelText('Delete')).not.toBeInTheDocument();
  });

  it('displays items with card action and bottom actions', async () => {
    initializeDataTableGrid({
      hasActions: true,
      hasCardAction: true
    });

    expect(await screen.findAllByLabelText('view')).toHaveLength(data.length);
    expect(screen.getAllByLabelText('Delete')).toHaveLength(data.length);

    expectCardsInOrder();
    getCards().forEach((card) => {
      expect(within(card).getByLabelText('view')).toBeVisible();
      expect(within(card).getByLabelText('Delete')).toBeVisible();
    });
  });
});

// What a real pointer hits at the center of the element.
const clickAsPointer = async (element: HTMLElement): Promise<void> => {
  const { left, top, width, height } = element.getBoundingClientRect();

  await userEvent.click(
    document.elementFromPoint(left + width / 2, top + height / 2) as Element
  );
};

describe('DataTable: Grid card action', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('opens the item when its title, description or thumbnail area is clicked', async () => {
    const onClick = rs.fn();
    initializeDataTableGrid({ hasActions: true, hasCardAction: true, onClick });

    await clickAsPointer(await screen.findByText('Entity 0'));
    await clickAsPointer(screen.getByText('Description 0'));

    expect(onClick).toHaveBeenCalledTimes(2);
  });

  it('opens the item once from its thumbnail button, with the keyboard too', async () => {
    const onClick = rs.fn();
    initializeDataTableGrid({ hasActions: true, hasCardAction: true, onClick });

    const [view] = await screen.findAllByLabelText('view');
    await userEvent.click(view);

    expect(onClick).toHaveBeenCalledTimes(1);

    view.focus();
    await userEvent.keyboard('{Enter}');

    expect(onClick).toHaveBeenCalledTimes(2);
  });

  it('does not open the item when one of its actions is clicked', async () => {
    const onClick = rs.fn();
    initializeDataTableGrid({ hasActions: true, hasCardAction: true, onClick });

    await clickAsPointer((await screen.findAllByLabelText('Delete'))[0]);

    expect(onClick).not.toHaveBeenCalled();
  });
});

describe('DataTable: Empty', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the title', async () => {
    initializeDataTableEmpty();

    expect(await screen.findByText('Welcome')).toBeVisible();

    expect(screen.getByText('Description')).toBeVisible();
    expect(screen.queryByText('Create')).not.toBeInTheDocument();
    expect(screen.queryByLabelText('create')).not.toBeInTheDocument();
  });

  it('displays the title and the action button', async () => {
    initializeDataTableEmpty(true);

    expect(await screen.findByText('Welcome')).toBeVisible();
    expect(screen.getByText('Create')).toBeVisible();

    expect(screen.getByText('Description')).toBeVisible();
    expect(screen.getByLabelText('create')).toBeEnabled();
    expect(screen.getByLabelText('create')).toHaveTextContent(/^Create$/);
  });
});

describe('DataTable: Listing', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the listing', async () => {
    initializeDataTableListing();

    for (const { title, description } of data) {
      expect(await screen.findByText(title)).toBeVisible();
      expect(screen.getByText(description)).toBeVisible();
    }

    expect(screen.getByText('Title')).toBeVisible();
    expect(screen.getByText('Description')).toBeVisible();
    const rows = screen.getAllByRole('row');

    expect(rows).toHaveLength(data.length + 1);
    data.forEach(({ title, description }, index) => {
      expect(rows[index + 1]).toHaveTextContent(`${title}${description}`);
    });
  });
});
