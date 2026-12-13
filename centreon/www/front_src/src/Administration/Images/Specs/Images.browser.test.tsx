import Actions from './Images.Actions';
import Details from './Images.Details';
import Folders from './Images.Folders';
import Listing from './Images.Listing';
import Permissions from './Images.Permissions';
import Upload from './Images.Upload';

describe('Images: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Actions();
  Upload();
  Details();
  Folders();
  Permissions();
});
