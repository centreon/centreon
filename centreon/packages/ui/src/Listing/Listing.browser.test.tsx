import { Button, Typography } from '@mui/material';

import { ListingVariant } from '@centreon/ui-context';

import { rs } from '@rstest/core';
import { render } from '@test-setup/render';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { type ReactElement, useState } from 'react';

import Listing from '.';
import {
  type Column,
  ColumnType,
  type ComponentColumnProps,
  type RowRecord
} from './models';

interface NamedRow {
  name: string;
}

const getName = (row: RowRecord): string => (row as unknown as NamedRow).name;

const ButtonColumn = ({ row }: ComponentColumnProps): JSX.Element => (
  <Button size="small">Click to reveal details about {getName(row)}</Button>
);

const CheckboxColumn = ({ row }: ComponentColumnProps): JSX.Element => {
  const [checked, setChecked] = useState(false);

  return (
    <input
      aria-label={`Toggle ${getName(row)}`}
      checked={checked}
      onChange={(event) => setChecked(event.target.checked)}
      type="checkbox"
    />
  );
};

const LargeText = (): JSX.Element => (
  <Typography sx={{ whiteSpace: 'normal' }}>
    This is a large text that fills the content
  </Typography>
);

interface Item {
  active: boolean;
  description: string;
  disableCheckbox: boolean;
  disableRow: boolean;
  id: number;
  name: string;
  selected: boolean;
  subItems?: Array<Item>;
}

const tenElements = new Array(10).fill(0);

const generateSubItems = (): Array<Item> => {
  return tenElements.map((_, subIndex) => ({
    active: false,
    description: `Sub item ${subIndex * 10} description`,
    disableCheckbox: false,
    disableRow: false,
    id: subIndex * 10,
    name: `Sub Item ${subIndex * 10}`,
    selected: false
  }));
};

const listingWithSubItems: Array<Item> = tenElements.map((_, index) => ({
  active: false,
  description: `Entity ${index}`,
  disableCheckbox: false,
  disableRow: false,
  id: index,
  name: `E${index}`,
  selected: false,
  subItems: index % 2 === 0 ? generateSubItems() : undefined
}));

const listingWithSubItems3Rows: Array<Item> = Array(3)
  .fill(0)
  .map((_, index) => ({
    active: false,
    description: `Entity ${index}`,
    disableCheckbox: false,
    disableRow: false,
    id: index,
    name: `E${index}`,
    selected: false,
    subItems: index % 2 === 0 ? generateSubItems() : undefined
  }));

const defaultColumn: Array<Column> = [
  {
    getFormattedString: getName,
    id: 'name',
    label: 'Name',
    type: ColumnType.string
  },
  {
    getFormattedString: (row: RowRecord): string =>
      (row as unknown as Item).description,
    id: 'description',
    label: 'Description',
    type: ColumnType.string
  },
  {
    Component: LargeText,
    id: '#',
    label: 'Custom',
    type: ColumnType.component,
    width: '100px'
  }
];

const columnsWithSubItems: Array<Column> = [
  {
    getFormattedString: getName,
    id: 'name',
    label: 'Name',
    type: ColumnType.string
  },
  {
    getFormattedString: (row: RowRecord): string =>
      (row as unknown as Item).description,
    id: 'description',
    label: 'Description',
    type: ColumnType.string
  },
  {
    Component: ButtonColumn,
    displaySubItemsCaret: true,
    id: '#',
    label: 'Custom',
    type: ColumnType.component,
    width: '350px'
  }
];

const expandedItems = [0, 8];

// Rendered in the 1280px-wide rstest viewport.
const mountListingResponsive = (listingVariant: ListingVariant): void => {
  render(
    <div style={{ height: '100vh' }}>
      <Listing
        columns={defaultColumn}
        currentPage={1}
        isResponsive
        limit={10}
        listingVariant={listingVariant}
        rows={listingWithSubItems}
        totalRows={10}
      />
    </div>
  );
};

interface TestComponentProps {
  canCheckSubItems?: boolean;
  isSmallListing?: boolean;
}

const TestComponent = ({
  isSmallListing = false,
  canCheckSubItems = false
}: TestComponentProps): JSX.Element => {
  const [selectedRows, setSelectedRows] = useState<Array<Item>>([]);

  return (
    <Listing
      checkable
      columns={columnsWithSubItems}
      currentPage={1}
      limit={10}
      onSelectRows={setSelectedRows}
      rows={isSmallListing ? listingWithSubItems3Rows : listingWithSubItems}
      selectedRows={selectedRows}
      subItems={{
        canCheckSubItems,
        enable: true,
        getRowProperty: () => 'subItems',
        labelCollapse: 'Collapse',
        labelExpand: 'Expand'
      }}
      totalRows={10}
    />
  );
};

