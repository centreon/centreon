/**
 * Where an entry is displayed, which sets its size:
 * - root: a top-level entry of the expanded menu, with its icon
 * - child: a child of a root entry
 * - popoverChild: a child of the entry whose popover is open
 * - grandchild: any deeper entry
 */
export type EntryVariant = 'root' | 'child' | 'popoverChild' | 'grandchild';

/** The MUI focus background is invisible on the menu background. */
export const focusClassName =
  'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white';

const rowClassNames: Record<EntryVariant, string> = {
  child:
    'min-h-8 gap-1 px-2 py-1.5 text-sm hover:bg-white/10 dark:hover:bg-white/6',
  grandchild:
    'min-h-7 gap-1 px-2 py-1 text-[13px] hover:bg-white/10 dark:hover:bg-white/6',
  popoverChild:
    'min-h-8 gap-1 px-2 py-1.5 text-sm hover:bg-white/10 dark:hover:bg-white/6',
  root: 'min-h-11 gap-2 p-2 text-sm font-medium hover:bg-white/12 dark:hover:bg-white/8'
};

export const getRowClassName = (variant: EntryVariant): string =>
  `rounded-sm leading-5 text-white transition-colors duration-120 ${focusClassName} ${rowClassNames[variant]}`;

export const selectedRowClassName =
  'bg-white/40 hover:bg-white/40 dark:hover:bg-white/40';

export const childVariants: Record<EntryVariant, EntryVariant> = {
  child: 'grandchild',
  grandchild: 'grandchild',
  popoverChild: 'grandchild',
  root: 'child'
};

// A vertical line runs along every submenu. Under a root entry, it is
// centred on the icons.
export const childListClassNames: Record<EntryVariant, string> = {
  child: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-3',
  grandchild: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-3',
  popoverChild: 'ml-2 border-l border-white/25 pt-0.5 pb-1 pl-4',
  root: 'ml-4.75 border-l border-white/25 pt-0.5 pb-1 pl-5'
};
