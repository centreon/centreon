import { aclAtom, defaultAcl, userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import type { Comment } from '../models';

interface Permissions {
  canAdd: boolean;
  canCommentHosts: boolean;
  canCommentServices: boolean;
  canDelete: (comment: Comment) => boolean;
  // Whether the permissions and the action rights have been received: until
  // then, every right reads as refused.
  isLoaded: boolean;
}

// What the user may do, as the API decides it: writing needs the page in read
// and write mode, then the action right of the kind of resource commented.
// The API checks every write again: this only spares offering what it refuses.
export const usePermissions = (): Permissions => {
  const userPermissions = useAtomValue(userPermissionsAtom);
  const acl = useAtomValue(aclAtom);

  const canWrite = !!userPermissions?.monitoring_comment_write;
  const canCommentHosts = canWrite && !!acl?.actions?.host?.comment;
  const canCommentServices = canWrite && !!acl?.actions?.service?.comment;

  return {
    canAdd: canCommentHosts || canCommentServices,
    canCommentHosts,
    canCommentServices,
    canDelete: ({ resourceType }: Comment): boolean =>
      resourceType === 'host' ? canCommentHosts : canCommentServices,
    // Both are loaded at start-up, separately: the ACL is its default until
    // it arrives.
    isLoaded: userPermissions !== null && acl !== defaultAcl
  };
};
