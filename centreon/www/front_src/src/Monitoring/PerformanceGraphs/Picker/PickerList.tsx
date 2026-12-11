import {
  alpha,
  Checkbox,
  List,
  ListItemButton,
  ListItemText,
  Typography
} from '@mui/material';

import { LoadingSkeleton, SearchField } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import type { ChangeEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelClear,
  labelNoResult,
  labelRefineSearch,
  labelSearch
} from '../translatedLabels';

export interface PickerListProps<T extends { id: number }> {
  /** Label key shown instead of the list while it is disabled, to say what to select first. */
  disabledLabel?: string;
  getPrimary: (item: T) => string;
  /** A second line, to tell apart items of the same name. */
  getSecondary?: (item: T) => string | undefined;
  /** Disabled until the column before has a selection. */
  isDisabled?: boolean;
  isLoading: boolean;
  isSelected: (item: T) => boolean;
  items: Array<T>;
  onClear: () => void;
  onSearchChange: (search: string) => void;
  onToggle: (item: T) => void;
  /** Drawn before the label, such as the colour swatch of a metric. */
  renderAdornment?: (item: T) => ReactNode;
  search: string;
  /** Counts every selected item, including those the current search hides. */
  selectedCount: number;
  /** Label key, translated here. */
  title: string;
  /** How many items match, beyond the page listed: when larger, the user is asked to refine the search. */
  total: number;
}

/**
 * One column of the picker: a title with the selected count and a "Clear" button, a search, and the matching items
 * as compact checkbox rows. Only the first page is listed, with a hint to refine the search when there are more:
 * thousands of hosts or metrics would not be browsed by scrolling anyway.
 */
const PickerList = <T extends { id: number }>({
  title,
  items,
  total,
  isLoading,
  isSelected,
  onToggle,
  onClear,
  getPrimary,
  getSecondary,
  renderAdornment,
  search,
  onSearchChange,
  selectedCount,
  isDisabled = false,
  disabledLabel
}: PickerListProps<T>): JSX.Element => {
  const { t } = useTranslation();
  const titleId = `performance-picker-${title.toLowerCase()}`;

  return (
    <section
      aria-labelledby={titleId}
      className="flex min-h-0 flex-1 flex-col gap-1.5"
    >
      <header className="flex h-6 items-center justify-between gap-2">
        <Typography
          component="h2"
          id={titleId}
          sx={{ fontSize: '0.8125rem', fontWeight: 600 }}
        >
          {`${t(title)} (${selectedCount})`}
        </Typography>
        {selectedCount > 0 && (
          <Button onClick={onClear} size="small" variant="ghost">
            {t(labelClear)}
          </Button>
        )}
      </header>
      <SearchField
        dataTestId={`${titleId}-search`}
        disabled={isDisabled}
        fullWidth
        onChange={(event: ChangeEvent<HTMLInputElement>): void =>
          onSearchChange(event.target.value)
        }
        placeholder={t(labelSearch) as string}
        size="compact"
        value={search}
      />
      <div className="min-h-0 flex-1 overflow-y-auto">
        {isDisabled && disabledLabel && (
          <Typography
            className="px-2 py-1"
            color="text.secondary"
            variant="body2"
          >
            {t(disabledLabel)}
          </Typography>
        )}
        {!isDisabled && isLoading && items.length === 0 && (
          <LoadingSkeleton height={96} variant="rectangular" width="100%" />
        )}
        {!isDisabled && !isLoading && items.length === 0 && (
          <Typography
            className="px-2 py-1"
            color="text.secondary"
            variant="body2"
          >
            {t(labelNoResult)}
          </Typography>
        )}
        {!isDisabled && items.length > 0 && (
          <List dense disablePadding>
            {items.map((item) => {
              const primary = getPrimary(item);
              const secondary = getSecondary?.(item);
              const checked = isSelected(item);

              return (
                <ListItemButton
                  aria-checked={checked}
                  dense
                  key={item.id}
                  onClick={(): void => onToggle(item)}
                  role="checkbox"
                  sx={{
                    '&:hover': {
                      bgcolor: (theme) =>
                        alpha(theme.palette.primary.main, checked ? 0.14 : 0.06)
                    },
                    bgcolor: (theme) =>
                      checked
                        ? alpha(theme.palette.primary.main, 0.08)
                        : 'transparent',
                    borderRadius: 1,
                    gap: 0.75,
                    mb: 0.125,
                    minHeight: 26,
                    px: 0.75,
                    py: 0
                  }}
                >
                  <Checkbox
                    checked={checked}
                    disableRipple
                    // the row is the checkbox for assistive technologies
                    inputProps={{ 'aria-hidden': true }}
                    size="small"
                    sx={{ '& svg': { fontSize: 18 }, p: 0 }}
                    tabIndex={-1}
                  />
                  {renderAdornment?.(item)}
                  <ListItemText
                    primary={primary}
                    secondary={secondary}
                    slotProps={{
                      primary: {
                        fontSize: '0.75rem',
                        lineHeight: 1.35,
                        noWrap: true,
                        title: primary
                      },
                      secondary: {
                        fontSize: '0.6875rem',
                        lineHeight: 1.3,
                        noWrap: true,
                        title: secondary
                      }
                    }}
                    sx={{ my: 0.125 }}
                  />
                </ListItemButton>
              );
            })}
          </List>
        )}
        {!isDisabled && total > items.length && (
          <Typography
            className="block px-2 py-1"
            color="text.secondary"
            variant="caption"
          >
            {t(labelRefineSearch)}
          </Typography>
        )}
      </div>
    </section>
  );
};

export default PickerList;
