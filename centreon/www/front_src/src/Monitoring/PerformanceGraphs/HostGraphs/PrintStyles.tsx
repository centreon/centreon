import { GlobalStyles } from '@mui/material';

import type { ReactElement } from 'react';

import { printRootAttribute } from './models';

const root = `[${printRootAttribute}]`;

/**
 * What printing keeps of the page: the element marked with printRootAttribute, and nothing of the application around
 * it (menu, header, toolbars, dialogs). Its ancestors are laid out as plain, borderless blocks, unclipped, so that the graphs flow
 * over as many pages as they need rather than being cut at the height of the screen; each graph is kept on one page
 * by its own `break-inside-avoid`. Status colours are printed as they are shown.
 */
export const printStyles = `@media print {
  @page { size: landscape; margin: 10mm; }
  body *:not(:has(${root})):not(${root}):not(${root} *) { display: none !important; }
  *:has(${root}) {
    display: block !important;
    position: static !important;
    height: auto !important;
    min-height: 0 !important;
    max-height: none !important;
    overflow: visible !important;
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
    box-shadow: none !important;
  }
  ${root} { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}`;

/** Mounted with the graphs of a host, so that printing any other page is left as it was. */
const PrintStyles = (): ReactElement => <GlobalStyles styles={printStyles} />;

export default PrintStyles;
