import { createContext } from 'react';

import type { ImageDetails } from '../models';

// The image under edition, for the buttons of its form: the form renders them
// itself, without props.
export const EditedImageContext = createContext<ImageDetails | null>(null);
