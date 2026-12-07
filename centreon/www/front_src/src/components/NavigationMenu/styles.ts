/**
 * - root: a top-level entry of the expanded menu, with its icon
 * - sub: a child of a root entry
 * - popover: a first-level entry of the collapsed menu popover
 * - subsub: any deeper entry
 */
export type EntryVariant = 'root' | 'sub' | 'popover' | 'subsub';

/** The MUI focus background is invisible on the menu background. */
export const focusClassName =
  'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white';

const rowClassNames: Record<EntryVariant, string> = {
  popover:
    'min-h-8 gap-1 px-2 py-1.5 text-sm hover:bg-white/10 dark:hover:bg-white/6',
  root: 'min-h-11 gap-2 p-2 text-sm font-medium hover:bg-white/12 dark:hover:bg-white/8',
  sub: 'min-h-8 gap-1 px-2 py-1.5 text-sm hover:bg-white/10 dark:hover:bg-white/6',
  subsub:
    'min-h-7 gap-1 px-2 py-1 text-[13px] hover:bg-white/10 dark:hover:bg-white/6'
};

export const getRowClassName = (variant: EntryVariant): string =>
  `rounded-sm leading-5 text-white transition-colors duration-120 ${focusClassName} ${rowClassNames[variant]}`;

export const selectedRowClassName =
  'bg-white/40 hover:bg-white/40 dark:hover:bg-white/40';

export const childVariants: Record<EntryVariant, EntryVariant> = {
  popover: 'subsub',
  root: 'sub',
  sub: 'subsub',
  subsub: 'subsub'
};

// A vertical line runs along every submenu. Under a root entry, it is
// centred on the icons.
export const childListClassNames: Record<EntryVariant, string> = {
  popover: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-4',
  root: 'ml-4.75 border-l border-white/25 pt-0.5 pb-1 pl-5',
  sub: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-3',
  subsub: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-3'
};
