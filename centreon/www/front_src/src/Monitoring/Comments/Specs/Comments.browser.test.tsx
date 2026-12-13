import Delete from './Comments.Delete';
import Form from './Comments.Form';
import Listing from './Comments.Listing';
import Permissions from './Comments.Permissions';

describe('Comments: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Permissions();
  Form();
  Delete();
});
