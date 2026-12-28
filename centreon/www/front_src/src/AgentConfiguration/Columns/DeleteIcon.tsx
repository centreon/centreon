import { DeleteOutline } from '@mui/icons-material';

import type { ReactElement } from 'react';

// The red bin the shared listing shows on the rows it deletes itself.
const DeleteIcon = (): ReactElement => (
  <DeleteOutline className="text-xl text-error-main" />
);

export default DeleteIcon;
