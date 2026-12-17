import { userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

interface Permissions {
  // Upload, edit, move and delete images.
  canWrite: boolean;
  // Create, rename and delete folders, and synchronize the images with the
  // files on the server.
  isFolderAdmin: boolean;
}

// What the user may do, as the API decides it: writing needs the page in read
// and write mode; the folders and the synchronization also need to be an
// administrator or granted every image folder. The API stays the authority:
// this and the form checks only spare requests it would refuse.
export const usePermissions = (): Permissions => {
  const userPermissions = useAtomValue(userPermissionsAtom);

  const canWrite = !!userPermissions?.administration_images_write;

  return {
    canWrite,
    isFolderAdmin:
      canWrite && !!userPermissions?.administration_images_folders_write
  };
};
