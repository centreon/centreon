// The About page was written with Tailwind CSS, which 24.10 does not ship: its
// layout is reproduced with MUI. These breakpoints are Tailwind's, so that the
// page switches layout at the same widths as on the newer versions.
export const breakpoints = {
  lg: '@media (min-width: 1024px)',
  md: '@media (min-width: 768px)',
  sm: '@media (min-width: 640px)'
};

// Tailwind resets the margins of paragraphs: MUI does not
export const resetParagraph = { margin: 0 };

export const linkStyle = {
  '&:hover': { textDecoration: 'underline' },
  color: 'primary.main',
  textDecoration: 'none'
};
