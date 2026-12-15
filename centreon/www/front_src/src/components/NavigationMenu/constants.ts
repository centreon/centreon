const panelWidth = { closed: 44, open: 212 };
// Matches the px-2 of the menu.
const menuPadding = 8;

/** Width of the menu in pixels, for layouts that must offset their content. */
export const navigationMenuWidth = {
  closed: panelWidth.closed + 2 * menuPadding,
  open: panelWidth.open + 2 * menuPadding
};
