import { signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideNoopAnimations } from '@angular/platform-browser/animations';
import { of } from 'rxjs';

import { MicroApiClient } from '../api/micro-api.client';
import { AuthStore } from '../auth/auth.store';
import { AdminPage } from './admin.page';

describe('AdminPage', () => {
  let fixture: ComponentFixture<AdminPage>;
  const apiClient = {
    getAdminStatus: vi.fn(() => of({ status: 'ok' })),
  };

  beforeEach(async () => {
    apiClient.getAdminStatus.mockClear();
    await TestBed.configureTestingModule({
      imports: [AdminPage],
      providers: [
        provideNoopAnimations(),
        { provide: MicroApiClient, useValue: apiClient },
        {
          provide: AuthStore,
          useValue: {
            session: signal({
              subject: 'admin-1',
              username: 'admin',
              displayName: 'Example Admin',
              email: 'admin@example.test',
              roles: ['admin', 'user'],
            }),
            roles: signal(['admin', 'user']),
          },
        },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminPage);
    fixture.detectChanges();
  });

  it('shows the backend ROLE_ADMIN status', () => {
    expect(apiClient.getAdminStatus).toHaveBeenCalledOnce();
    expect(fixture.nativeElement.textContent).toContain('API status: ok');
  });
});
