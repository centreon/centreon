import { makeStyles } from 'tss-react/mui';

export const useDashboardStyles = makeStyles()((theme) => ({
  divider: {
    borderStyle: 'dashed'
  },
  editActions: {
    alignItems: 'center',
    display: 'flex',
    flexDirection: 'row',
    gap: theme.spacing(1.5)
  },
  headerActionButton: {
    '&:hover': {
      backgroundColor: theme.palette.action.hover
    },
    alignItems: 'center',
    backgroundColor: theme.palette.background.paper,
    border: `1px solid ${theme.palette.divider}`,
    borderRadius: theme.spacing(0.5),
    color: theme.palette.primary.main,
    display: 'inline-flex',
    justifyContent: 'center'
  },
  headerActionsRow: {
    // In fullscreen, out of the way of the widgets until hovered or focused.
    // Kept visible while editing and on devices that cannot hover, such as
    // touch screens.
    '@media (hover: hover) and (pointer: fine)': {
      '&[data-fullscreen="true"][data-editing="false"]:not(:hover):not(:focus-within)':
        {
          opacity: 0
        }
    },
    '& > span': {
      display: 'flex',
      gap: theme.spacing(1.5)
    },
    alignItems: 'center',
    display: 'flex',
    flexShrink: 0,
    gap: theme.spacing(1.5),
    justifyContent: 'flex-end',
    transition: theme.transitions.create('opacity')
  },
  // Separated from the content by the page divider, 8px below the content
  // as the header has 8px above it.
  headerRow: {
    alignItems: 'center',
    borderBottom: `1px solid ${theme.palette.divider}`,
    display: 'flex',
    gap: theme.spacing(1.5),
    justifyContent: 'space-between',
    paddingBottom: theme.spacing(1)
  },
  // Quick access, then the title group, centered on the header buttons.
  headerStart: {
    alignItems: 'center',
    display: 'flex',
    flex: 1,
    gap: theme.spacing(1.5),
    minWidth: 0,
    // A long name or description must not widen the page.
    width: 0
  },
  quickAccess: {
    display: 'flex',
    flexShrink: 0
  },
  // Shortened before the title when the header lacks room.
  titleDescription: {
    color: theme.palette.header.page.description,
    flexShrink: 1000,
    fontSize: '14px',
    maxWidth: '420px',
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap'
  },
  titleGroup: {
    alignItems: 'baseline',
    display: 'flex',
    gap: theme.spacing(1.5),
    minWidth: 0
  },
  titleSeparator: {
    alignSelf: 'center',
    borderColor: theme.palette.header.page.border,
    height: '16px'
  },
  titleText: {
    color: theme.palette.header.page.title,
    fontSize: '20px',
    fontWeight: 700,
    minWidth: 0,
    overflow: 'hidden',
    textOverflow: 'ellipsis',
    whiteSpace: 'nowrap'
  }
}));
