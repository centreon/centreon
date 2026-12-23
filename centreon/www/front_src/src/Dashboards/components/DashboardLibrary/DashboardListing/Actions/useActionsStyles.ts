import { makeStyles } from 'tss-react/mui';

export const useActionsStyles = makeStyles()((theme) => ({
  // A 32px row, as the header buttons, 12px above the listing.
  actions: {
    alignItems: 'center',
    display: 'flex',
    marginBottom: '3px',
    minHeight: theme.spacing(4),
    width: '100%'
  },
  // Centered on the whole toolbar, pagination included: positioned against
  // the library container. Narrower when the toolbar is, to stay clear of
  // the side groups, and back in the flow of the toolbar when it is small.
  filter: {
    '@container (max-width: 900px)': {
      flex: 1,
      left: 'auto',
      marginLeft: theme.spacing(2),
      maxWidth: theme.spacing(70),
      position: 'static',
      transform: 'none',
      width: 'auto'
    },
    '& .MuiInputBase-root': {
      height: theme.spacing(4)
    },
    left: '50%',
    minWidth: theme.spacing(30),
    position: 'absolute',
    transform: 'translateX(-50%)',
    width: `min(${theme.spacing(70)}, calc(100% - ${theme.spacing(90)}))`
  },
  leftCluster: {
    alignItems: 'center',
    display: 'flex',
    gap: theme.spacing(2)
  }
}));
