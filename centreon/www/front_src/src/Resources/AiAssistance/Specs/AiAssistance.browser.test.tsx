import AnalyzeResources from './AiAssistance.AnalyzeResources';
import MarkdownContent from './AiAssistance.MarkdownContent';

describe('AI assistance: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  AnalyzeResources();
  MarkdownContent();
});
