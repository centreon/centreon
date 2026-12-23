import { makeStyles } from 'tss-react/mui';

const useFavoriteFilterStyles = makeStyles()((theme) => ({
  container: {
    border: `1px solid ${theme.palette.divider}`
  },
  containerActive: {
    borderColor: theme.palette.success.main
  },
  iconActive: {
    color: theme.palette.success.main
  }
}));

export default useFavoriteFilterStyles;
