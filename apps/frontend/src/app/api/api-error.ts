import { HttpErrorResponse } from '@angular/common/http';

import { ProblemDetails } from './api-models';

export function problemMessage(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    const problem = error.error as ProblemDetails | null;

    if (problem?.detail) {
      return problem.detail;
    }

    if (problem?.title) {
      return problem.title;
    }

    if (error.status > 0) {
      return `Request failed with status ${error.status}.`;
    }

    return 'The API is unreachable. Check that Micro API is running on port 8888.';
  }

  if (error instanceof Error && error.message) {
    return error.message;
  }

  return 'Something went wrong.';
}
