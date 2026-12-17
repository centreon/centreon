import Actions from './Images.Actions';
import Details from './Images.Details';
import Folders from './Images.Folders';
import Listing from './Images.Listing';
import Permissions from './Images.Permissions';
import Upload from './Images.Upload';
import { releaseDeletes, releaseUploads } from './initialize';

describe('Images: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  // No request a test held stays pending into the next one.
  afterEach(() => {
    releaseUploads();
    releaseDeletes();
  });

  Listing();
  Actions();
  Upload();
  Details();
  Folders();
  Permissions();
});