const mountListingForSubItems = ({
  isSmallListing = false,
  canCheckSubItems = false
}: TestComponentProps): void => {
  render(
    <div style={{ height: '100vh' }}>
      <TestComponent
        canCheckSubItems={canCheckSubItems}
        isSmallListing={isSmallListing}
      />
    </div>
  );
};

// Every row collapsed: the headers, the ten rows in order, an expand caret on
// the rows with sub items only, and no sub item.
const expectCollapsedListing = (): void => {
  ['Name', 'Description', 'Custom'].forEach((label) => {
    expect(screen.getByText(label)).toBeVisible();
  });

  listingWithSubItems.forEach(({ id, name, description, subItems }) => {
    expect(screen.getByText(name)).toBeVisible();
    expect(screen.getByText(description)).toBeVisible();
    expect(
      screen.getByText(`Click to reveal details about ${name}`)
    ).toBeVisible();

    if (subItems) {
      expect(screen.getByLabelText(`Expand ${id}`)).toBeVisible();
    } else {
      expect(screen.queryByLabelText(`Expand ${id}`)).not.toBeInTheDocument();
    }
    expect(screen.queryByLabelText(`Collapse ${id}`)).not.toBeInTheDocument();
  });

  expect(screen.queryByText(/^Sub Item/)).not.toBeInTheDocument();
  expect(screen.queryByText(/^Sub item/)).not.toBeInTheDocument();

  const names = screen
    .getAllByText(/^E\d$/)
    .map((element) => element.textContent);

  expect(names).toEqual(listingWithSubItems.map(({ name }) => name));
};

// The headers, the rows in order and the large text of the last column on
// each row.
const expectResponsiveListing = (): void => {
  ['Name', 'Description', 'Custom'].forEach((label) => {
    expect(screen.getByText(label)).toBeVisible();
  });
  expect(
    screen.getAllByText('This is a large text that fills the content')
  ).toHaveLength(10);

  const names = screen
    .getAllByText(/^E\d$/)
    .map((element) => element.textContent);

  expect(names).toEqual(listingWithSubItems.map(({ name }) => name));
};

// The header row keeps the variant's height; the rows grow to fit the large
// text, which wraps onto several lines. How many lines depends on the
// platform's text metrics, so the rows are not compared to a fixed height.
const expectLastColumnOnSeveralLines = async (
  headerHeight: number
): Promise<void> => {
  await waitFor(() => {
    const [header, ...rows] = getComputedStyle(getTable())
      .gridTemplateRows.split(' ')
      .map(Number.parseFloat);

    expect(header).toBe(headerHeight);
    expect(rows).toHaveLength(10);
    rows.forEach((row) => {
      expect(row).toBe(rows[0]);
      expect(row).toBeGreaterThan(headerHeight);
    });
  });

  screen
    .getAllByText('This is a large text that fills the content')
    .forEach((text) => {
      const lineHeight = Number.parseFloat(getComputedStyle(text).lineHeight);

      expect(text.getBoundingClientRect().height).toBeGreaterThanOrEqual(
        2 * lineHeight
      );
    });
};

const getTable = (): HTMLElement => {
  const table = document.querySelector<HTMLElement>('.MuiTable-root');

  if (!table) {
    throw new Error('No table');
  }

  return table;
};

