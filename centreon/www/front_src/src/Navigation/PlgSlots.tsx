import type { ReactElement } from 'react';

interface Props {
  isMenuOpen: boolean;
}

// The menu styles the entries injected by Pendo, so that they follow the
// design of the rail entries in both modes. A guide injects a
// `.plg-nav-item` button or link: icon first, then a `span` label.
const injectedEntryClassName = [
  // Both modes; in the expanded menu, a row like the top-level entries.
  '[&_.plg-nav-item]:flex [&_.plg-nav-item]:min-h-11 [&_.plg-nav-item]:w-full [&_.plg-nav-item]:cursor-pointer [&_.plg-nav-item]:items-center [&_.plg-nav-item]:gap-2 [&_.plg-nav-item]:rounded-sm [&_.plg-nav-item]:border-0 [&_.plg-nav-item]:bg-transparent [&_.plg-nav-item]:p-2 [&_.plg-nav-item]:text-sm [&_.plg-nav-item]:leading-5 [&_.plg-nav-item]:font-medium [&_.plg-nav-item]:text-white [&_.plg-nav-item]:no-underline [&_.plg-nav-item]:transition-colors [&_.plg-nav-item]:duration-120',
  '[&_.plg-nav-item:hover]:bg-white/12 dark:[&_.plg-nav-item:hover]:bg-white/8',
  '[&_.plg-nav-item:focus-visible]:outline-2 [&_.plg-nav-item:focus-visible]:-outline-offset-2 [&_.plg-nav-item:focus-visible]:outline-white',
  '[&_.plg-nav-item>:first-child]:size-7 [&_.plg-nav-item>:first-child]:shrink-0',
  '[&_.plg-nav-item>span]:truncate',
  // Collapsed menu: a square icon button, like the rail icons, with the label
  // kept for screen readers.
  'data-[menu-state=closed]:[&_.plg-nav-item]:size-11 data-[menu-state=closed]:[&_.plg-nav-item]:justify-center data-[menu-state=closed]:[&_.plg-nav-item]:p-0',
  'data-[menu-state=closed]:[&_.plg-nav-item>span]:sr-only'
].join(' ');

// Pendo injects a guide only into a target it sees as visible: an empty slot
// is not hidden, but 1px high, as wide as the menu, and its negative margin
// gives that pixel back. Filled, it is spaced like the menu entries.
const slotClassName = `flex min-h-px w-full flex-col gap-2 empty:-mb-px not-empty:mt-2 ${injectedEntryClassName}`;

// One slot per product-led growth entry: Pendo does not order the embedded
// guides that share a container, so the order comes from the slots.
const navigationSlots = ['navigation-1', 'navigation-2', 'navigation-3'];

/**
 * Where Pendo injects its content, at the bottom of the menu: one
 * product-led growth entry per slot (three slots), in the order of their
 * slots, then the entry that opens the resource center.
 *
 * - Takes no space while empty: without Pendo, the menu is unchanged.
 * - Never remounted by a mode or route change: the injected content stays.
 * - `data-menu-state` tells the injected content whether the menu is open.
 * - A separator comes before the resource center only when a product-led
 *   growth slot is filled too.
 */
const PlgSlots = ({ isMenuOpen }: Props): ReactElement => {
  const menuState = isMenuOpen ? 'open' : 'closed';

  return (
    // Its negative margin cancels the gap of the menu above it: a filled slot
    // brings its own.
    <div className="-mt-2 flex w-full flex-col" data-testid="plg-slots">
      {navigationSlots.map((slot) => (
        <div
          className={slotClassName}
          data-menu-state={menuState}
          data-plg-slot={slot}
          key={slot}
        />
      ))}
      <div
        className={`${slotClassName} [:not(:empty)~&:not(:empty)]:border-t [:not(:empty)~&:not(:empty)]:border-white/18 [:not(:empty)~&:not(:empty)]:pt-2`}
        data-menu-state={menuState}
        data-plg-slot="resource-center"
      />
    </div>
  );
};

export default PlgSlots;
