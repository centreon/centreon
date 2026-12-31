import { makeStyles } from 'tss-react/mui';

const useStyles = makeStyles()((theme) => ({
  dataTable: {
    '&[data-variant][data-is-empty="true"]': {
      display: 'flex',
      justifyContent: 'center',
      width: '100%'
    },
    '&[data-variant="grid"]': {
      '& > *': {
        width: 'auto'
      },
      display: 'grid',
      gridGap: theme.spacing(2),
      // Five equal columns, fewer when they would be narrower than 220px.
      gridTemplateColumns: `repeat(auto-fill, minmax(max(220px, calc((100% - 4 * ${theme.spacing(2)}) / 5)), 1fr))`
    },
    '&[data-variant="listing"]': {
      height: '100%'
    },
    display: 'flex'
  },
  dataTableScrollContainer: {
    // FIXME the global -webkit-scrollbar styles are not optimal for this component in grid variant
    height: '100%',
    overflowY: 'auto'
  }
}));

export { useStyles };