describe('Listing', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  describe('Sub items', () => {
    it('expands the row when the corresponding icon is clicked', async () => {
      mountListingForSubItems({});

      expect(await screen.findByText('E0')).toBeVisible();

      for (const index of expandedItems) {
        const subItems = generateSubItems();

        await userEvent.click(screen.getByLabelText(`Expand ${index}`));

        expect(
          await screen.findByLabelText(`Collapse ${index}`)
        ).toBeInTheDocument();

        for (const { name, description } of subItems) {
          expect(await screen.findByText(name)).toBeInTheDocument();
          expect(screen.getByText(description)).toBeInTheDocument();
        }

        await userEvent.click(screen.getByLabelText(`Collapse ${index}`));
      }

      await waitFor(() => {
        expect(screen.queryByText('Sub Item 0')).not.toBeInTheDocument();
      });
      expectCollapsedListing();
    });

    it('collapses the row when the corresponding icon is clicked', async () => {
      mountListingForSubItems({});

      await userEvent.click(await screen.findByLabelText('Expand 0'));

      expect(await screen.findByText('Sub item 10 description')).toBeVisible();

      await userEvent.click(screen.getByLabelText('Collapse 0'));

      await waitFor(() => {
        expect(screen.queryByText(/Sub item 10/)).not.toBeInTheDocument();
      });

      expectCollapsedListing();
    });

    it('displays only one row as hovered when mutilple rows are expanded and a sub item row is hovered', async () => {
      mountListingForSubItems({ isSmallListing: true });

      await userEvent.click(await screen.findByLabelText('Expand 2'));
      await userEvent.click(await screen.findByLabelText('Expand 0'));

      expect(await screen.findByLabelText('Collapse 0')).toBeVisible();
      expect(await screen.findByLabelText('Collapse 2')).toBeVisible();

      await userEvent.hover(screen.getAllByText('Sub Item 0')[0]);

      await waitFor(() => {
        expect(
          document.querySelectorAll('[data-is-hovered="true"]')
        ).toHaveLength(1);
      });
      const hoveredRow = document.querySelector<HTMLElement>(
        '[data-is-hovered="true"]'
      );

      expect(
        within(hoveredRow as HTMLElement).getByText('Sub Item 0')
      ).toBeInTheDocument();

      await userEvent.click(screen.getByLabelText('Collapse 0'));
      await userEvent.click(screen.getByLabelText('Collapse 2'));
    });

    it('selects displayed rows when a row is selected and another row is selected with the shift key', async () => {
      const user = userEvent.setup();

      mountListingForSubItems({ canCheckSubItems: true, isSmallListing: true });

      await user.click(await screen.findByLabelText('Expand 2'));

      expect(await screen.findByLabelText('Collapse 2')).toBeVisible();

      await user.click(screen.getAllByLabelText('Select row 2')[0]);
      await user.keyboard('{Shift>}');
      await user.click(screen.getByLabelText('Select row 50'));
      await user.keyboard('{/Shift}');

      await waitFor(() => {
        expect(screen.getByLabelText('Select row 40')).toBeChecked();
      });
      expect(screen.getAllByLabelText('Select row 2')[0]).toBeChecked();
      expect(screen.getByLabelText('Select row 10')).toBeChecked();
      expect(screen.getByLabelText('Select row 20')).toBeChecked();
      expect(screen.getByLabelText('Select row 30')).toBeChecked();
      expect(screen.getByLabelText('Select row 40')).toBeChecked();

      await user.click(screen.getByLabelText('Collapse 2'));
    });

    it('selects displayed rows when the corresponding checkbox is clicked', async () => {
      mountListingForSubItems({ canCheckSubItems: true, isSmallListing: true });

      await userEvent.click(await screen.findByLabelText('Expand 2'));

      expect(await screen.findByLabelText('Collapse 2')).toBeVisible();

      await userEvent.click(screen.getAllByLabelText('Select all')[0]);

      await waitFor(() => {
        expect(screen.getAllByLabelText('Select row 2')[0]).toBeChecked();
      });
      tenElements.forEach((_, index) => {
        if (index === 0) {
          expect(screen.getAllByLabelText('Select row 0')[1]).toBeChecked();

          return;
        }
        expect(screen.getByLabelText(`Select row ${index * 10}`)).toBeChecked();
      });
      expect(screen.getByLabelText('Select row 1')).toBeChecked();
      expect(screen.getByLabelText('Select row 2')).toBeChecked();

      await userEvent.click(screen.getByLabelText('Collapse 2'));
    });
  });

  it('displays the last column on several lines in compact mode when the isResponsive prop is set', async () => {
    mountListingResponsive(ListingVariant.compact);

    await expectLastColumnOnSeveralLines(30);

    expectResponsiveListing();
  });

  it('displays the last column on several lines in extended mode when the isResponsive prop is set', async () => {
    mountListingResponsive(ListingVariant.extended);

    await expectLastColumnOnSeveralLines(38);

    expectResponsiveListing();
  });

  it('toggles a checkbox in a clickable column without clicking the row', async () => {
    const onRowClick = rs.fn();

    render(
      <div style={{ height: '100vh' }}>
        <Listing
          columns={[
            {
              Component: CheckboxColumn,
              clickable: true,
              id: 'toggle',
              label: 'Toggle',
              type: ColumnType.component
            }
          ]}
          currentPage={1}
          limit={10}
          onRowClick={onRowClick}
          rows={[{ id: 0, name: 'E0' }]}
          totalRows={1}
        />
      </div>
    );

    await userEvent.click(await screen.findByLabelText('Toggle E0'));

    await waitFor(() => {
      expect(screen.getByLabelText('Toggle E0')).toBeChecked();
    });
    expect(onRowClick).not.toHaveBeenCalled();
  });

  describe('Group rows', () => {
    interface GroupedRow {
      id: string;
      isGroup?: boolean;
      name: string;
    }

    const groupedRows: Array<GroupedRow> = [
      { id: 'group-a', isGroup: true, name: 'Group A' },
      { id: 'a1', name: 'A1' },
      { id: 'a2', name: 'A2' },
      { id: 'group-b', isGroup: true, name: 'Group B' },
      { id: 'b1', name: 'B1' }
    ];

    const GroupHeader = ({ row }: { row: GroupedRow }): ReactElement => (
      <strong>Header of {row.name}</strong>
    );

    const renderGrouped = ({
      onRowClick = rs.fn(),
      onSelectRows = rs.fn(),
      selectedRows = []
    }: {
      onRowClick?: (row: GroupedRow) => void;
      onSelectRows?: (rows: Array<GroupedRow>) => void;
      selectedRows?: Array<GroupedRow>;
    } = {}): void => {
      render(
        <div style={{ height: '100vh' }}>
          <Listing<GroupedRow>
            checkable
            columns={defaultColumn.slice(0, 2)}
            currentPage={0}
            groupRows={{
              Component: GroupHeader,
              isGroupRow: (row) => !!row.isGroup
            }}
            limit={10}
            onRowClick={onRowClick}
            onSelectRows={onSelectRows}
            rows={groupedRows}
            selectedRows={selectedRows}
            totalRows={3}
          />
        </div>
      );
    };

    it('draws a group row as a header across the whole table, without a checkbox', async () => {
      renderGrouped();

      const cell = await screen.findByRole('rowheader', {
        name: 'Header of Group A'
      });
      const table = cell.closest('.MuiTable-root') as Element;

      expect(cell.getBoundingClientRect().width).toBeCloseTo(
        table.getBoundingClientRect().width,
        0
      );
      expect(screen.queryByLabelText('Select row group-a')).toBeNull();
      expect(screen.getByLabelText('Select row a1')).toBeInTheDocument();
    });

    it('starts the content of a group row where the rows start, without padding', async () => {
      renderGrouped();

      const header = await screen.findByText('Header of Group A');
      const firstCell = screen
        .getByLabelText('Select row a1')
        .closest('.MuiTableCell-root') as Element;

      expect(header.getBoundingClientRect().left).toBeCloseTo(
        firstCell.getBoundingClientRect().left,
        0
      );
    });

    it('leaves the group rows out of the selection of all rows', async () => {
      const onSelectRows = rs.fn();
      renderGrouped({ onSelectRows });

      await userEvent.click(await screen.findByLabelText('Select all'));

      expect(onSelectRows).toHaveBeenCalledWith([
        groupedRows[1],
        groupedRows[2],
        groupedRows[4]
      ]);
    });

    it('checks the select-all box once every selectable row is selected', async () => {
      renderGrouped({
        selectedRows: [groupedRows[1], groupedRows[2], groupedRows[4]]
      });

      expect(await screen.findByLabelText('Select all')).toBeChecked();
    });

    it('does not report a click on a group row as a row click', async () => {
      const onRowClick = rs.fn();
      renderGrouped({ onRowClick });

      await userEvent.click(await screen.findByText('Header of Group B'));
      await userEvent.click(screen.getByText('B1'));

      expect(onRowClick).toHaveBeenCalledTimes(1);
      expect(onRowClick).toHaveBeenCalledWith(groupedRows[4]);
    });
  });

  describe('Rows per page', () => {
    const defaultOptions = [
      '10',
      '20',
      '30',
      '40',
      '50',
      '60',
      '70',
      '80',
      '90',
      '100'
    ];

    const openRowsPerPage = async (limit: number): Promise<HTMLElement> => {
      render(
        <Listing
          columns={defaultColumn}
          currentPage={0}
          limit={limit}
          rows={listingWithSubItems3Rows}
          totalRows={3}
        />
      );

      const rowsPerPage = within(
        await screen.findByTestId('Listing Pagination')
      ).getByRole('combobox');

      expect(rowsPerPage).toHaveTextContent(new RegExp(`^${limit}$`));

      await userEvent.click(rowsPerPage);

      return screen.findByRole('listbox');
    };

    const getOptionLabels = (listbox: HTMLElement): Array<string | null> =>
      within(listbox)
        .getAllByRole('option')
        .map((option) => option.textContent);

    it.each([
      {
        limit: 25,
        options: [
          '10',
          '20',
          '25',
          '30',
          '40',
          '50',
          '60',
          '70',
          '80',
          '90',
          '100'
        ]
      },
      {
        limit: 150,
        options: [
          '10',
          '20',
          '30',
          '40',
          '50',
          '60',
          '70',
          '80',
          '90',
          '100',
          '150'
        ]
      }
    ])(
      'adds the page size $limit to the options when it is not one of them',
      async ({ limit, options }) => {
        const listbox = await openRowsPerPage(limit);

        expect(getOptionLabels(listbox)).toEqual(options);
        expect(
          within(listbox).getByRole('option', { name: `${limit}` })
        ).toHaveAttribute('aria-selected', 'true');
      }
    );

    it('keeps the default options when the page size is one of them', async () => {
      const listbox = await openRowsPerPage(30);

      expect(getOptionLabels(listbox)).toEqual(defaultOptions);
      expect(
        within(listbox).getByRole('option', { name: '30' })
      ).toHaveAttribute('aria-selected', 'true');
    });
  });
});
