import { TestBed } from '@angular/core/testing';
import { Observable, of } from 'rxjs';

import { PaginatedEnvelope, Website } from '../api/api-models';
import { MicroApiClient } from '../api/micro-api.client';
import { WebsiteListStore } from './website-list.store';

describe('WebsiteListStore', () => {
  it('converts material page indexes to API page numbers', () => {
    const apiClient = new FakeWebsiteClient();

    TestBed.configureTestingModule({
      providers: [WebsiteListStore, { provide: MicroApiClient, useValue: apiClient }],
    });

    const store = TestBed.inject(WebsiteListStore);

    store.setPage(1, 25);

    expect(apiClient.lastPage).toBe(2);
    expect(apiClient.lastLimit).toBe(25);
    expect(store.page()).toBe(2);
    expect(store.pageSize()).toBe(25);
    expect(store.totalPages()).toBe(3);
  });
});

class FakeWebsiteClient {
  lastPage = 0;
  lastLimit = 0;

  getWebsites(page: number, limit: number): Observable<PaginatedEnvelope<Website>> {
    this.lastPage = page;
    this.lastLimit = limit;

    return of({
      status: 'success',
      message: 'ok',
      data: [{ uuid: 'website-1', reportCount: 4 }],
      page,
      totalPages: 3,
    });
  }
}
